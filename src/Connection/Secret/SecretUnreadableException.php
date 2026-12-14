<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Secret;

/**
 * A stored secret cannot be decrypted: the encryption key changed (APP_SECRET rotated, database
 * restored from another environment) or the value was tampered with.
 */
final class SecretUnreadableException extends \RuntimeException
{
}
