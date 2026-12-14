<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Account;

use Mvx\ActiveCampaign\Api\Http\RestClient;

/**
 * Information about the ActiveCampaign account itself (not CRM accounts, see CrudResourceType::Accounts).
 */
final readonly class AccountClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function info(): AccountInfo
    {
        return AccountInfo::fromArray($this->rest->get('settings/account')->json()->requiredObject('account')->raw());
    }
}
