<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationException;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shows what other integrations left in the ActiveCampaign account of a connection (read only).
 */
#[AsCommand(name: 'mvx-active-campaign:migration:detect', description: 'Detects DeepData connections, contacts and fields of other integrations')]
final class MigrationDetectCommand extends Command
{
    public function __construct(
        private readonly MigrationManager $manager,
        private readonly MigrationRunner $runner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: the only active connection)');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            Reads the DeepData connections that are not the plugin's own (with their order and customer
            totals), the number of contacts and the contact fields of shop integrations with the source the
            plugin can feed them from. Nothing is written.

              <info>%command.full_name% --connection=0190c0ffee...</info>
              <info>%command.full_name% --format=json</info>

            Exit codes: 0 done, 1 ActiveCampaign or the connection failed, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $connectionId = $this->runner->connectionId($input);
        if ($json === null || $connectionId === null) {
            $io->getErrorStyle()->error('Use one valid --connection (needed with several active connections) and --format=table|json.');

            return self::INVALID;
        }

        try {
            $detected = $this->manager->detect($connectionId);
        } catch (MigrationException|ActiveCampaignApiException $error) {
            $io->getErrorStyle()->error($error->getMessage());

            return self::FAILURE;
        }

        if ($json) {
            OutputFormat::writeJson($output, $detected);

            return self::SUCCESS;
        }

        $connections = \is_array($detected['connections']) ? $detected['connections'] : [];
        $io->section('DeepData connections of other integrations');
        $io->table(['ID', 'Integration', 'Service', 'Name', 'Orders', 'Customers', 'Last order'], array_map(
            static fn (array $row): array => [$row['id'], $row['label'], $row['service'], $row['name'], $row['orders'], $row['customers'], $row['lastOrderAt'] ?? '-'],
            array_filter($connections, 'is_array'),
        ));
        $fields = \is_array($detected['fields']) ? $detected['fields'] : [];
        $io->section('Contact fields of shop integrations');
        $io->table(['ID', 'Title', 'Tag', 'Proposed source'], array_map(
            static fn (array $row): array => [$row['id'], $row['title'], $row['perstag'], $row['source'] ?? '(keep as it is)'],
            array_filter($fields, 'is_array'),
        ));
        $io->definitionList(
            ['Contacts in ActiveCampaign' => \is_scalar($detected['contacts']) ? (string) $detected['contacts'] : '0'],
            ['Suggested DeepData connection' => \is_scalar($detected['suggestedConnectionId']) ? (string) $detected['suggestedConnectionId'] : '-'],
            ['Warnings' => \is_array($detected['warnings']) && $detected['warnings'] !== [] ? implode(', ', array_filter($detected['warnings'], 'is_string')) : '-'],
        );

        return self::SUCCESS;
    }
}
