<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Doctrine\DBAL\Exception as DbalException;
use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs a stateless operation (no sync state row) with the same error classification as the record
 * sync. A temporary error requeues the message with the next attempt number and the backoff delay;
 * a 429 requeues it after Retry-After; a permanent error or the last attempt drops it with an error log.
 */
final readonly class OperationRetrier
{
    public function __construct(
        private FailureClassifier $classifier,
        private SyncRetryPolicy $policy,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param callable(): void $operation
     *
     * @return bool true when the operation succeeded
     */
    public function run(AbstractOperationMessage $message, callable $operation): bool
    {
        try {
            $operation();

            return true;
        } catch (DbalException $error) {
            throw $error;
        } catch (\Throwable $error) {
            $failure = $this->classifier->classify($error);
            $context = [
                'message' => $message::class,
                'connectionId' => $message->connectionId,
                'attempt' => $message->attempt + 1,
                'errorCode' => $failure->code,
            ];

            if ($failure->outcome === FailureOutcome::RateLimited) {
                $this->dispatcher->dispatch($message, $this->policy->rateLimitDelayMs($failure->retryAfterSeconds ?? 1));

                return false;
            }

            $delay = $failure->outcome === FailureOutcome::GiveUp ? null : $this->policy->delaySeconds($message->attempt);
            if ($delay === null) {
                $this->logger->error('ActiveCampaign operation gave up: ' . $failure->message, $context + ['exception' => $error]);

                return false;
            }

            $this->dispatcher->dispatch($message->withAttempt($message->attempt + 1), $delay * 1000);
            $this->logger->warning('ActiveCampaign operation failed, retry scheduled', $context + ['delaySeconds' => $delay]);

            return false;
        }
    }
}
