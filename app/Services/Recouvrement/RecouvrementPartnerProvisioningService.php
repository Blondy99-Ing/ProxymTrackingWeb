<?php

namespace App\Services\Recouvrement;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class RecouvrementPartnerProvisioningService
{
    public function createOrUpdatePartnerAdmin(User $partner, ?string $plainPassword = null): array
    {
        $partner->loadMissing('role');

        if (! $partner->isLeasePartner()) {
            return [
                'skipped' => true,
                'reason' => 'Le partenaire n’est pas de type LEASE_PARTNER.',
            ];
        }

        $baseUrl = $this->baseUrl();
        $endpoint = '/' . ltrim((string) config('services.recouvrement.partner_admin_endpoint', '/accounts/partenaires/'), '/');
        $timeout = (int) config('services.recouvrement.timeout', 20);

        $payload = $this->buildPayload($partner, $plainPassword);
        $url = $baseUrl . $endpoint;

        Log::info('[RECOUVREMENT_PARTNER_CREATE_OR_UPDATE_REQUEST]', [
            'url' => $url,
            'partner_user_id' => $partner->id,
            'keycloak_id' => $partner->keycloak_id,
            'payload_safe' => array_merge($payload, [
                'password' => isset($payload['password']) ? '[HIDDEN]' : null,
                'credentials' => isset($payload['credentials']) ? '[HIDDEN]' : null,
            ]),
        ]);

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->withToken($this->resolveBearerToken())
            ->post($url, $payload);

        if ($response->status() === 401) {
            Log::warning('[RECOUVREMENT_PARTNER_CREATE_OR_UPDATE_401_RETRY]', [
                'url' => $url,
                'partner_user_id' => $partner->id,
            ]);

            $response = Http::timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->withToken($this->resolveBearerToken(forceRefresh: true))
                ->post($url, $payload);
        }

        Log::info('[RECOUVREMENT_PARTNER_CREATE_OR_UPDATE_RESPONSE]', [
            'url' => $url,
            'partner_user_id' => $partner->id,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        if (! $response->successful()) {
            throw new RuntimeException("Création partenaire Recouvrement échouée [{$response->status()}] : " . $response->body());
        }

        $json = $response->json();
        $data = is_array($json) ? $json : [];
        $remoteId = $data['id'] ?? $data['user_id'] ?? $data['account_id'] ?? $data['compte_id'] ?? null;

        $partner->forceFill([
            /*
             * La colonne actuelle s'appelle recouvrement_driver_id.
             * On la réutilise temporairement pour stocker l'ID distant Recouvrement,
             * même si l'entité est ici un partenaire/admin.
             */
            'recouvrement_driver_id' => $remoteId ? (string) $remoteId : $partner->recouvrement_driver_id,
            'recouvrement_sync_status' => User::RECOUVREMENT_SYNC_SYNCED,
            'sync_error' => null,
            'last_synced_at' => now(),
        ])->save();

        return $data;
    }

    public function updatePassword(User $partner, string $plainPassword): void
    {
        if (! $partner->isLeasePartner()) {
            return;
        }

        $this->createOrUpdatePartnerAdmin($partner, $plainPassword);
    }

    public function disablePartner(User $partner): void
    {
        if (! $partner->isLeasePartner()) {
            return;
        }

        $baseUrl = $this->baseUrl(throwIfMissing: false);
        $endpoint = trim((string) config('services.recouvrement.partner_disable_endpoint', ''), '/');

        if ($baseUrl === '' || $endpoint === '') {
            Log::warning('[RECOUVREMENT_PARTNER_DISABLE_SKIPPED_NO_ENDPOINT]', [
                'partner_user_id' => $partner->id,
            ]);
            return;
        }

        $url = $baseUrl . '/' . str_replace('{id}', (string) ($partner->recouvrement_driver_id ?: $partner->id), $endpoint);

        $response = Http::timeout((int) config('services.recouvrement.timeout', 20))
            ->acceptJson()
            ->asJson()
            ->withToken($this->resolveBearerToken())
            ->post($url, [
                'enabled' => false,
                'status' => 'inactive',
                'local_user_id' => $partner->id,
                'keycloak_id' => $partner->keycloak_id,
            ]);

        if (! $response->successful()) {
            Log::warning('[RECOUVREMENT_PARTNER_DISABLE_FAILED]', [
                'partner_user_id' => $partner->id,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        }
    }

    private function buildPayload(User $partner, ?string $plainPassword): array
    {
        $firstName = trim((string) ($partner->prenom ?: 'Responsable'));
        $lastName = trim((string) ($partner->nom ?: 'Partenaire'));
        $fullName = trim($firstName . ' ' . $lastName);
        $email = trim((string) $partner->email);
        $role = (string) config('services.recouvrement.partner_role', 'PARTNER_ADMIN');

        $payload = [
            'username' => $partner->keycloak_username ?: $partner->phone,
            'phone' => $partner->phone,
            'email' => str_ends_with($email, '@fleetra.local') ? null : ($email ?: null),
            'firstName' => $firstName,
            'lastName' => $lastName,
            'nom_complet' => $fullName,
            'enabled' => true,
            'role' => $role,
            'keycloak_id' => $partner->keycloak_id,
            'local_user_id' => $partner->id,
            'compte_id' => $partner->id,
            'type_partner' => $partner->type_partner,
            'attributes' => [
                'compte_id' => (string) $partner->id,
                'local_user_id' => (string) $partner->id,
                'type_partner' => (string) $partner->type_partner,
                'source_app' => 'tracking_internal',
            ],
            'emailVerified' => true,
        ];

        if ($plainPassword) {
            $payload['password'] = $plainPassword;
            $payload['credentials'] = [[
                'type' => 'password',
                'value' => $plainPassword,
                'temporary' => false,
            ]];
        }

        return $payload;
    }

    private function baseUrl(bool $throwIfMissing = true): string
    {
        $baseUrl = rtrim((string) (
            config('services.recouvrement.base_url')
            ?: config('services.partner_lease_api.base_url')
        ), '/');

        if ($baseUrl === '' && $throwIfMissing) {
            throw new RuntimeException('RECOUVREMENT_BASE_URL ou PARTNER_LEASE_API_BASE_URL est manquant : impossible de créer le partenaire dans Recouvrement.');
        }

        return $baseUrl;
    }

    private function resolveBearerToken(bool $forceRefresh = false): string
    {
        /*
         * Pour la plateforme interne, on utilise un token admin/service.
         * C'est différent de la plateforme partenaire, qui utilise le token
         * Keycloak du partenaire connecté.
         */
        $staticToken = trim((string) config('services.recouvrement.admin_token', ''));
        if ($staticToken !== '' && ! $forceRefresh) {
            return $staticToken;
        }

        $tokenUrl = trim((string) config('services.recouvrement.token_url', ''));
        $clientId = trim((string) config('services.recouvrement.client_id', ''));
        $username = trim((string) config('services.recouvrement.username', ''));
        $password = (string) config('services.recouvrement.password', '');

        if ($tokenUrl === '' || $clientId === '' || $username === '' || $password === '') {
            if ($staticToken !== '') {
                return $staticToken;
            }

            throw new RuntimeException('Token Recouvrement indisponible. Configure RECOUVREMENT_ADMIN_TOKEN ou RECOUVREMENT_TOKEN_URL/CLIENT_ID/USERNAME/PASSWORD.');
        }

        $response = Http::asForm()->timeout((int) config('services.recouvrement.timeout', 20))->post($tokenUrl, [
            'grant_type' => 'password',
            'client_id' => $clientId,
            'username' => $username,
            'password' => $password,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Impossible d’obtenir le token Recouvrement. Réponse: ' . $response->body());
        }

        $token = $response->json('access_token');
        if (! $token) {
            throw new RuntimeException('Token Recouvrement absent dans la réponse.');
        }

        return $token;
    }
}
