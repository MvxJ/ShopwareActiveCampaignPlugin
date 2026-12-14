<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\Exception\InvalidCredentialsConfigurationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'mvx-active-campaign:api:test', description: 'Tests the connection to an ActiveCampaign account')]
final class ApiTestCommand extends Command
{
    public function __construct(
        private readonly ConnectionTester $connectionTester,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'API URL of the account, e.g. https://<account>.api-us1.com')
            ->setHelp('The API token is read from the environment variable AC_API_TOKEN or asked for (hidden input).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $url = $input->getOption('url');
        if (!\is_string($url) || $url === '') {
            $io->error('The --url option is required.');

            return self::INVALID;
        }

        try {
            BaseUrl::fromString($url);

            $token = getenv('AC_API_TOKEN');
            if (!\is_string($token) || $token === '') {
                $token = $io->askHidden('API token');
            }

            $credentials = ConnectionCredentials::fromStrings($url, \is_string($token) ? $token : '');
        } catch (InvalidCredentialsConfigurationException $e) {
            $io->error($e->getMessage());

            return self::INVALID;
        }

        $result = $this->connectionTester->test($credentials);
        if (!$result->successful) {
            $io->error(\sprintf('[%s] %s', $result->errorCode, $result->errorMessage));

            return self::FAILURE;
        }

        $io->definitionList(
            ['Account' => (string) $result->accountName],
            ['Account URL' => (string) $result->accountUrl],
            ['User' => (string) $result->userEmail],
            ...array_map(
                static fn (string $feature, $availability): array => [$feature => $availability->value],
                array_keys($result->features),
                array_values($result->features),
            ),
        );
        $io->success('Connection works.');

        return self::SUCCESS;
    }
}
