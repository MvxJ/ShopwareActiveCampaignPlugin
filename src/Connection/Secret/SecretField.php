<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Secret;

enum SecretField: string
{
    case ApiKey = 'api_key';
    case EventKey = 'event_key';
    case WebhookToken = 'webhook_token';

    public function ciphertextColumn(): string
    {
        return $this->value . '_ciphertext';
    }

    public function hintColumn(): string
    {
        return $this->value . '_hint';
    }
}
