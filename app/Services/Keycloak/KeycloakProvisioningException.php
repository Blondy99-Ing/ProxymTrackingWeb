<?php

namespace App\Services\Keycloak;

use RuntimeException;
use Throwable;

class KeycloakProvisioningException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly ?string $keycloakId = null,
        private readonly bool $keycloakCreated = false,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function keycloakId(): ?string
    {
        return $this->keycloakId;
    }

    public function keycloakCreated(): bool
    {
        return $this->keycloakCreated;
    }
}
