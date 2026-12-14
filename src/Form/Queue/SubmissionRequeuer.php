<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Queue;

use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;

/**
 * Queues submissions again whose message was lost (queued, no retry due for five minutes). Run by
 * the sync retry task.
 */
final readonly class SubmissionRequeuer
{
    public const LOST_AFTER_SECONDS = 300;
    private const BATCH = 500;

    public function __construct(
        private SubmissionStore $store,
        private SyncDispatcher $dispatcher,
    ) {
    }

    public function run(\DateTimeImmutable $now): int
    {
        $submissions = $this->store->findLostQueued($now->modify('-' . self::LOST_AFTER_SECONDS . ' seconds'), self::BATCH);
        foreach ($submissions as $submission) {
            $this->dispatcher->dispatch(new SubmitFormMessage($submission['connectionId'], $submission['id']));
        }

        return \count($submissions);
    }
}
