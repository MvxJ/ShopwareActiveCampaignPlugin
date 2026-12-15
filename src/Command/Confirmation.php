<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Confirmation of destructive commands: asked in interactive mode only, so --no-interaction (cron,
 * CI) and --force skip it.
 */
final class Confirmation
{
    public static function confirmed(InputInterface $input, SymfonyStyle $io, string $question, bool $force): bool
    {
        if ($force || !$input->isInteractive()) {
            return true;
        }
        if ($io->confirm($question, false)) {
            return true;
        }
        $io->warning('Aborted.');

        return false;
    }

    private function __construct()
    {
    }
}
