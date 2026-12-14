<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Trigger;

use Mvx\ActiveCampaign\Flow\Trigger\Event\AbstractWebhookFlowEvent;
use Mvx\ActiveCampaign\Flow\Trigger\Event\ContactSubscribedEvent;
use Mvx\ActiveCampaign\Flow\Trigger\Event\ContactTagAddedEvent;
use Mvx\ActiveCampaign\Flow\Trigger\Event\ContactTagRemovedEvent;
use Mvx\ActiveCampaign\Flow\Trigger\Event\ContactUnsubscribedEvent;
use Mvx\ActiveCampaign\Flow\Trigger\Event\DealUpdatedEvent;
use Shopware\Core\Framework\Event\BusinessEventCollector;
use Shopware\Core\Framework\Event\BusinessEventCollectorEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Makes the webhook triggers selectable in the Flow Builder.
 */
final readonly class FlowTriggerCollector implements EventSubscriberInterface
{
    /**
     * Webhook type => trigger event class.
     *
     * @var array<string, class-string<AbstractWebhookFlowEvent>>
     */
    public const TRIGGERS = [
        'unsubscribe' => ContactUnsubscribedEvent::class,
        'subscribe' => ContactSubscribedEvent::class,
        'contact_tag_added' => ContactTagAddedEvent::class,
        'contact_tag_removed' => ContactTagRemovedEvent::class,
        'deal_update' => DealUpdatedEvent::class,
    ];

    public function __construct(
        private BusinessEventCollector $collector,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [BusinessEventCollectorEvent::NAME => 'collect'];
    }

    public function collect(BusinessEventCollectorEvent $event): void
    {
        foreach (self::TRIGGERS as $class) {
            $definition = $this->collector->define($class);
            if ($definition !== null) {
                $event->getCollection()->set($definition->getName(), $definition);
            }
        }
    }
}
