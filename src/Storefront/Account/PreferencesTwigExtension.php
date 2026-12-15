<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Storefront\Account;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Contact\Preference\CustomerPreferences;
use Mvx\ActiveCampaign\Contact\Preference\ManageableList;
use Mvx\ActiveCampaign\Contact\Preference\ManageableListProvider;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceReader;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions of the storefront templates (local data only, memoized per request):
 *
 *  - mvx_active_campaign_preferences_available(context): the account menu entry, for logged-in
 *    customers with at least one manageable list;
 *  - mvx_active_campaign_signup_lists(context): lists offered at registration and checkout, without
 *    those a logged-in customer already receives or waits for.
 */
final class PreferencesTwigExtension extends AbstractExtension implements ResetInterface
{
    /** @var array<string, mixed> */
    private array $memory = [];

    public function __construct(
        private readonly ConnectionModuleGate $gate,
        private readonly ManageableListProvider $lists,
        private readonly PreferenceReader $reader,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('mvx_active_campaign_preferences_available', $this->preferencesAvailable(...)),
            new TwigFunction('mvx_active_campaign_signup_lists', $this->signupLists(...)),
        ];
    }

    public function preferencesAvailable(SalesChannelContext $context): bool
    {
        $customer = $context->getCustomer();
        if ($customer === null || $customer->getGuest()) {
            return false;
        }
        $key = 'available|' . $context->getToken();
        if (!\array_key_exists($key, $this->memory)) {
            $connection = $this->gate->connectionFor(Module::Contacts, $context->getSalesChannelId(), $context->getContext());
            $this->memory[$key] = $connection !== null && $this->lists->lists(
                $connection->getId(),
                $context->getSalesChannelId(),
                $customer->getLanguageId(),
                $customer->getGroupId(),
                true,
                $context->getLanguageId(),
            ) !== [];
        }

        return $this->memory[$key] === true;
    }

    /**
     * @return list<ManageableList>
     */
    public function signupLists(SalesChannelContext $context): array
    {
        $connection = $this->gate->connectionFor(Module::Contacts, $context->getSalesChannelId(), $context->getContext());
        if ($connection === null) {
            return [];
        }
        $customer = $context->getCustomer();
        $offered = array_filter($this->lists->lists(
            $connection->getId(),
            $context->getSalesChannelId(),
            $customer?->getLanguageId() ?? $context->getLanguageId(),
            $customer?->getGroupId() ?? $context->getCurrentCustomerGroup()->getId(),
            $customer === null || !$customer->getGuest(),
            $context->getLanguageId(),
        ), static fn (ManageableList $list): bool => $list->offerAtSignup);
        if ($offered !== [] && $customer !== null && !$customer->getGuest()) {
            foreach ($this->reader->read($context)->lists as $list) {
                if ($list['status'] !== CustomerPreferences::STATUS_UNSUBSCRIBED) {
                    unset($offered[$list['listId']]);
                }
            }
        }

        return array_values($offered);
    }

    public function reset(): void
    {
        $this->memory = [];
    }
}
