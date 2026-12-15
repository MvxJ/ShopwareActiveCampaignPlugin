<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Webhook\Setup\WebhookRegistrar;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'mvx-active-campaign:webhooks:refresh',
    description: 'Registers, updates or removes the ActiveCampaign webhooks of the connections now',
    aliases: ['mvx-active-campaign:webhooks:register'],
)]
final class WebhookRefreshCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ConnectionResolver $resolver,
        private readonly ConnectionClientProvider $clients,
        private readonly WebhookRegistrar $registrar,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: every active connection)')
            ->setHelp(<<<'HELP'
                Registers the webhook of each connection in ActiveCampaign (or updates its events and URL);
                removes it when the webhook module of the connection is off.

                  <info>%command.full_name%</info>
                  <info>%command.full_name% --connection=0190c0ffee...</info>

                Exit codes: 0 done, 1 a connection failed or is unusable, 2 invalid options.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ids = ConnectionOption::ids($input, $this->connection);
        if ($ids === null) {
            $io->error('The --connection option must be a valid connection ID.');

            return self::INVALID;
        }

        $failed = false;
        $context = Context::createCLIContext();
        foreach ($ids as $id) {
            $connection = $this->resolver->get($id, $context);
            if ($connection === null || !ConnectionResolver::isUsable($connection)) {
                $io->warning(\sprintf('Connection %s is missing, inactive or has unusable credentials.', $id));
                $failed = true;

                continue;
            }
            try {
                $this->registrar->refresh($this->clients->forConnection($id), $connection);
            } catch (ActiveCampaignApiException|ConnectionUnavailableException $e) {
                $io->error(\sprintf('%s: %s', $connection->getName(), $e->getMessage()));
                $failed = true;

                continue;
            }
            $setup = $this->resolver->get($id, $context)?->getWebhookSetup() ?? [];
            $io->writeln(\sprintf(
                '%s (%s): %s%s',
                $connection->getName(),
                $id,
                ($setup['enabled'] ?? false) ? 'webhook ' . (\is_scalar($setup['webhookId'] ?? null) ? (string) $setup['webhookId'] : '-') : 'webhooks off, removed',
                \is_string($setup['error'] ?? null) ? ' (error: ' . $setup['error'] . ')' : '',
            ));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
