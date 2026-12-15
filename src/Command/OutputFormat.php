<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The --format option of the commands: table (default) or json. JSON goes to stdout alone (errors
 * go to stderr), so cron jobs and CI pipelines can parse it.
 */
final class OutputFormat
{
    public static function configure(Command $command): void
    {
        $command->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: table or json', 'table');
    }

    /**
     * @return bool|null null for an unknown format
     */
    public static function isJson(InputInterface $input): ?bool
    {
        return match ($input->getOption('format')) {
            'json' => true,
            'table', null => false,
            default => null,
        };
    }

    public static function writeJson(OutputInterface $output, mixed $data): void
    {
        $output->writeln(json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
    }

    private function __construct()
    {
    }
}
