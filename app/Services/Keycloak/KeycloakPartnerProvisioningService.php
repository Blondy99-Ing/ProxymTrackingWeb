<?php

namespace App\Services\Keycloak;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

class KeycloakPartnerProvisioningService
{
    public function __construct(
        private readonly KeycloakAdminService $keycloak
    ) {
    }

    /**
     * Crée ou synchronise un partenaire dans Keycloak.
     *
     * Règle métier :
     * - tous les partenaires ont le rôle tracking_app:gestionnaire_plateforme ;
     * - les LEASE_PARTNER reçoivent aussi recouvrement_app:PARTNER_ADMIN ;
     * - aucun endpoint Recouvrement n'est appelé ici : Keycloak porte l'accès recouvrement.
     *
     * @return array{user: User, keycloak_id: string, created: bool}
     */
    public function provisionPartner(User $user, string $plainPassword = ''): array
    {
        $username = trim((string) ($user->keycloak_username ?: $user->phone));
        $keycloakId = null;
        $created = false;

        try {
            $existing = $this->keycloak->findUserByUsername($username);

            $payload = $this->userPayload($user, $username);

            if ($existing && ! empty($existing['id'])) {
                $keycloakId = (string) $existing['id'];
                $this->keycloak->updateUser($keycloakId, $payload);
            } else {
                $keycloakId = $this->keycloak->createUser($payload);
                $created = true;
            }

            if ($plainPassword !== '') {
                $this->keycloak->setPassword($keycloakId, $plainPassword, false);
            }

            $this->assignRoles($keycloakId, $user);

            $user->forceFill([
                'keycloak_id' => $keycloakId,
                'keycloak_username' => $username,
                'keycloak_sync_status' => User::KEYCLOAK_SYNC_SYNCED,
                'keycloak_migrated_at' => now(),
                'sync_error' => null,
            ])->save();

            Log::info('[PARTNER_KEYCLOAK_SYNCED]', [
                'local_user_id' => $user->id,
                'keycloak_id' => $keycloakId,
                'username' => $username,
                'type_partner' => $user->type_partner,
                'created' => $created,
            ]);

            return [
                'user' => $user->refresh(),
                'keycloak_id' => $keycloakId,
                'created' => $created,
            ];
        } catch (Throwable $e) {
            throw new KeycloakProvisioningException(
                $e->getMessage(),
                $keycloakId,
                $created,
                $e
            );
        }
    }

    public function disableKeycloakUserById(?string $keycloakId): void
    {
        if (! $keycloakId) {
            return;
        }

        $this->keycloak->setUserEnabled($keycloakId, false);
    }

    public function deleteKeycloakUserById(?string $keycloakId): void
    {
        if (! $keycloakId) {
            return;
        }

        $this->keycloak->deleteUser($keycloakId);
    }

    private function assignRoles(string $keycloakId, User $user): void
    {
        $trackingClientId = (string) config('services.keycloak.tracking_client_id', 'tracking_app');
        $trackingRole = (string) config('services.keycloak.partner_role', 'gestionnaire_plateforme');

        $this->keycloak->assignClientRoleToUser($keycloakId, $trackingClientId, $trackingRole);

        if ($user->isLeasePartner()) {
            $recouvrementClientId = (string) config('services.keycloak.recouvrement_client_id', 'recouvrement_app');
            $recouvrementRole = (string) config('services.keycloak.recouvrement_partner_role', 'PARTNER_ADMIN');

            $this->keycloak->assignClientRoleToUser($keycloakId, $recouvrementClientId, $recouvrementRole);
        }
    }

    private function userPayload(User $user, string $username): array
    {
        $payload = [
            'username' => $username,
            'enabled' => true,
            'firstName' => trim((string) $user->prenom),
            'lastName' => trim((string) $user->nom),
            'emailVerified' => true,
            'attributes' => [
                'local_user_id' => [(string) $user->id],
                'account_kind' => ['PARTNER'],
                'type_partner' => [(string) $user->type_partner],
                'source' => ['tracking_internal'],
            ],
        ];

        if ($this->hasRealEmail($user->email)) {
            $payload['email'] = $user->email;
        }

        return $payload;
    }

    private function hasRealEmail(?string $email): bool
    {
        $email = trim((string) $email);

        return $email !== '' && ! str_ends_with($email, '@fleetra.local');
    }
}
