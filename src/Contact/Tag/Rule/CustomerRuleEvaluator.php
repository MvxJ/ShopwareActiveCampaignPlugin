<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Rule;

use Mvx\ActiveCampaign\Rule\Condition\ActiveCampaignContactRule;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\CheckoutRuleScope;
use Shopware\Core\Checkout\Customer\CustomerCollection;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Content\Rule\RuleCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Rule\Container\Container;
use Shopware\Core\Framework\Rule\Rule;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Evaluates Rule Builder rules for customers outside of a cart: per batch one customer search with
 * the associations customer conditions read, then per customer a clone of the anonymous sales
 * channel context of its channel and language with the customer, its group and its default
 * addresses as active addresses, and Rule::match() on a CheckoutRuleScope in memory.
 *
 * Conditions that need a cart, line items or an order are not matched in this scope (false); the
 * administration warns about them. Rules with ActiveCampaign conditions are not usable (unknown). Unknown results (null): invalid rule, missing rule payload, no
 * context for the channel or an exception of a condition. Callers must keep the current state of
 * tags with an unknown result.
 */
final class CustomerRuleEvaluator implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, Rule|null> rule id => payload, null when not usable */
    private array $payloads = [];

    /** @var array<string, true> rules whose failure was already logged */
    private array $logged = [];

    /**
     * @param EntityRepository<RuleCollection>     $ruleRepository
     * @param EntityRepository<CustomerCollection> $customerRepository
     */
    public function __construct(
        #[Autowire(service: 'rule.repository')]
        private readonly EntityRepository $ruleRepository,
        #[Autowire(service: 'customer.repository')]
        private readonly EntityRepository $customerRepository,
        private readonly BaseContextProvider $contexts,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'rule.written' => 'reset',
            'rule.deleted' => 'reset',
            'rule_condition.written' => 'reset',
            'rule_condition.deleted' => 'reset',
        ];
    }

    /**
     * @param list<string> $customerIds hex
     * @param list<string> $ruleIds     hex
     *
     * @return array<string, array<string, bool|null>> customer id => rule id => result; missing customers are absent
     */
    public function evaluate(array $customerIds, array $ruleIds, Context $context): array
    {
        if ($customerIds === [] || $ruleIds === []) {
            return [];
        }

        $payloads = $this->payloads($ruleIds, $context);
        $usable = array_filter($payloads, static fn (?Rule $rule): bool => $rule !== null);

        $results = [];
        foreach ($usable === [] ? [] : $this->customers($customerIds, $context) as $customerId => $customer) {
            $scope = $this->scope($customer);
            foreach ($payloads as $ruleId => $rule) {
                $results[$customerId][$ruleId] = $rule === null || $scope === null ? null : $this->match($ruleId, $rule, $scope);
            }
        }
        if ($usable === []) {
            foreach ($customerIds as $customerId) {
                $results[$customerId] = array_map(static fn (): ?bool => null, $payloads);
            }
        }

        return $results;
    }

    public function reset(): void
    {
        $this->payloads = [];
        $this->logged = [];
    }

    /**
     * @param list<string> $ruleIds
     *
     * @return array<string, Rule|null>
     */
    private function payloads(array $ruleIds, Context $context): array
    {
        $missing = array_values(array_diff($ruleIds, array_keys($this->payloads)));
        if ($missing !== []) {
            foreach ($missing as $ruleId) {
                $this->payloads[$ruleId] = null;
            }
            // core's RulePayloadSubscriber builds a missing payload on load and unserializes it
            $rules = $this->ruleRepository->search(new Criteria($missing), $context)->getEntities();
            foreach ($rules as $rule) {
                $payload = $rule->getPayload();
                $this->payloads[$rule->getId()] = !$rule->isInvalid() && $payload instanceof Rule && !self::hasActiveCampaignCondition($payload) ? $payload : null;
            }
        }

        return array_intersect_key($this->payloads, array_flip($ruleIds));
    }

    /**
     * @param list<string> $customerIds
     *
     * @return array<string, CustomerEntity>
     */
    private function customers(array $customerIds, Context $context): array
    {
        $criteria = new Criteria($customerIds);
        $criteria->addAssociations([
            'group',
            'salutation',
            'defaultBillingAddress.country',
            'defaultBillingAddress.countryState',
            'defaultShippingAddress.country',
            'defaultShippingAddress.countryState',
        ]);

        $customers = [];
        $entities = $this->customerRepository->search($criteria, $context)->getEntities();
        foreach ($entities as $customer) {
            $customers[$customer->getId()] = $customer;
        }

        return $customers;
    }

    private function scope(CustomerEntity $customer): ?CheckoutRuleScope
    {
        $base = $this->contexts->get($customer->getSalesChannelId(), $customer->getLanguageId());
        if ($base === null) {
            return null;
        }

        if ($customer->getActiveBillingAddress() === null && $customer->getDefaultBillingAddress() !== null) {
            $customer->setActiveBillingAddress($customer->getDefaultBillingAddress());
        }
        if ($customer->getActiveShippingAddress() === null && $customer->getDefaultShippingAddress() !== null) {
            $customer->setActiveShippingAddress($customer->getDefaultShippingAddress());
        }

        $context = clone $base;
        $context->assign([
            'customer' => $customer,
            'currentCustomerGroup' => $customer->getGroup() ?? $base->getCurrentCustomerGroup(),
        ]);

        return new CheckoutRuleScope($context);
    }

    /**
     * ActiveCampaign conditions are not allowed in tag rules (they would flap), so such a rule is
     * not usable here: its tags are kept.
     */
    public static function hasActiveCampaignCondition(Rule $rule): bool
    {
        if ($rule instanceof ActiveCampaignContactRule) {
            return true;
        }
        if ($rule instanceof Container) {
            foreach ($rule->getRules() as $child) {
                if (self::hasActiveCampaignCondition($child)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function match(string $ruleId, Rule $rule, CheckoutRuleScope $scope): ?bool
    {
        try {
            return $rule->match($scope);
        } catch (\Throwable $error) {
            if (!isset($this->logged[$ruleId])) {
                $this->logged[$ruleId] = true;
                $this->logger->warning('ActiveCampaign tag rules: rule could not be evaluated, its tags are kept', [
                    'ruleId' => $ruleId,
                    'error' => $error->getMessage(),
                ]);
            }

            return null;
        }
    }
}
