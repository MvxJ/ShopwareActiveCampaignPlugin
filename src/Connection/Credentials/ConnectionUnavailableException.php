<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Credentials;

/**
 * No usable credentials for a connection: it does not exist, has no API key, or the key cannot be
 * decrypted. Sync code must skip the connection; there is no fallback to another account.
 */
final class ConnectionUnavailableException extends \RuntimeException
{
}
