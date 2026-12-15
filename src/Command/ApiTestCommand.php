<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\BaseUrl;
use Mvx\ActiveCampaign\Api\ConnectionCredentials;
use Mvx\ActiveCampaign\Api\ConnectionTest\ConnectionTester;
use Mvx\ActiveCampaign\Api\Exception\InvalidCredentialsConfigurationException;
use Mvx\ActiveCampaign\Connection\Exception\ConnectionException;
use Mvx\ActiveCampaign\Connection\Write\ConnectionTestRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tests entered credentials (--url) or the stored credentials of connections (--connection, --all);
 * the latter records the result on the connection like the test button of the administration.
 */
#[AsCommand(
    name: 'mvx-active-campaign:api:test',
    description: 'Tests the connection to an ActiveCampaign account',
    aliases: ['mvx-active-campaign:connection:test'],
)]
final class ApiTestCommand extends Command
{
    public function __construct(
        private readonly ConnectionTester $connectionTester,
        private readonly ConnectionTestRunner $testRunner,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'API URL of an account to test with a token, e.g. https://<account>.api-us1.com')
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Test the stored credentials of this connection ID')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Test the stored credentials of every active connection');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            With <info>--url</info> the API token is read from the environment variable AC_API_TOKEN or asked
            for (hidden input); nothing is stored. With <info>--connection</info> or <info>--all</info> the stored
            credentials are tested and the result is recorded on the connection (status, last test).

              <info>AC_API_TOKEN=... %command.full_name% --url=https://acme.api-us1.com</info>
              <info>%command.full_name% --connection=0190c0ffee...</info>
              <info>%command.full_name% --all --format=json</info>

            Exit codes: 0 every tested connection works, 1 a test failed, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $url = $input->getOption('url');
        $stored = $input->getOption('connection') !== null || $input->getOption('all');
        if ($json === null || ($stored && $url !== null)) {
            $io->getErrorStyle()->error('Use either --url or --connection/--all, and --format=table|json.');

            return self::INVALID;
        }
        if ($stored) {
            return $this->testStored($input, $output, $io, $json);
        }

        if (!\is_string($url) || $url === '') {
            $io->getErrorStyle()->error('The --url option is required (or test stored credentials with --connection=<id> or --all).');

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
            $io->getErrorStyle()->error($e->getMessage());

            return self::INVALID;
        }

        $result = $this->connectionTester->test($credentials);
        if ($json) {
            OutputFormat::writeJson($output, [
                'successful' => $result->successful,
                'errorCode' => $result->errorCode,
                'error' => $result->errorMessage,
                'account' => $result->accountName,
                'accountUrl' => $result->accountUrl,
                'user' => $result->userEmail,
                'features' => ConnectionTestRunner::features($result),
            ]);

            return $result->successful ? self::SUCCESS : self::FAILURE;
        }
        if (!$result->successful) {
            $io->error(\sprintf('[%s] %s', $result->errorCode, $result->errorMessage));

            return self::FAILURE;
        }

        $io->definitionList(
            ['Account' => (string) $result->accountName],
            ['Account URL' => (string) $result->accountUrl],
            ['User' => (string) $result->userEmail],
            ...array_map(
                static fn (string $feature, string $availability): array => [$feature => $availability],
                array_keys(ConnectionTestRunner::features($result)),
                array_values(ConnectionTestRunner::features($result)),
            ),
        );
        $io->success('Connection works.');

        return self::SUCCESS;
    }

    private function testStored(InputInterface $input, OutputInterface $output, SymfonyStyle $io, bool $json): int
    {
        $ids = ConnectionOption::ids($input, $this->connection);
        if ($ids === null) {
            $io->getErrorStyle()->error('The --connection option must be a valid connection ID.');

            return self::INVALID;
        }

        $rows = [];
        $failed = false;
        foreach ($ids as $id) {
            $name = $this->connection->fetchOne('SELECT `name` FROM `activecampaign_connection` WHERE `id` = UNHEX(:id)', ['id' => $id]);
            try {
                $result = $this->testRunner->test($id, null, null);
                $row = [
                    'id' => $id,
                    'name' => \is_string($name) ? $name : null,
                    'status' => ConnectionTestRunner::status($result)->value,
                    'account' => $result->accountName,
                    'error' => $result->successful ? null : \sprintf('[%s] %s', $result->errorCode, $result->errorMessage),
                ];
                $failed = $failed || !$result->successful;
            } catch (ConnectionException $e) {
                $row = ['id' => $id, 'name' => \is_string($name) ? $name : null, 'status' => 'error', 'account' => null, 'error' => $e->getMessage()];
                $failed = true;
            }
            $rows[] = $row;
        }

        if ($json) {
            OutputFormat::writeJson($output, ['connections' => $rows]);
        } elseif ($rows === []) {
            $io->note('No active connection.');
        } else {
            $io->table(['Connection', 'ID', 'Status', 'Account', 'Error'], array_map(
                static fn (array $row): array => [$row['name'] ?? '-', $row['id'], $row['status'], $row['account'] ?? '-', $row['error'] ?? '-'],
                $rows,
            ));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
