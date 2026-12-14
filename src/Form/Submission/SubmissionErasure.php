<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeleteEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Reduces the form submissions of a customer or newsletter recipient that is deleted in the shop to
 * their consent proof (SubmissionStore::reduceByEmailHashes()). The addresses are read before the delete.
 */
final readonly class SubmissionErasure implements EventSubscriberInterface
{
    private const ENTITIES = ['customer', 'newsletter_recipient'];

    public function __construct(
        private Connection $connection,
        private SubmissionStore $store,
        private EmailHasher $hasher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [EntityDeleteEvent::class => 'beforeDelete'];
    }

    public function beforeDelete(EntityDeleteEvent $event): void
    {
        $ids = [];
        foreach ($event->getCommands() as $command) {
            $id = $command->getPrimaryKey()['id'] ?? null;
            if ($command instanceof DeleteCommand && \in_array($command->getEntityName(), self::ENTITIES, true) && \is_string($id)) {
                $ids[$command->getEntityName()][] = $id;
            }
        }
        if ($ids === []) {
            return;
        }

        try {
            $emails = [];
            foreach ($ids as $entity => $entityIds) {
                $emails = [...$emails, ...$this->connection->fetchFirstColumn(
                    'SELECT `email` FROM `' . $entity . '` WHERE `id` IN (:ids)',
                    ['ids' => $entityIds],
                    ['ids' => ArrayParameterType::BINARY],
                )];
            }
        } catch (\Throwable $e) {
            $this->logger->error('Form submissions of deleted contacts could not be read: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return;
        }

        $emails = array_values(array_filter($emails, \is_string(...)));
        if ($emails !== []) {
            $hashes = [];
            foreach ($emails as $email) {
                $hashes[SubmissionStore::emailHash($email)] = $this->hasher->hash($email);
            }
            $event->addSuccess(fn () => $this->store->reduceByEmailHashes($hashes, new \DateTimeImmutable()));
        }
    }
}
