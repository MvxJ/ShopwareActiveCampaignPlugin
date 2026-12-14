<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Shopware\Core\Framework\Context;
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
        private readonly ConnectionResolver $connectionResolver,
        private readonly ConnectionModuleGate $moduleGate,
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

        $context = Context::createDefaultContext();
        $connection = $salesChannelId !== null ? $this->connectionResolver->forSalesChannel($salesChannelId, $context) : null;

        $rows = array_map(
            fn (Module $module): array => array_merge(
                [$module->value, $this->moduleConfig->isEnabled($module, $salesChannelId) ? 'enabled' : 'disabled'],
                $salesChannelId !== null ? [$this->moduleGate->isEnabled($module, $salesChannelId, $context) ? 'enabled' : 'disabled'] : [],
            ),
            Module::cases(),
        );

        if ($salesChannelId !== null) {
            $io->text($connection === null
                ? 'No usable ActiveCampaign connection is assigned to this sales channel.'
                : \sprintf('Connection: %s (%s, status %s)', $connection->getName(), $connection->getApiUrl(), $connection->getStatus()->value));
        }

        $io->table($salesChannelId !== null ? ['Module', 'Configuration', 'Effective'] : ['Module', 'Status'], $rows);
        $io->definitionList(
            ['Debug logging' => $this->moduleConfig->isDebugLogging() ? 'on' : 'off'],
            ['Payload logging' => $this->moduleConfig->isPayloadLogging() ? 'on' : 'off'],
        );

        return self::SUCCESS;
    }
}
