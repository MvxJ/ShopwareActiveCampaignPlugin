<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataHandler;
use Mvx\ActiveCampaign\Sync\Metadata\RefreshMetadataMessage;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Refreshes the cached ActiveCampaign metadata (lists, tags, fields, pipelines, schemas, webhooks,
 * ...) of the connections, like the hourly task metadata_refresh but now.
 */
#[AsCommand(name: 'mvx-active-campaign:metadata:refresh', description: 'Refreshes the cached ActiveCampaign metadata (lists, tags, fields, ...) of the connections')]
final class MetadataRefreshCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ConnectionResolver $resolver,
        private readonly RefreshMetadataHandler $handler,
        private readonly SyncDispatcher $dispatcher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: every active connection)')
            ->addOption('queue', null, InputOption::VALUE_NONE, 'Queue the refresh for a worker instead of running it now');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            Reads lists, tags, custom fields, pipelines, custom object schemas and the webhook and tracking
            setup from ActiveCampaign and stores them for the administration and the sync. Runs now, so
            the exit code tells whether it worked; <info>--queue</info> hands it to a worker instead.

              <info>%command.full_name%</info>
              <info>%command.full_name% --connection=0190c0ffee... --format=json</info>
              <info>%command.full_name% --queue</info>

            Exit codes: 0 refreshed (or queued), 1 a connection failed or is unusable, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $ids = ConnectionOption::ids($input, $this->connection);
        if ($json === null || $ids === null) {
            $io->getErrorStyle()->error('Use a valid --connection ID and --format=table|json.');

            return self::INVALID;
        }

        $queue = (bool) $input->getOption('queue');
        $context = Context::createCLIContext();
        $rows = [];
        $failed = false;
        foreach ($ids as $id) {
            $connection = $this->resolver->get($id, $context);
            if ($connection === null || !ConnectionResolver::isUsable($connection)) {
                $rows[] = ['connectionId' => $id, 'name' => $connection?->getName(), 'result' => 'unusable', 'error' => 'Connection is missing, inactive or has unusable credentials.'];
                $failed = true;

                continue;
            }
            if ($queue) {
                $this->dispatcher->dispatch(new RefreshMetadataMessage($id));
                $rows[] = ['connectionId' => $id, 'name' => $connection->getName(), 'result' => 'queued', 'error' => null];

                continue;
            }
            try {
                $this->handler->refresh($connection);
                $rows[] = ['connectionId' => $id, 'name' => $connection->getName(), 'result' => 'refreshed', 'error' => null];
            } catch (ActiveCampaignApiException|ConnectionUnavailableException $e) {
                $rows[] = ['connectionId' => $id, 'name' => $connection->getName(), 'result' => 'failed', 'error' => $e->getMessage()];
                $failed = true;
            }
        }

        if ($json) {
            OutputFormat::writeJson($output, ['connections' => $rows]);
        } elseif ($rows === []) {
            $io->note('No active connection.');
        } else {
            $io->table(['Connection', 'ID', 'Result', 'Error'], array_map(
                static fn (array $row): array => [$row['name'] ?? '-', $row['connectionId'], $row['result'], $row['error'] ?? '-'],
                $rows,
            ));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
