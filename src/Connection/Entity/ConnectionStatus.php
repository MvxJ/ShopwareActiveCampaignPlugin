<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

enum ConnectionStatus: string
{
    /** Created without a successful connection test (e.g. through the plain Admin API). */
    case Untested = 'untested';
    case Ok = 'ok';
    case InvalidCredentials = 'invalid_credentials';
    case Unreachable = 'unreachable';
    /** The stored API key cannot be decrypted, usually because the encryption key changed. */
    case CredentialsUnreadable = 'credentials_unreadable';

    public function isUsable(): bool
    {
        return match ($this) {
            self::InvalidCredentials, self::CredentialsUnreadable => false,
            default => true,
        };
    }
}
