<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Action;

use Mvx\ActiveCampaign\Flow\FlowActionType;

final class UnsubscribeListAction extends AbstractActiveCampaignFlowAction
{
    public static function type(): FlowActionType
    {
        return FlowActionType::UnsubscribeList;
    }
}
