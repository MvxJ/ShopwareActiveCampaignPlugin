<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

enum SubmissionSource: string
{
    case Cms = 'cms';
    case ContactForm = 'contact_form';
}
