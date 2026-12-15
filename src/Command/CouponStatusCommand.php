<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'mvx-active-campaign:coupons:status',
    description: 'Shows the coupon campaigns with their pools and the codes given out',
)]
final class CouponStatusCommand extends Command
{
    public function __construct(
        private readonly CouponCampaignStore $campaigns,
        private readonly AssignmentStore $assignments,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: every connection)')
            ->setHelp(<<<'HELP'
                  <info>%command.full_name%</info>
                  <info>%command.full_name% --format=json</info>

                Exit codes: 0 every active campaign is ok or low, 1 a campaign is exhausted or broken, 2 invalid options.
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

        $rows = [];
        $failed = false;
        foreach ($this->campaigns->list(\is_string($connectionId) ? strtolower($connectionId) : null) as $campaign) {
            $failed = $failed || ($campaign->active && $campaign->status->needsAttention());
            $counts = $this->assignments->countByStatus($campaign->id);
            $rows[] = [
                'connectionId' => $campaign->connectionId,
                'campaign' => $campaign->key,
                'active' => $campaign->active,
                'status' => $campaign->status->value,
                'reason' => $campaign->statusReason,
                'free' => $campaign->promotionId === null ? 0 : $this->assignments->freeCodes($campaign->promotionId),
                'total' => $campaign->promotionId === null ? 0 : $this->assignments->totalCodes($campaign->promotionId),
                'sent' => $counts['sent'],
                'reserved' => $counts['reserved'],
                'redeemed' => $counts['redeemed'],
            ];
        }

        if ($json) {
            OutputFormat::writeJson($output, $rows);
        } elseif ($rows === []) {
            $io->writeln('No coupon campaigns.');
        } else {
            $io->table(['Campaign', 'Active', 'Status', 'Free', 'Total', 'Sent', 'Reserved', 'Redeemed'], array_map(
                static fn (array $row): array => [$row['campaign'], $row['active'] ? 'yes' : 'no', $row['status'] . ($row['reason'] === null ? '' : ' (' . $row['reason'] . ')'), $row['free'], $row['total'], $row['sent'], $row['reserved'], $row['redeemed']],
                $rows,
            ));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
