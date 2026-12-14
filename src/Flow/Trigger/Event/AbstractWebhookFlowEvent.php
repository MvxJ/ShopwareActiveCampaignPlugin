<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Trigger\Event;

use Mvx\ActiveCampaign\Flow\Aware\ActiveCampaignContactAware;
use Shopware\Core\Checkout\Customer\CustomerDefinition;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\CustomerAware;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\EventData\ScalarValueType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\MailAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Flow trigger from an ActiveCampaign webhook (dispatched in the queue worker by
 * Trigger\WebhookFlowBridge) for one Shopware customer of the contact. Mails go to the customer's
 * address in the customer's sales channel.
 */
abstract class AbstractWebhookFlowEvent extends Event implements FlowEventAware, CustomerAware, MailAware, ScalarValuesAware, ActiveCampaignContactAware
{
    private ?MailRecipientStruct $mailRecipientStruct = null;

    /**
     * @param array<string, scalar|null> $values scalar values of the event (see scalarNames())
     */
    final public function __construct(
        private readonly Context $context,
        private readonly string $customerId,
        private readonly string $salesChannelId,
        private readonly string $email,
        private readonly string $recipientName,
        private readonly string $connectionId,
        private readonly string $contactId,
        private readonly array $values,
    ) {
    }

    /**
     * @return list<string> names of the scalar values of the event (strings)
     */
    abstract public static function scalarNames(): array;

    public static function getAvailableData(): EventDataCollection
    {
        $data = (new EventDataCollection())
            ->add('customer', new EntityType(CustomerDefinition::class))
            ->add('email', new ScalarValueType(ScalarValueType::TYPE_STRING))
            ->add('activeCampaignContactId', new ScalarValueType(ScalarValueType::TYPE_STRING));
        foreach (static::scalarNames() as $name) {
            $data->add($name, new ScalarValueType(ScalarValueType::TYPE_STRING));
        }

        return $data;
    }

    public function getValues(): array
    {
        $values = ['email' => $this->email, 'activeCampaignContactId' => $this->contactId];
        foreach (static::scalarNames() as $name) {
            $values[$name] = $this->values[$name] ?? null;
        }

        return $values;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getCustomerId(): string
    {
        return $this->customerId;
    }

    public function getSalesChannelId(): string
    {
        return $this->salesChannelId;
    }

    public function getMailStruct(): MailRecipientStruct
    {
        return $this->mailRecipientStruct ??= new MailRecipientStruct([$this->email => $this->recipientName !== '' ? $this->recipientName : $this->email]);
    }

    public function getActiveCampaignContactId(): string
    {
        return $this->contactId;
    }

    public function getActiveCampaignConnectionId(): string
    {
        return $this->connectionId;
    }
}
