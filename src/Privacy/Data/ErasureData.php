<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Mvx\ActiveCampaign\Privacy\Erasure\ErasureStore;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * Earlier erasures of the person (export only: the erasure list is kept, see NoPersonalData).
 */
final readonly class ErasureData implements SubjectDataProviderInterface
{
    public function __construct(
        private ErasureStore $store,
    ) {
    }

    public function key(): string
    {
        return 'erasures';
    }

    public function export(ErasureSubject $subject): array
    {
        $result = [];
        foreach ($subject->emails as $email) {
            array_push($result, ...$this->store->findByEmail($email));
        }

        return $result;
    }
}
