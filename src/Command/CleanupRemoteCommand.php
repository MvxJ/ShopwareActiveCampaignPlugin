<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Removal\ConnectionRemoteCleanupInterface;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookUrlBuilder;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Removes data the connections created in ActiveCampaign without deleting the connections (the
 * remote cleanups of the connection removal). --orphans also deletes webhooks of connections that
 * no longer exist, found in the accounts of the remaining connections. While the webhook module is
 * on, the next metadata refresh registers the webhook again.
 */
#[AsCommand(name: 'mvx-active-campaign:cleanup-remote', description: 'Removes webhooks (and optionally the DeepData connection) of connections in ActiveCampaign')]
final class CleanupRemoteCommand extends Command
{
    private const ONLY = ['webhooks' => ['webhooks'], 'deepData' => ['deepDataConnection'], 'all' => null];

    /**
     * @param iterable<ConnectionRemoteCleanupInterface> $cleanups
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ConnectionResolver $resolver,
        private readonly ConnectionClientProvider $clients,
        #[AutowireIterator(ConnectionRemoteCleanupInterface::TAG)]
        private readonly iterable $cleanups,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: every active connection)')
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'webhooks, deepData or all', 'webhooks')
            ->addOption('orphans', null, InputOption::VALUE_NONE, 'Also delete webhooks of connections that no longer exist')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only list the webhooks that would be deleted')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Do not ask for confirmation')
            ->setHelp(<<<'HELP'
                Deletes what the connections created in ActiveCampaign. Asks for confirmation unless
                <info>--dry-run</info>, <info>--force</info> or <info>--no-interaction</info> is given.

                  <info>%command.full_name% --dry-run --orphans</info>
                  <info>%command.full_name% --connection=0190c0ffee... --only=all --force</info>

                Exit codes: 0 done, 1 a connection failed or aborted, 2 invalid options.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $only = $input->getOption('only');
        $ids = ConnectionOption::ids($input, $this->connection);
        if (!\is_string($only) || !\array_key_exists($only, self::ONLY) || $ids === null) {
            $io->error('Use --only=webhooks|deepData|all and a valid --connection ID.');

            return self::INVALID;
        }
        $steps = self::ONLY[$only];
        $dryRun = (bool) $input->getOption('dry-run');
        if (!$dryRun && !Confirmation::confirmed($input, $io, \sprintf('Delete %s of %d connection(s) in ActiveCampaign%s?', $only, \count($ids), $input->getOption('orphans') ? ' and orphaned webhooks' : ''), (bool) $input->getOption('force'))) {
            return self::FAILURE;
        }

        $failed = false;
        $context = Context::createCLIContext();
        $existing = array_values(array_filter($this->connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `activecampaign_connection`'), 'is_string'));
        $accounts = [];
        foreach ($ids as $id) {
            $connection = $this->resolver->get($id, $context);
            if ($connection === null) {
                $io->warning(\sprintf('Connection %s does not exist.', $id));
                $failed = true;

                continue;
            }
            try {
                $client = $this->clients->forConnection($id);
                $accounts[$connection->getApiUrl()] ??= $client;
                if ($dryRun) {
                    foreach ($this->webhooksOf($client, static fn (?string $owner): bool => $owner === $id) as $webhookId => $url) {
                        $io->writeln(\sprintf('%s: would delete webhook %d (%s)', $connection->getName(), $webhookId, WebhookUrlBuilder::masked($url)));
                    }

                    continue;
                }
                foreach ($this->cleanups as $cleanup) {
                    if ($steps === null || \in_array($cleanup->name(), $steps, true)) {
                        $removed = $cleanup->cleanUp($connection, $client);
                        $io->writeln(\sprintf('%s: %s %s', $connection->getName(), $cleanup->name(), $removed ? 'removed' : 'nothing to remove'));
                    }
                }
            } catch (ActiveCampaignApiException|ConnectionUnavailableException $e) {
                $io->error(\sprintf('%s: %s', $connection->getName(), $e->getMessage()));
                $failed = true;
            }
        }

        if ($input->getOption('orphans')) {
            foreach ($accounts as $apiUrl => $client) {
                try {
                    foreach ($this->webhooksOf($client, static fn (?string $owner): bool => $owner !== null && !\in_array($owner, $existing, true)) as $webhookId => $url) {
                        if (!$dryRun) {
                            try {
                                $client->webhooks()->delete($webhookId);
                            } catch (NotFoundException) {
                                // already gone
                            }
                        }
                        $io->writeln(\sprintf('%s: %s orphaned webhook %d (%s)', $apiUrl, $dryRun ? 'would delete' : 'deleted', $webhookId, WebhookUrlBuilder::masked($url)));
                    }
                } catch (ActiveCampaignApiException $e) {
                    $io->error(\sprintf('%s: %s', $apiUrl, $e->getMessage()));
                    $failed = true;
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param \Closure(?string): bool $owner decides by the connection id in the URL
     *
     * @return array<int, string> URLs of the matching webhooks keyed by id
     */
    private function webhooksOf(ActiveCampaignClient $client, \Closure $owner): array
    {
        $matching = [];
        foreach ($client->webhooks()->all() as $webhook) {
            if ($owner(WebhookUrlBuilder::connectionIdOf($webhook->url))) {
                $matching[$webhook->id] = $webhook->url;
            }
        }

        return $matching;
    }
}
