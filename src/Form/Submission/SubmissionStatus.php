<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

enum SubmissionStatus: string
{
    case PendingConfirmation = 'pending_confirmation';
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Expired = 'expired';
}
