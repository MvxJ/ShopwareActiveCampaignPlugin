<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Security;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Symfony\Component\HttpFoundation\Response;

/**
 * Result of InboundGuard: either the answer to send at once or the connection to work with.
 */
final readonly class InboundCheck
{
    private function __construct(
        public ?Response $response,
        public ?ConnectionEntity $connection,
    ) {
    }

    public static function answer(Response $response): self
    {
        return new self($response, null);
    }

    public static function accept(ConnectionEntity $connection): self
    {
        return new self(null, $connection);
    }
}
