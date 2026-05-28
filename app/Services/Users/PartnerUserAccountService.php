<?php

namespace App\Services\Users;

use App\Models\Role;
use App\Models\User;
use App\Services\Keycloak\KeycloakPartnerProvisioningService;
use App\Services\Keycloak\KeycloakProvisioningException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PartnerUserAccountService
{
    private const ROLE_PARTNER = 'gestionnaire_plateforme';

    public function __construct(
        private readonly KeycloakPartnerProvisioningService $keycloakProvisioning
    ) {
    }

    public function createPartner(array $data, ?UploadedFile $photo = null): User
    {
        $plainPassword = (string) ($data['password'] ?? '');
        $createdKeycloakId = null;
        $createdKeycloakWasNew = false;

        try {
            return DB::transaction(function () use ($data, $photo, $plainPassword, &$createdKeycloakId, &$createdKeycloakWasNew) {
                $role = $this->partnerRole();
                $phone = $this->normalizePhone((string) $data['phone']);

                $user = User::create([
                    'user_unique_id' => $this->generateUserUniqueId(),
                    'nom' => $this->requiredText($data['nom'] ?? null, 'Partenaire'),
                    'prenom' => $this->requiredText($data['prenom'] ?? null, 'Responsable'),
                    'phone' => $phone,
                    'email' => $this->normalizeEmail($data['email'] ?? null, $phone),
                    'ville' => $this->requiredText($data['ville'] ?? null, 'Non renseigné'),
                    'quartier' => $this->requiredText($data['quartier'] ?? null, 'Non renseigné'),
                    'password' => Hash::make($plainPassword),
                    'role_id' => $role->id,
                    'partner_id' => null,
                    'type_partner' => $this->normalizeTypePartner($data['type_partner'] ?? User::PARTNER_TYPE_SIMPLE),
                    'keycloak_username' => $phone,
                    'keycloak_sync_status' => User::KEYCLOAK_SYNC_PENDING,
                    'recouvrement_sync_status' => null,
                    'sync_error' => null,
                    'is_first_login' => true,
                    'photo' => $photo ? $photo->store('users', 'public') : null,
                ]);

                $result = $this->keycloakProvisioning->provisionPartner($user, $plainPassword);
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

            Log::error('[PARTNER_CREATE_FAILED_ROLLBACK]', [
                'phone' => $data['phone'] ?? null,
                'type_partner' => $data['type_partner'] ?? null,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function updatePartner(User $partner, array $data, ?UploadedFile $photo = null): User
    {
        $this->ensurePartner($partner);

        return DB::transaction(function () use ($partner, $data, $photo) {
            $phone = $this->normalizePhone((string) $data['phone']);

            $payload = [
                'nom' => $this->requiredText($data['nom'] ?? null, 'Partenaire'),
                'prenom' => $this->requiredText($data['prenom'] ?? null, 'Responsable'),
                'phone' => $phone,
                'email' => $this->normalizeEmail($data['email'] ?? null, $phone),
                'ville' => $this->requiredText($data['ville'] ?? null, 'Non renseigné'),
                'quartier' => $this->requiredText($data['quartier'] ?? null, 'Non renseigné'),
                'type_partner' => $this->normalizeTypePartner($data['type_partner'] ?? $partner->type_partner),
                'keycloak_username' => $phone,
                'keycloak_sync_status' => User::KEYCLOAK_SYNC_PENDING,
                'sync_error' => null,
            ];

            if ($photo) {
                $payload['photo'] = $photo->store('users', 'public');
            }

            $partner->forceFill($payload)->save();

            $result = $this->keycloakProvisioning->provisionPartner($partner->refresh());

            return $result['user']->refresh();
        }, 1);
    }

    public function updatePassword(User $partner, string $plainPassword): User
    {
        $this->ensurePartner($partner);

        return DB::transaction(function () use ($partner, $plainPassword) {
            $partner->forceFill([
                'password' => Hash::make($plainPassword),
                'keycloak_sync_status' => User::KEYCLOAK_SYNC_PENDING,
            ])->save();

            $result = $this->keycloakProvisioning->provisionPartner($partner->refresh(), $plainPassword);

            return $result['user']->refresh();
        }, 1);
    }

    public function archivePartner(User $partner): User
    {
        $this->ensurePartner($partner);

        if ($partner->keycloak_id) {
            $this->keycloakProvisioning->disableKeycloakUserById($partner->keycloak_id);
        }

        $partner->forceFill([
            'keycloak_sync_status' => User::KEYCLOAK_SYNC_ARCHIVED,
        ])->save();

        return $partner->refresh();
    }

    private function ensurePartner(User $user): void
    {
        if (! $user->isPartnerAccount()) {
            throw new RuntimeException('Ce compte n’est pas un partenaire gestionnaire plateforme.');
        }
    }

    private function partnerRole(): Role
    {
        $role = Role::where('slug', self::ROLE_PARTNER)->first();

        if (! $role) {
            throw new RuntimeException('Le rôle gestionnaire_plateforme est introuvable.');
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
                Log::warning('[PARTNER_CREATE_COMPENSATION_KEYCLOAK_DELETED]', [
                    'keycloak_id' => $keycloakId,
                    'reason' => $e->getMessage(),
                ]);
            } else {
                $this->keycloakProvisioning->disableKeycloakUserById($keycloakId);
                Log::warning('[PARTNER_CREATE_COMPENSATION_KEYCLOAK_DISABLED]', [
                    'keycloak_id' => $keycloakId,
                    'reason' => $e->getMessage(),
                ]);
            }
        } catch (Throwable $compensationError) {
            Log::error('[PARTNER_CREATE_COMPENSATION_KEYCLOAK_FAILED]', [
                'keycloak_id' => $keycloakId,
                'original_error' => $e->getMessage(),
                'compensation_error' => $compensationError->getMessage(),
            ]);
        }
    }

    private function normalizeTypePartner(?string $value): string
    {
        return strtoupper(trim((string) $value)) === User::PARTNER_TYPE_LEASE
            ? User::PARTNER_TYPE_LEASE
            : User::PARTNER_TYPE_SIMPLE;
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

        return 'partner_' . $safePhone . '@fleetra.local';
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
