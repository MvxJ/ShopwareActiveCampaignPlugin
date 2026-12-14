<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Runs every LocalDataEraserInterface for a person.
 */
final readonly class LocalDataEraser
{
    /**
     * @param iterable<LocalDataEraserInterface> $erasers
     */
    public function __construct(
        #[AutowireIterator(LocalDataEraserInterface::ERASER_TAG)]
        private iterable $erasers,
    ) {
    }

    /**
     * @return array<string, int> affected rows per table
     */
    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): array
    {
        $counts = [];
        if ($subject->isEmpty()) {
            return $counts;
        }
        foreach ($this->erasers as $eraser) {
            $counts[implode(',', $eraser::tables())] = $eraser->erase($subject, $now);
        }

        return $counts;
    }
}
