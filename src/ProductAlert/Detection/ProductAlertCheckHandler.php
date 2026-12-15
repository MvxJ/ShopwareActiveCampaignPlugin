<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Detection;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ProductAlertCheckHandler
{
    public function __construct(
        private AlertStateChecker $checker,
    ) {
    }

    public function __invoke(ProductAlertCheckMessage $message): void
    {
        $this->checker->check($message->productIds);
    }
}
