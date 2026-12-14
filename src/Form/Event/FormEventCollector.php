<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Event;

use Shopware\Core\Framework\Event\BusinessEventCollector;
use Shopware\Core\Framework\Event\BusinessEventCollectorEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Makes the double opt-in event of CMS forms selectable in the Flow Builder.
 */
final readonly class FormEventCollector implements EventSubscriberInterface
{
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
        $definition = $this->collector->define(FormDoubleOptInEvent::class);
        if ($definition !== null) {
            $event->getCollection()->set($definition->getName(), $definition);
        }
    }
}
