<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

/**
 * Thrown by a writer when the record cannot be written with the current data (e.g. its e-commerce
 * customer cannot be built). The record is given up with the code; a new change starts again.
 */
final class PermanentSyncException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
