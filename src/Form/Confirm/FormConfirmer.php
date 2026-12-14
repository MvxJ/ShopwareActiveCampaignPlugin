<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Confirm;

use Mvx\ActiveCampaign\Form\Queue\SubmitFormMessage;
use Mvx\ActiveCampaign\Form\Submission\ConfirmToken;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStatus;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Symfony\Component\Clock\ClockInterface;

/**
 * Double opt-in confirmation: a valid token within seven days queues the submission once. A second
 * click on the same link is answered like the first, without a new message.
 */
final readonly class FormConfirmer
{
    public function __construct(
        private SubmissionStore $store,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return bool false for an unknown, wrong or expired link
     */
    public function confirm(string $id, string $token): bool
    {
        $record = $this->store->find($id);
        if ($record === null || !ConfirmToken::matches($token, $record->confirmHash)) {
            return false;
        }

        if ($record->status !== SubmissionStatus::PendingConfirmation) {
            return \in_array($record->status, [SubmissionStatus::Queued, SubmissionStatus::Sent, SubmissionStatus::Failed], true);
        }

        $now = $this->clock->now();
        if ($record->createdAt < $now->modify('-' . ConfirmToken::VALID_DAYS . ' days')) {
            return false;
        }

        if ($this->store->confirm($record->id, $now)) {
            $this->dispatcher->dispatch(new SubmitFormMessage($record->connectionId, $record->id));
        }

        return true;
    }
}
