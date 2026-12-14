<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

enum HttpMethod: string
{
    case Get = 'GET';
    case Post = 'POST';
    case Put = 'PUT';
    case Delete = 'DELETE';

    /**
     * Whether sending the request twice has the same effect as sending it once.
     */
    public function isIdempotent(): bool
    {
        return $this !== self::Post;
    }
}
