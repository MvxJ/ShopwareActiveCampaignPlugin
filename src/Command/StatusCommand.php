<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Health\ConnectionStateReader;
use Mvx\ActiveCampaign\Health\HealthChecker;
use Mvx\ActiveCampaign\Health\HealthThresholds;
use Mvx\ActiveCampaign\Sync\Queue\QueueInspector;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Module flags, the state of every connection (status, last test, sync counts and errors per type,
 * latest resync run) and the queues. Reads the database only; no ActiveCampaign call.
 */
#[AsCommand(name: 'mvx-active-campaign:status', description: 'Shows the modules, the connections with their sync and error counts, and the queues')]
final class StatusCommand extends Command
{
    public function __construct(
        private readonly ModuleConfig $moduleConfig,
        private readonly ConnectionResolver $connectionResolver,
        private readonly ConnectionModuleGate $moduleGate,
        private readonly ConnectionStateReader $states,
        private readonly QueueInspector $queues,
        private readonly HealthChecker $health,
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('sales-channel', 's', InputOption::VALUE_REQUIRED, 'Sales channel ID; values set for this channel override the global configuration')
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Only this connection ID (default: every connection)');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            Shows the module flags, per connection the status, the last connection test and since when it
            fails, the synced/pending/failed/given-up/skipped records and the last sync per type and the
            latest resync run, and per queue the number of messages and the age of the oldest one (doctrine
            transports only). The health line uses the defaults of mvx-active-campaign:health.

              <info>%command.full_name%</info>
              <info>%command.full_name% --sales-channel=98432def39fc4624b33213a56b8c944d</info>
              <info>%command.full_name% --format=json</info>

            Exit codes: 0 shown, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $salesChannelId = $input->getOption('sales-channel');
        $connectionIds = $input->getOption('connection') === null ? null : ConnectionOption::ids($input, $this->connection);
        if ($json === null || ($salesChannelId !== null && (!\is_string($salesChannelId) || !Uuid::isValid($salesChannelId)))
            || ($input->getOption('connection') !== null && $connectionIds === null)) {
            $io->getErrorStyle()->error('Use a valid --sales-channel and --connection ID and --format=table|json.');

            return self::INVALID;
        }

        $context = Context::createCLIContext();
        $channelConnection = \is_string($salesChannelId) ? $this->connectionResolver->forSalesChannel($salesChannelId, $context) : null;
        if (\is_string($salesChannelId) && $connectionIds === null && $channelConnection !== null) {
            $connectionIds = [$channelConnection->getId()];
        }
        $now = $this->clock->now();
        $connections = $this->states->read($connectionIds);
        $queues = $this->queues->inspect($now);
        $report = $this->health->check(HealthThresholds::DEFAULT_MAX_FAILED, HealthThresholds::DEFAULT_MAX_AGE_MINUTES, \count($connectionIds ?? []) === 1 ? $connectionIds[0] : null, $now);

        $modules = [];
        foreach (Module::cases() as $module) {
            $modules[$module->value] = ['configured' => $this->moduleConfig->isEnabled($module, \is_string($salesChannelId) ? $salesChannelId : null)]
                + (\is_string($salesChannelId) ? ['effective' => $this->moduleGate->isEnabled($module, $salesChannelId, $context)] : []);
        }

        if ($json) {
            OutputFormat::writeJson($output, [
                'modules' => $modules,
                'debugLogging' => $this->moduleConfig->isDebugLogging(),
                'payloadLogging' => $this->moduleConfig->isPayloadLogging(),
                'salesChannelConnection' => $channelConnection?->getId(),
                'connections' => $connections,
                'queues' => $queues,
                'health' => ['level' => $report->level->value, 'summary' => $report->summary()],
            ]);

            return self::SUCCESS;
        }

        if (\is_string($salesChannelId)) {
            $io->text($channelConnection === null
                ? 'No usable ActiveCampaign connection is assigned to this sales channel.'
                : \sprintf('Connection: %s (%s, status %s)', $channelConnection->getName(), $channelConnection->getApiUrl(), $channelConnection->getStatus()->value));
        }
        $io->table(
            \is_string($salesChannelId) ? ['Module', 'Configuration', 'Effective'] : ['Module', 'Status'],
            array_map(static fn (string $name, array $state): array => array_merge(
                [$name, $state['configured'] ? 'enabled' : 'disabled'],
                \array_key_exists('effective', $state) ? [$state['effective'] ? 'enabled' : 'disabled'] : [],
            ), array_keys($modules), array_values($modules)),
        );
        $io->definitionList(
            ['Debug logging' => $this->moduleConfig->isDebugLogging() ? 'on' : 'off'],
            ['Payload logging' => $this->moduleConfig->isPayloadLogging() ? 'on' : 'off'],
        );

        if ($connections === []) {
            $io->note('No ActiveCampaign connection.');
        }
        foreach ($connections as $state) {
            $io->section(\sprintf('%s (%s)', $state['name'], $state['id']));
            $run = $state['latestRun'];
            $io->definitionList(
                ['Status' => $state['status'] . ($state['active'] ? '' : ' (inactive)')],
                ['Account' => $state['accountName'] ?? '-'],
                ['Last test' => ($state['lastTestedAt'] ?? 'never') . ($state['lastTestError'] !== null ? ' - ' . $state['lastTestError'] : '')],
                ['Failing since' => $state['unhealthySince'] ?? '-'],
                ['Latest resync' => \is_array($run) ? \sprintf('%s %s, %s/%s records, %s', \is_scalar($run['trigger']) ? $run['trigger'] : '', \is_scalar($run['status']) ? $run['status'] : '', \is_scalar($run['processed']) ? $run['processed'] : 0, \is_scalar($run['total']) ? $run['total'] : 0, \is_scalar($run['createdAt']) ? $run['createdAt'] : '') : '-'],
            );
            $rows = [];
            foreach ($state['types'] as $type => $counts) {
                $rows[] = [$type, $counts['synced'], $counts['pending'], $counts['failed'] - $counts['givenUp'], $counts['givenUp'], $counts['skipped'], $counts['lastSyncedAt'] ?? '-'];
            }
            $totals = $state['totals'];
            $rows[] = ['total', $totals['synced'], $totals['pending'], $totals['failed'] - $totals['givenUp'], $totals['givenUp'], $totals['skipped'], ''];
            $io->table(['Type', 'Synced', 'Pending', 'Failed (retrying)', 'Given up', 'Skipped', 'Last synced'], $rows);
        }

        $io->section('Queues');
        $io->table(['Transport', 'Messages', 'Oldest waiting'], array_map(
            static fn (string $name, array $queue): array => [$name, $queue['depth'] ?? 'n/a', $queue['oldestAgeSeconds'] === null ? 'n/a' : self::duration($queue['oldestAgeSeconds'])],
            array_keys($queues),
            array_values($queues),
        ));
        $io->writeln($report->summary());

        return self::SUCCESS;
    }

    private static function duration(int $seconds): string
    {
        return match (true) {
            $seconds < 120 => $seconds . ' s',
            $seconds < 7200 => intdiv($seconds, 60) . ' min',
            default => round($seconds / 3600, 1) . ' h',
        };
    }
}
