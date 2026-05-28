<?php

namespace App\Services\Keycloak;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class KeycloakAdminService
{
    private string $baseUrl;
    private string $adminAuthRealm;
    private string $targetRealm;
    private string $adminClientId;
    private string $adminUsername;
    private string $adminPassword;
    private int $timeout;
    private ?string $token = null;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.keycloak.base_url'), '/');
        $this->adminAuthRealm = (string) config('services.keycloak.admin_auth_realm', 'master');
        $this->targetRealm = (string) config('services.keycloak.admin_target_realm', config('services.keycloak.realm', 'proxymgroup'));
        $this->adminClientId = (string) config('services.keycloak.admin_client_id', 'admin-cli');
        $this->adminUsername = (string) config('services.keycloak.admin_username', config('services.keycloak.admin_user'));
        $this->adminPassword = (string) config('services.keycloak.admin_password');
        $this->timeout = (int) config('services.keycloak.timeout', 20);
    }

    public function findUserByUsername(string $username): ?array
    {
        $response = $this->adminRequest()->get($this->realmAdminUrl('/users'), [
            'username' => $username,
            'exact' => 'true',
        ]);

        $this->ensureSuccessful($response, 'Impossible de rechercher l’utilisateur dans Keycloak.');

        $users = $response->json();

        return is_array($users) && ! empty($users) ? $users[0] : null;
    }

    public function createUser(array $payload): string
    {
        $response = $this->adminRequest()->post($this->realmAdminUrl('/users'), $payload);

        if (! in_array($response->status(), [201, 204], true)) {
            $this->ensureSuccessful($response, 'Impossible de créer l’utilisateur dans Keycloak.');
        }

        $location = $response->header('Location');

        if (! $location) {
            throw new RuntimeException('Utilisateur Keycloak créé, mais l’identifiant retourné est introuvable.');
        }

        return basename($location);
    }

    public function updateUser(string $keycloakId, array $payload): void
    {
        $response = $this->adminRequest()->put($this->realmAdminUrl('/users/' . $keycloakId), $payload);

        $this->ensureSuccessful($response, 'Impossible de mettre à jour l’utilisateur dans Keycloak.');
    }

    public function setPassword(string $keycloakId, string $password, bool $temporary = false): void
    {
        $response = $this->adminRequest()->put($this->realmAdminUrl('/users/' . $keycloakId . '/reset-password'), [
            'type' => 'password',
            'value' => $password,
            'temporary' => $temporary,
        ]);

        $this->ensureSuccessful($response, 'Impossible de définir le mot de passe dans Keycloak.');
    }

    public function setUserEnabled(string $keycloakId, bool $enabled): void
    {
        $response = $this->adminRequest()->put($this->realmAdminUrl('/users/' . $keycloakId), [
            'enabled' => $enabled,
        ]);

        $this->ensureSuccessful($response, 'Impossible de changer le statut de l’utilisateur Keycloak.');
    }

    public function deleteUser(string $keycloakId): void
    {
        $response = $this->adminRequest()->delete($this->realmAdminUrl('/users/' . $keycloakId));

        if (! in_array($response->status(), [204, 404], true)) {
            $this->ensureSuccessful($response, 'Impossible de supprimer l’utilisateur Keycloak.');
        }
    }

    public function assignClientRoleToUser(string $keycloakId, string $clientId, string $roleName): void
    {
        $clientId = trim($clientId);
        $roleName = trim($roleName);

        if ($clientId === '' || $roleName === '') {
            return;
        }

        $clientUuid = $this->clientUuid($clientId);
        $role = $this->clientRole($clientUuid, $roleName);

        $response = $this->adminRequest()->post(
            $this->realmAdminUrl("/users/{$keycloakId}/role-mappings/clients/{$clientUuid}"),
            [[
                'id' => $role['id'],
                'name' => $role['name'],
            ]]
        );

        $this->ensureSuccessful($response, "Impossible d’attribuer le rôle Keycloak {$roleName}." );
    }

    private function clientUuid(string $clientId): string
    {
        $response = $this->adminRequest()->get($this->realmAdminUrl('/clients'), [
            'clientId' => $clientId,
        ]);

        $this->ensureSuccessful($response, "Impossible de récupérer le client Keycloak {$clientId}." );

        $clients = $response->json();

        if (! is_array($clients) || empty($clients[0]['id'])) {
            throw new RuntimeException("Client Keycloak introuvable : {$clientId}");
        }

        return (string) $clients[0]['id'];
    }

    private function clientRole(string $clientUuid, string $roleName): array
    {
        $response = $this->adminRequest()->get($this->realmAdminUrl("/clients/{$clientUuid}/roles/{$roleName}"));

        $this->ensureSuccessful($response, "Impossible de récupérer le rôle Keycloak {$roleName}." );

        $role = $response->json();

        if (! is_array($role) || empty($role['id']) || empty($role['name'])) {
            throw new RuntimeException("Rôle Keycloak invalide : {$roleName}");
        }

        return $role;
    }

    private function adminRequest(): PendingRequest
    {
        return Http::timeout($this->timeout)
            ->acceptJson()
            ->withToken($this->adminToken());
    }

    private function adminToken(): string
    {
        if ($this->token) {
            return $this->token;
        }

        if ($this->baseUrl === '' || $this->adminUsername === '' || $this->adminPassword === '') {
            throw new RuntimeException('Configuration Keycloak admin incomplète.');
        }

        $response = Http::asForm()
            ->timeout($this->timeout)
            ->post($this->baseUrl . "/realms/{$this->adminAuthRealm}/protocol/openid-connect/token", [
                'grant_type' => 'password',
                'client_id' => $this->adminClientId,
                'username' => $this->adminUsername,
                'password' => $this->adminPassword,
            ]);

        $this->ensureSuccessful($response, 'Impossible de récupérer le token admin Keycloak.');

        $token = $response->json('access_token');

        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Token admin Keycloak absent dans la réponse.');
        }

        return $this->token = $token;
    }

    private function realmAdminUrl(string $path): string
    {
        return $this->baseUrl . '/admin/realms/' . $this->targetRealm . $path;
    }

    private function ensureSuccessful(Response $response, string $message): void
    {
        if (! $response->successful()) {
            throw new RuntimeException($message . ' Réponse: ' . $response->body());
        }
    }
}
