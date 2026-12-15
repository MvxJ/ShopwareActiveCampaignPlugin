<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponSource;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\CouponModule;
use Mvx\ActiveCampaign\Coupon\Issue\CouponIssuer;
use Mvx\ActiveCampaign\Coupon\Issue\CouponSubject;
use Mvx\ActiveCampaign\Coupon\Issue\PoolExhaustedException;
use Mvx\ActiveCampaign\Sync\Engine\PermanentSyncException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'mvx-active-campaign:coupons:issue',
    description: 'Gives a contact a code of a coupon campaign and writes it into the ActiveCampaign field',
)]
final class CouponIssueCommand extends Command
{
    public function __construct(
        private readonly CouponCampaignStore $campaigns,
        private readonly CouponIssuer $issuer,
        private readonly CouponModule $module,
        private readonly ConnectionResolver $resolver,
        private readonly ConnectionClientProvider $clients,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('campaign', InputArgument::REQUIRED, 'Campaign id or key')
            ->addArgument('email', InputArgument::REQUIRED, 'E-mail address of the contact')
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (when the key is used by several connections)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show whether the contact has a code; reserve and send nothing')
            ->setHelp(<<<'HELP'
                Gives the contact a code of the campaign (the same code when the contact already has a usable one)
                and writes it into the campaign's ActiveCampaign field. The contact is created when it does not exist.

                  <info>%command.full_name% welcome anna@example.com</info>
                  <info>%command.full_name% welcome anna@example.com --dry-run</info>

                Exit codes: 0 done, 1 failed (pool exhausted, campaign or module off, ActiveCampaign error), 2 invalid arguments.
                HELP);
        OutputFormat::configure($this);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $connectionId = $input->getOption('connection');
        $email = $input->getArgument('email');
        $email = \is_string($email) ? mb_strtolower(trim($email)) : '';
        $campaignArgument = $input->getArgument('campaign');
        if ($json === null || ($connectionId !== null && (!\is_string($connectionId) || !Uuid::isValid($connectionId))) || filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            $io->error('Check the e-mail address, --connection and --format (table or json).');

            return self::INVALID;
        }
        $campaign = CouponCampaignArgument::resolve($this->campaigns, \is_string($campaignArgument) ? $campaignArgument : '', \is_string($connectionId) ? strtolower($connectionId) : null);
        if (\is_string($campaign)) {
            $io->error($campaign);

            return self::INVALID;
        }
        if (!$this->module->isOn($this->resolver->get($campaign->connectionId, Context::createCLIContext()))) {
            $io->error('The coupons module is off for the campaign\'s connection (plugin configuration or connection switch).');

            return self::FAILURE;
        }

        try {
            $result = $this->issuer->issue($this->clients->forConnection($campaign->connectionId), $campaign, new CouponSubject($email), CouponSource::Cli, dryRun: (bool) $input->getOption('dry-run'));
        } catch (PoolExhaustedException|PermanentSyncException|ActiveCampaignApiException|ConnectionUnavailableException $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }

        if ($json) {
            OutputFormat::writeJson($output, ['campaign' => $campaign->key] + $result->toArray());

            return self::SUCCESS;
        }
        $io->writeln(match (true) {
            $result->dryRun && $result->code === '' => \sprintf('Dry run: %s would get a new code of "%s".', $email, $campaign->key),
            $result->dryRun => \sprintf('Dry run: %s keeps the code %s.', $email, $result->code),
            default => \sprintf('%s: %s (%s), written to contact %d.', $campaign->key, $result->code, $result->reused ? 'existing code' : 'new code', (int) $result->contactId),
        });

        return self::SUCCESS;
    }
}
