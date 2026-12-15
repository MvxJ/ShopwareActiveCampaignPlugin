<?php

declare(strict_types=1);

/*
 * Fake ActiveCampaign as an HTTP server for the E2E tests (php -S 0.0.0.0:8080 router.php). It runs
 * the same FakeActiveCampaign as the integration tests; its state lives in a file between requests.
 * The support plugin MvxActiveCampaignE2e sends every ActiveCampaign request here and puts the
 * original host into the X-Fake-Host header.
 *
 * Control endpoints for the tests:
 *   POST /__fake/reset     {"accounts": {"host": "token"}}   forget everything, register accounts
 *   GET  /__fake/state                                         requests, contacts, tags, events, ...
 *   POST /__fake/seed-other-integration {"orders": {"10001": "a@example.com"}, "contacts": [...], "unsubscribed": "...", "listId": 1}
 *                                                              data of another integration (Mothership)
 *
 * Environment: MVX_FAKE_AC_STATE (state file), MVX_FAKE_AC_AUTOLOAD (vendor/autoload.php that has
 * symfony/http-client, e.g. the shop's).
 */

use Mvx\ActiveCampaign\Tests\Integration\Connection\FakeActiveCampaign;
use Symfony\Component\HttpClient\MockHttpClient;

$string = static fn (mixed $value, string $default = ''): string => \is_scalar($value) ? (string) $value : $default;

require $string(getenv('MVX_FAKE_AC_AUTOLOAD'), '') ?: '/var/www/html/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/Integration/Connection/FakeActiveCampaign.php';

$stateFile = $string(getenv('MVX_FAKE_AC_STATE')) ?: sys_get_temp_dir() . '/mvx-fake-ac.state';
$method = $string($_SERVER['REQUEST_METHOD'] ?? null, 'GET');
$uri = $string($_SERVER['REQUEST_URI'] ?? null, '/');
$path = (string) parse_url($uri, \PHP_URL_PATH);
$input = (string) file_get_contents('php://input');
$token = $string($_SERVER['HTTP_API_TOKEN'] ?? null);

$handle = fopen($stateFile, 'c+');
if ($handle === false || !flock($handle, \LOCK_EX)) {
    http_response_code(500);
    exit;
}

$serialized = stream_get_contents($handle);
$fake = $serialized === '' || $serialized === false ? null : unserialize($serialized, ['allowed_classes' => [FakeActiveCampaign::class]]);
$fake = $fake instanceof FakeActiveCampaign ? $fake : new FakeActiveCampaign();

if (str_starts_with($path, '/__fake/')) {
    if ($path === '/__fake/reset') {
        $data = json_decode($input, true);
        $accounts = \is_array($data) && \is_array($data['accounts'] ?? null) ? $data['accounts'] : [];
        $fake = new FakeActiveCampaign();
        foreach ($accounts as $host => $accountToken) {
            $fake->account((string) $host, $string($accountToken));
        }
    }
    if ($path === '/__fake/seed-other-integration') {
        $data = json_decode($input, true);
        $data = \is_array($data) ? $data : [];
        $orders = [];
        foreach (\is_array($data['orders'] ?? null) ? $data['orders'] : [] as $number => $email) {
            $orders[(string) $number] = $string($email);
        }
        $contacts = array_values(array_map(static fn (mixed $email): string => $string($email), \is_array($data['contacts'] ?? null) ? $data['contacts'] : []));
        $fake->seedOtherIntegration($orders, $contacts, \is_string($data['unsubscribed'] ?? null) ? $data['unsubscribed'] : null, is_numeric($data['listId'] ?? null) ? (int) $data['listId'] : 1);
    }
    $status = 200;
    $contentType = 'application/json';
    $body = (string) json_encode(get_object_vars($fake), \JSON_PRETTY_PRINT);
} else {
    $client = new MockHttpClient($fake->respond(...));
    $response = $client->request($method, 'https://' . $string($_SERVER['HTTP_X_FAKE_HOST'] ?? null, 'unknown') . $uri, [
        'body' => $input,
        'headers' => $token !== '' ? ['Api-Token' => $token] : [],
    ]);
    $status = $response->getStatusCode();
    $contentType = $response->getHeaders(false)['content-type'][0] ?? 'application/json';
    $body = $response->getContent(false);
}

ftruncate($handle, 0);
rewind($handle);
fwrite($handle, serialize($fake));
flock($handle, \LOCK_UN);
fclose($handle);

http_response_code($status);
header('Content-Type: ' . $contentType);
echo $body;
