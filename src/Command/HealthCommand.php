<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Health\HealthChecker;
use Mvx\ActiveCampaign\Health\HealthLevel;
use Mvx\ActiveCampaign\Health\HealthThresholds;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Monitoring check with the exit codes of monitoring plugins (Nagios, Icinga, check_by_ssh).
 */
#[AsCommand(name: 'mvx-active-campaign:health', description: 'Checks connections, failed records and queue age (monitoring exit codes 0-3)')]
final class HealthCommand extends Command
{
    public function __construct(
        private readonly HealthChecker $checker,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('max-failed', null, InputOption::VALUE_REQUIRED, 'Retryable failed records per connection before WARNING', (string) HealthThresholds::DEFAULT_MAX_FAILED)
            ->addOption('max-age', null, InputOption::VALUE_REQUIRED, 'Minutes the oldest queued message may wait before WARNING (CRITICAL from four times that)', (string) HealthThresholds::DEFAULT_MAX_AGE_MINUTES)
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Only this connection ID (default: every active connection)');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            Checks the local state (no ActiveCampaign call) and prints one summary line first:

              ACTIVECAMPAIGN WARNING - Shop DE: 140 failed records retrying (max 100)

            CRITICAL: invalid or unreadable credentials, an account unreachable for longer than the
            configured alert time (healthAlertMinutes), the oldest queued message waiting more than four
            times --max-age. WARNING: an unreachable account, more than --max-failed retryable failed
            records, given-up records, the oldest queued message waiting more than --max-age minutes.
            The message age is only known for doctrine transports (the default).

              <info>%command.full_name%</info>
              <info>%command.full_name% --max-failed=500 --max-age=30</info>
              <info>%command.full_name% --format=json</info>

            Exit codes: 0 OK, 1 WARNING, 2 CRITICAL, 3 UNKNOWN (also for invalid options).
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = OutputFormat::isJson($input);
        $maxFailed = self::number($input->getOption('max-failed'));
        $maxAge = self::number($input->getOption('max-age'));
        $connectionId = $input->getOption('connection');
        if ($json === null || $maxFailed === null || $maxAge === null || ($connectionId !== null && (!\is_string($connectionId) || !Uuid::isValid($connectionId)))) {
            $output->writeln('ACTIVECAMPAIGN UNKNOWN - invalid options: use --max-failed and --max-age with non-negative integers, a valid --connection ID and --format=table|json');

            return HealthLevel::Unknown->exitCode();
        }

        $report = $this->checker->check($maxFailed, $maxAge, \is_string($connectionId) ? $connectionId : null, $this->clock->now());
        if ($json) {
            OutputFormat::writeJson($output, $report->toArray());

            return $report->level->exitCode();
        }

        $output->writeln($report->summary());
        if ($output->isVerbose() || $report->level !== HealthLevel::Ok) {
            foreach ($report->checks as $check) {
                if ($check->level !== HealthLevel::Ok || $output->isVerbose()) {
                    $output->writeln(\sprintf('[%s] %s', $check->level->label(), $check->message));
                }
            }
        }

        return $report->level->exitCode();
    }

    private static function number(mixed $value): ?int
    {
        return \is_string($value) && ctype_digit($value) ? (int) $value : null;
    }
}
