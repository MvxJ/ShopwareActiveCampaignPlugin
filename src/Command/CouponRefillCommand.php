<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\Pool\PoolRefiller;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'mvx-active-campaign:coupons:refill',
    description: 'Tops up the code pools of the coupon campaigns now',
)]
final class CouponRefillCommand extends Command
{
    public function __construct(
        private readonly CouponCampaignStore $campaigns,
        private readonly PoolRefiller $refiller,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('campaign', InputArgument::OPTIONAL, 'Campaign id or key (default: every active campaign)')
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Add one batch even above the low watermark')
            ->setHelp(<<<'HELP'
                Generates codes for campaigns with fewer free codes than their low watermark (with --force: one batch
                in any case; max_codes is respected) and updates their status.

                  <info>%command.full_name%</info>
                  <info>%command.full_name% welcome --force</info>

                Exit codes: 0 done, 1 a campaign is exhausted or broken, 2 invalid arguments.
                HELP);
        OutputFormat::configure($this);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $connectionId = $input->getOption('connection');
        if ($json === null || ($connectionId !== null && (!\is_string($connectionId) || !Uuid::isValid($connectionId)))) {
            $io->error('Check --connection and --format (table or json).');

            return self::INVALID;
        }
        $connectionId = \is_string($connectionId) ? strtolower($connectionId) : null;
        $argument = $input->getArgument('campaign');
        if (\is_string($argument)) {
            $campaign = CouponCampaignArgument::resolve($this->campaigns, $argument, $connectionId);
            if (\is_string($campaign)) {
                $io->error($campaign);

                return self::INVALID;
            }
            $list = [$campaign];
        } else {
            $list = $this->campaigns->list($connectionId, true);
        }

        $rows = [];
        $failed = false;
        foreach ($list as $campaign) {
            $result = $this->refiller->refill($campaign, $this->clock->now(), $input->getOption('force') ? $campaign->refillBatch : null);
            $failed = $failed || $result->status->needsAttention();
            $rows[] = ['campaign' => $campaign->key, 'connectionId' => $campaign->connectionId] + $result->toArray();
        }

        if ($json) {
            OutputFormat::writeJson($output, $rows);
        } else {
            $io->table(['Campaign', 'Status', 'Reason', 'Added', 'Free', 'Total'], array_map(
                static fn (array $row): array => [$row['campaign'], $row['status'], $row['reason'] ?? '', $row['added'], $row['free'], $row['total']],
                $rows,
            ));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
