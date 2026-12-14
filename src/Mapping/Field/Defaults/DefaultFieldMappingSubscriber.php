<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Defaults;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Queues the default field mappings of every new connection.
 */
final readonly class DefaultFieldMappingSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private SyncDispatcher $dispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConnectionDefinition::ENTITY_NAME . '.written' => 'onConnectionWritten'];
    }

    public function onConnectionWritten(EntityWrittenEvent $event): void
    {
        foreach ($event->getWriteResults() as $result) {
            $id = $result->getPrimaryKey();
            if ($result->getOperation() === EntityWriteResult::OPERATION_INSERT && \is_string($id)) {
                $this->dispatcher->dispatch(new CreateDefaultFieldMappingsMessage($id));
            }
        }
    }
}
