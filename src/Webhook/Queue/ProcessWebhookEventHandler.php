<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Queue;

use Doctrine\DBAL\Exception as DbalException;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Webhook\Event\ActiveCampaignWebhookReceivedEvent;
use Mvx\ActiveCampaign\Webhook\Handler\ModuleBoundWebhookEventHandlerInterface;
use Mvx\ActiveCampaign\Webhook\Handler\WebhookEventHandlerInterface;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStatus;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Runs the handler of a stored webhook event (module webhooks, or the module of a
 * ModuleBoundWebhookEventHandlerInterface handler) and finishes the inbox row (processed, ignored with a
 * reason, failed with the error); a processed event is announced with
 * ActiveCampaignWebhookReceivedEvent after its writes. Only received rows are processed, so a duplicate message does
 * nothing. Database errors reach the Messenger retry; other errors fail the event (logged).
 */
#[AsMessageHandler]
final readonly class ProcessWebhookEventHandler
{
    /**
     * @param iterable<WebhookEventHandlerInterface> $handlers
     */
    public function __construct(
        private WebhookEventStore $store,
        private ConnectionResolver $resolver,
        private ModuleConfig $moduleConfig,
        private EventDispatcherInterface $dispatcher,
        #[AutowireIterator(WebhookEventHandlerInterface::TAG)]
        private iterable $handlers,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ProcessWebhookEventMessage $message): void
    {
        $event = $this->store->find($message->eventId);
        if ($event === null || $event->status !== WebhookEventStatus::Received) {
            return;
        }

        $context = Context::createCLIContext();
        $handler = $this->handlerFor($event->type);
        $module = $handler instanceof ModuleBoundWebhookEventHandlerInterface ? $handler->module() : Module::Webhooks;
        $connection = $this->resolver->get($event->connectionId, $context);
        if ($connection === null || !ConnectionResolver::isUsable($connection)
            || !$this->moduleConfig->isEnabled($module) || !ConnectionModuleGate::allows($connection, $module)) {
            $this->store->finish($event->id, WebhookEventStatus::Ignored, 'connection_inactive', new \DateTimeImmutable());

            return;
        }

        if ($handler === null) {
            $this->store->finish($event->id, WebhookEventStatus::Ignored, 'unsupported_type', new \DateTimeImmutable());

            return;
        }

        try {
            $result = $handler->handle($event->parsed(), $connection);
        } catch (DbalException $error) {
            throw $error;
        } catch (\Throwable $error) {
            $this->store->finish($event->id, WebhookEventStatus::Failed, $error->getMessage(), new \DateTimeImmutable());
            $this->logger->error('ActiveCampaign webhook event failed', ['connectionId' => $event->connectionId, 'type' => $event->type, 'eventId' => $event->id, 'exception' => $error]);

            return;
        }

        $this->store->finish($event->id, $result->status, $result->reason, new \DateTimeImmutable());
        if ($result->status === WebhookEventStatus::Processed) {
            $this->dispatcher->dispatch(new ActiveCampaignWebhookReceivedEvent($event->connectionId, $event->type, $event->payload, $result->status, $context));
        }
    }

    private function handlerFor(string $type): ?WebhookEventHandlerInterface
    {
        foreach ($this->handlers as $handler) {
            if (\in_array($type, $handler->types(), true)) {
                return $handler;
            }
        }

        return null;
    }
}
