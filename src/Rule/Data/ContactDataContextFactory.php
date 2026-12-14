<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Rule\Data;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Psr\Log\LoggerInterface;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Decorates the sales channel context factory (storefront, Store API, order based flow scopes,
 * logins): when the context has a customer, some rule uses an ActiveCampaign condition and the
 * channel's connection has the ruleBuilder module on, the customer's stored ActiveCampaign data is
 * added as an extension with one query. Rule evaluation itself never queries anything.
 */
final class ContactDataContextFactory extends AbstractSalesChannelContextFactory
{
    public function __construct(
        private readonly AbstractSalesChannelContextFactory $decorated,
        private readonly RuleUsageFlag $usage,
        private readonly ConnectionModuleGate $gate,
        private readonly RemoteContactDataLoader $loader,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getDecorated(): AbstractSalesChannelContextFactory
    {
        return $this->decorated;
    }

    public function create(string $token, string $salesChannelId, array $options = []): SalesChannelContext
    {
        $context = $this->decorated->create($token, $salesChannelId, $options);
        $customer = $context->getCustomer();
        if ($customer === null || $customer->hasExtension(ActiveCampaignContactData::EXTENSION) || !$this->usage->anyRuleUsesAcConditions()) {
            return $context;
        }

        try {
            $connection = $this->gate->connectionFor(Module::RuleBuilder, $salesChannelId, $context->getContext());
            if ($connection !== null) {
                $customer->addExtension(ActiveCampaignContactData::EXTENSION, $this->loader->load($connection->getId(), $customer->getId(), $customer->getEmail()));
            }
        } catch (\Throwable $error) {
            // the context must always be created; without the extension no ActiveCampaign condition matches
            $this->logger->warning('ActiveCampaign rule data could not be loaded', ['salesChannelId' => $salesChannelId, 'error' => $error->getMessage()]);
        }

        return $context;
    }
}
