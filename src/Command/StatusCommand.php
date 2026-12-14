<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'mvx-active-campaign:status', description: 'Shows which ActiveCampaign modules are enabled')]
final class StatusCommand extends Command
{
    public function __construct(
        private readonly ModuleConfig $moduleConfig,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'sales-channel',
            's',
            InputOption::VALUE_REQUIRED,
            'Sales channel ID; values set for this channel override the global configuration',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $salesChannelId = $input->getOption('sales-channel');
        if ($salesChannelId !== null && (!\is_string($salesChannelId) || !Uuid::isValid($salesChannelId))) {
            $io->error('The --sales-channel option must be a valid sales channel ID.');

            return self::INVALID;
        }

        $rows = array_map(
            fn (Module $module): array => [
                $module->value,
                $this->moduleConfig->isEnabled($module, $salesChannelId) ? 'enabled' : 'disabled',
            ],
            Module::cases(),
        );

        $io->table(['Module', 'Status'], $rows);
        $io->definitionList(
            ['Debug logging' => $this->moduleConfig->isDebugLogging() ? 'on' : 'off'],
            ['Payload logging' => $this->moduleConfig->isPayloadLogging() ? 'on' : 'off'],
        );

        return self::SUCCESS;
    }
}
