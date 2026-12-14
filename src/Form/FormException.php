<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class FormException extends HttpException
{
    public const FORM_NOT_FOUND = 'MVX_ACTIVE_CAMPAIGN__FORM_NOT_FOUND';
    public const TOO_MANY_REQUESTS = 'MVX_ACTIVE_CAMPAIGN__FORM_TOO_MANY_REQUESTS';
    public const INVALID_CONFIRMATION = 'MVX_ACTIVE_CAMPAIGN__FORM_INVALID_CONFIRMATION';
    public const INVALID_STOREFRONT_URL = 'MVX_ACTIVE_CAMPAIGN__FORM_INVALID_STOREFRONT_URL';

    public static function notFound(string $slotId): self
    {
        return new self(Response::HTTP_NOT_FOUND, self::FORM_NOT_FOUND, 'Could not find the form {{ slotId }}.', ['slotId' => $slotId]);
    }

    /**
     * "seconds" is the parameter Shopware 6.7 turns into the Retry-After header.
     */
    public static function tooManyRequests(int $seconds): self
    {
        return new self(Response::HTTP_TOO_MANY_REQUESTS, self::TOO_MANY_REQUESTS, 'Too many requests, try again in {{ seconds }} seconds.', ['seconds' => max(1, $seconds)]);
    }

    public static function invalidConfirmation(): self
    {
        return new self(Response::HTTP_NOT_FOUND, self::INVALID_CONFIRMATION, 'The confirmation link is invalid or expired.');
    }

    public static function invalidStorefrontUrl(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::INVALID_STOREFRONT_URL, 'The storefront URL is not a domain of the sales channel.');
    }

    public function retryAfter(): ?int
    {
        $seconds = $this->getParameter('seconds');

        return \is_int($seconds) ? $seconds : null;
    }
}
