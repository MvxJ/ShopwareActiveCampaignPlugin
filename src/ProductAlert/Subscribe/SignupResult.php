<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Subscribe;

use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlert;

final readonly class SignupResult
{
    public const PENDING = 'pending_confirmation';
    public const ACTIVE = 'active';

    public function __construct(
        public string $status,
        public ?ProductAlert $alert,
    ) {
    }
}
