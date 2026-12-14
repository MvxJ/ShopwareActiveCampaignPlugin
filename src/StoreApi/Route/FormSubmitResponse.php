<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * {status: pending_confirmation|accepted|confirmed, message}
 *
 * @extends StoreApiResponse<ArrayStruct<array{status: string, message: string}>>
 */
final class FormSubmitResponse extends StoreApiResponse
{
    public function __construct(
        private readonly string $status,
        private readonly string $message,
    ) {
        parent::__construct(new ArrayStruct(['status' => $status, 'message' => $message], 'mvx_active_campaign_form_result'));
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getMessage(): string
    {
        return $this->message;
    }
}
