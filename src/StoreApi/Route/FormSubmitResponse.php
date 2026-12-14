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
    public function __construct(string $status, string $message)
    {
        parent::__construct(new ArrayStruct(['status' => $status, 'message' => $message], 'mvx_active_campaign_form_result'));
    }

    public function getStatus(): string
    {
        $status = $this->object->get('status');

        return \is_string($status) ? $status : '';
    }

    public function getMessage(): string
    {
        $message = $this->object->get('message');

        return \is_string($message) ? $message : '';
    }
}
