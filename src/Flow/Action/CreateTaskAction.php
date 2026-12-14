<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Action;

use Mvx\ActiveCampaign\Flow\FlowActionType;
use Shopware\Core\Framework\Event\OrderAware;

/**
 * CRM action on the deal of the flow's order (module crm).
 */
final class CreateTaskAction extends AbstractActiveCampaignFlowAction
{
    public static function type(): FlowActionType
    {
        return FlowActionType::CreateTask;
    }

    public function requirements(): array
    {
        return [OrderAware::class];
    }
}
