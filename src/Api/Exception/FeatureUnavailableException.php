<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * HTTP 402 or 403 from an endpoint of a plan feature (custom objects): the account plan does not
 * include the feature. Unlike AuthenticationException it says nothing about the API key, so the
 * connection keeps its status; the feature is recorded as unavailable instead.
 */
final class FeatureUnavailableException extends PermanentApiException
{
    public static function from(ActiveCampaignApiException $error): self
    {
        return new self($error->getMessage(), $error->getStatusCode(), $error->getMethod(), $error->getPath(), $error->getErrorTitles(), $error);
    }
}
