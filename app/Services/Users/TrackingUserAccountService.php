<?php

namespace App\Services\Users;

use App\Models\Role;
use App\Models\User;
use App\Services\Keycloak\KeycloakProvisioningException;
use App\Services\Keycloak\KeycloakTrackingUserProvisioningService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TrackingUserAccountService
{
    private const ROLE_PRIMARY = 'utilisateur_principale';

    public function __construct(
        private readonly KeycloakTrackingUserProvisioningService $keycloakProvisioning
    ) {
    }

    public function createPrimaryUser(array $data, ?UploadedFile $photo = null): User
    {
        $plainPassword = (string) ($data['password'] ?? '');
        $createdKeycloakId = null;
        $createdKeycloakWasNew = false;

        try {
            return DB::transaction(function () use ($data, $photo, $plainPassword, &$createdKeycloakId, &$createdKeycloakWasNew) {
                $role = $this->primaryRole();
                $phone = $this->normalizePhone((string) $data['phone']);

                $user = User::create([
                    'user_unique_id' => $this->generateUserUniqueId(),
                    'nom' => $this->requiredText($data['nom'] ?? null, 'Utilisateur'),
                    'prenom' => $this->requiredText($data['prenom'] ?? null, 'Principal'),
                    'phone' => $phone,
                    'email' => $this->normalizeEmail($data['email'] ?? null, $phone),
                    'ville' => $this->requiredText($data['ville'] ?? null, 'Non renseigné'),
                    'quartier' => $this->requiredText($data['quartier'] ?? null, 'Non renseigné'),
                    'password' => Hash::make($plainPassword),
                    'role_id' => $role->id,
                    'partner_id' => null,
                    'type_partner' => null,
                    'keycloak_username' => $phone,
                    'keycloak_sync_status' => User::KEYCLOAK_SYNC_PENDING,
                    'recouvrement_sync_status' => null,
                    'sync_error' => null,
                    'is_first_login' => true,
                    'photo' => $photo ? $photo->store('users', 'public') : null,
                ]);

                $result = $this->keycloakProvisioning->provisionPrimaryUser($user, $plainPassword);
                $createdKeycloakId = $result['keycloak_id'] ?? null;
                $createdKeycloakWasNew = (bool) ($result['created'] ?? false);

                return $result['user']->refresh();
            }, 1);
        } catch (Throwable $e) {
            if ($e instanceof KeycloakProvisioningException) {
                $createdKeycloakId = $e->keycloakId() ?: $createdKeycloakId;
                $createdKeycloakWasNew = $e->keycloakCreated();
            }

            $this->compensateKeycloak($createdKeycloakId, $createdKeycloakWasNew, $e);

            Log::error('[TRACKING_PRIMARY_USER_CREATE_FAILED_ROLLBACK]', [
                'phone' => $data['phone'] ?? null,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function updatePrimaryUser(User $user, array $data, ?UploadedFile $photo = null): User
    {
        $this->ensurePrimaryUser($user);

        return DB::transaction(function () use ($user, $data, $photo) {
            $phone = $this->normalizePhone((string) $data['phone']);

            $payload = [
                'nom' => $this->requiredText($data['nom'] ?? null, 'Utilisateur'),
                'prenom' => $this->requiredText($data['prenom'] ?? null, 'Principal'),
                'phone' => $phone,
                'email' => $this->normalizeEmail($data['email'] ?? null, $phone),
                'ville' => $this->requiredText($data['ville'] ?? null, 'Non renseigné'),
                'quartier' => $this->requiredText($data['quartier'] ?? null, 'Non renseigné'),
                'keycloak_username' => $phone,
                'keycloak_sync_status' => User::KEYCLOAK_SYNC_PENDING,
                'sync_error' => null,
            ];

            if ($photo) {
                $payload['photo'] = $photo->store('users', 'public');
            }

            $user->forceFill($payload)->save();

            $result = $this->keycloakProvisioning->provisionPrimaryUser($user->refresh());

            return $result['user']->refresh();
        }, 1);
    }

    public function updatePassword(User $user, string $plainPassword): User
    {
        $this->ensurePrimaryUser($user);

        return DB::transaction(function () use ($user, $plainPassword) {
            $user->forceFill([
                'password' => Hash::make($plainPassword),
                'keycloak_sync_status' => User::KEYCLOAK_SYNC_PENDING,
            ])->save();

            $result = $this->keycloakProvisioning->provisionPrimaryUser($user->refresh(), $plainPassword);

            return $result['user']->refresh();
        }, 1);
    }

    public function archivePrimaryUser(User $user): User
    {
        $this->ensurePrimaryUser($user);

        if ($user->keycloak_id) {
            $this->keycloakProvisioning->disableKeycloakUserById($user->keycloak_id);
        }

        $user->forceFill([
            'keycloak_sync_status' => User::KEYCLOAK_SYNC_ARCHIVED,
        ])->save();

        return $user->refresh();
    }

    private function ensurePrimaryUser(User $user): void
    {
        if (! $user->isPrimaryTrackingUser()) {
            throw new RuntimeException('Ce compte n’est pas un utilisateur principal.');
        }
    }

    private function primaryRole(): Role
    {
        $role = Role::where('slug', self::ROLE_PRIMARY)->first();

        if (! $role) {
            throw new RuntimeException('Le rôle utilisateur_principale est introuvable.');
        }

        return $role;
    }

    private function compensateKeycloak(?string $keycloakId, bool $createdKeycloakWasNew, Throwable $e): void
    {
        if (! $keycloakId) {
            return;
        }

        try {
            if ($createdKeycloakWasNew) {
                $this->keycloakProvisioning->deleteKeycloakUserById($keycloakId);
            } else {
                $this->keycloakProvisioning->disableKeycloakUserById($keycloakId);
            }
        } catch (Throwable $compensationError) {
            Log::error('[TRACKING_PRIMARY_USER_COMPENSATION_FAILED]', [
                'keycloak_id' => $keycloakId,
                'original_error' => $e->getMessage(),
                'compensation_error' => $compensationError->getMessage(),
            ]);
        }
    }

    private function normalizePhone(string $phone): string
    {
        return trim($phone);
    }

    private function normalizeEmail(?string $email, string $phone): string
    {
        $email = trim((string) $email);

        if ($email !== '') {
            return strtolower($email);
        }

        $safePhone = preg_replace('/[^0-9]/', '', $phone) ?: Str::random(8);

        return 'user_' . $safePhone . '@fleetra.local';
    }

    private function requiredText(?string $value, string $fallback): string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : $fallback;
    }

    private function generateUserUniqueId(): string
    {
        do {
            $id = 'USR-' . strtoupper(Str::random(10));
        } while (User::where('user_unique_id', $id)->exists());

        return $id;
    }
}
