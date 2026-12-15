<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class ProductAlertException extends HttpException
{
    public const UNAVAILABLE = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_UNAVAILABLE';
    public const PRODUCT_NOT_FOUND = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_PRODUCT_NOT_FOUND';
    public const TYPE_DISABLED = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_TYPE_DISABLED';
    public const ALREADY_AVAILABLE = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_ALREADY_AVAILABLE';
    public const INVALID_EMAIL = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_INVALID_EMAIL';
    public const INVALID_TARGET_PRICE = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_INVALID_TARGET_PRICE';
    public const CONSENT_REQUIRED = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_CONSENT_REQUIRED';
    public const TOO_MANY_ALERTS = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_TOO_MANY_ALERTS';
    public const TOO_MANY_REQUESTS = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_TOO_MANY_REQUESTS';
    public const INVALID_CONFIRMATION = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_INVALID_CONFIRMATION';
    public const NOT_FOUND = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_NOT_FOUND';
    public const INVALID_STOREFRONT_URL = 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_INVALID_STOREFRONT_URL';

    public static function unavailable(): self
    {
        return new self(Response::HTTP_NOT_FOUND, self::UNAVAILABLE, 'Product alerts are not available in this sales channel.');
    }

    public static function productNotFound(string $productId): self
    {
        return new self(Response::HTTP_NOT_FOUND, self::PRODUCT_NOT_FOUND, 'Could not find the product {{ productId }}.', ['productId' => $productId]);
    }

    public static function typeDisabled(string $type): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::TYPE_DISABLED, 'The alert type "{{ type }}" is not offered.', ['type' => $type]);
    }

    public static function alreadyAvailable(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::ALREADY_AVAILABLE, 'The product is available.');
    }

    public static function invalidEmail(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::INVALID_EMAIL, 'A valid e-mail address is required.');
    }

    public static function invalidTargetPrice(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::INVALID_TARGET_PRICE, 'The target price must be a positive number below the current price.');
    }

    public static function consentRequired(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::CONSENT_REQUIRED, 'The marketing consent is required.');
    }

    public static function tooManyAlerts(int $max): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::TOO_MANY_ALERTS, 'A customer can have at most {{ max }} open product alerts.', ['max' => $max]);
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

    public static function notFound(string $id): self
    {
        return new self(Response::HTTP_NOT_FOUND, self::NOT_FOUND, 'Could not find the product alert {{ id }}.', ['id' => $id]);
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
