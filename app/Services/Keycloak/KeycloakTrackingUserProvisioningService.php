<?php

namespace App\Services\Keycloak;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

class KeycloakTrackingUserProvisioningService
{
    public function __construct(
        private readonly KeycloakAdminService $keycloak
    ) {
    }

    /**
     * Crée ou synchronise un utilisateur tracking non partenaire.
     * Utilisé ici pour le cas utilisateur_principale / particulier.
     *
     * @return array{user: User, keycloak_id: string, created: bool}
     */
    public function provisionPrimaryUser(User $user, string $plainPassword = ''): array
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

            $trackingClientId = (string) config('services.keycloak.tracking_client_id', 'tracking_app');
            $primaryRole = (string) config('services.keycloak.primary_user_role', 'utilisateur_principale');

            $this->keycloak->assignClientRoleToUser($keycloakId, $trackingClientId, $primaryRole);

            $user->forceFill([
                'keycloak_id' => $keycloakId,
                'keycloak_username' => $username,
                'keycloak_sync_status' => User::KEYCLOAK_SYNC_SYNCED,
                'keycloak_migrated_at' => now(),
                'sync_error' => null,
            ])->save();

            Log::info('[TRACKING_PRIMARY_USER_KEYCLOAK_SYNCED]', [
                'local_user_id' => $user->id,
                'keycloak_id' => $keycloakId,
                'username' => $username,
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
                'account_kind' => ['PRIMARY_USER'],
                'source' => ['tracking_internal'],
            ],
        ];

        $email = trim((string) $user->email);

        if ($email !== '' && ! str_ends_with($email, '@fleetra.local')) {
            $payload['email'] = $email;
        }

        return $payload;
    }
}
