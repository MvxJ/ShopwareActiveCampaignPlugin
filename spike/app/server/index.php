<?php

declare(strict_types=1);

/*
 * Throwaway app server for the App variant spike (docs/developer/app-variant-spike.md).
 * Run with: APP_SECRET=spike-app-secret-change-me php -S 0.0.0.0:8080 spike/app/server/index.php
 * It implements the registration handshake, verifies signed webhooks, action buttons and the
 * admin module iframe request, and logs them. It never calls ActiveCampaign.
 */

const APP_NAME = 'MvxActiveCampaignApp';

$appSecret = getenv('APP_SECRET') ?: 'spike-app-secret-change-me';
$appUrl = rtrim(getenv('APP_URL') ?: 'http://host.docker.internal:8080', '/');
$dataDir = getenv('APP_DATA_DIR') ?: sys_get_temp_dir() . '/mvx-ac-app-spike';
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0700, true);
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$query = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY);
$body = (string) file_get_contents('php://input');

function respond(int $status, array $payload, ?string $signWith = null): never
{
    $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    http_response_code($status);
    header('Content-Type: application/json');
    if ($signWith !== null) {
        header('shopware-app-signature: ' . hash_hmac('sha256', $json, $signWith));
    }
    echo $json;
    exit;
}

function logLine(string $dataDir, string $message): void
{
    file_put_contents($dataDir . '/events.log', date('c') . ' ' . $message . "\n", FILE_APPEND);
    error_log($message);
}

/** @return array{shopId: string, shopUrl: string, shopSecret: string, apiKey?: string, secretKey?: string}|null */
function loadShop(string $dataDir, string $shopId): ?array
{
    $file = $dataDir . '/shop-' . hash('sha256', $shopId) . '.json';

    return is_file($file) ? json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : null;
}

function saveShop(string $dataDir, array $shop): void
{
    $file = $dataDir . '/shop-' . hash('sha256', $shop['shopId']) . '.json';
    file_put_contents($file, json_encode($shop, JSON_THROW_ON_ERROR));
    chmod($file, 0600);
}

function signatureMatches(string $secret, string $signed, ?string $signature): bool
{
    return $signature !== null && hash_equals(hash_hmac('sha256', $signed, $secret), $signature);
}

/** Shop from a signed JSON body (confirmation, webhook, action button). */
function shopFromBody(string $dataDir, string $body): array
{
    $data = json_decode($body, true) ?: [];
    $shopId = $data['shopId'] ?? $data['source']['shopId'] ?? null;
    $shop = is_string($shopId) ? loadShop($dataDir, $shopId) : null;
    if ($shop === null || !signatureMatches($shop['shopSecret'], $body, $_SERVER['HTTP_SHOPWARE_SHOP_SIGNATURE'] ?? null)) {
        respond(401, ['error' => 'invalid shop signature']);
    }

    return [$shop, $data];
}

switch ($path) {
    // 1. Registration: the shop signs the query string with the app secret.
    case '/app/register':
        if (!signatureMatches($appSecret, $query, $_SERVER['HTTP_SHOPWARE_APP_SIGNATURE'] ?? null)) {
            respond(401, ['error' => 'invalid app signature']);
        }
        parse_str($query, $params);
        $shop = [
            'shopId' => (string) $params['shop-id'],
            'shopUrl' => (string) $params['shop-url'],
            'shopSecret' => bin2hex(random_bytes(32)),
        ];
        saveShop($dataDir, $shop);
        logLine($dataDir, sprintf('registered shop %s (%s)', $shop['shopId'], $shop['shopUrl']));
        respond(200, [
            'proof' => hash_hmac('sha256', $shop['shopId'] . $shop['shopUrl'] . APP_NAME, $appSecret),
            'secret' => $shop['shopSecret'],
            'confirmation_url' => $appUrl . '/app/confirm',
        ]);

        // no break: respond() exits
    // 2. Confirmation: the shop sends its Admin API credentials, signed with the shop secret.
    case '/app/confirm':
        [$shop, $data] = shopFromBody($dataDir, $body);
        $shop['apiKey'] = (string) $data['apiKey'];
        $shop['secretKey'] = (string) $data['secretKey'];
        saveShop($dataDir, $shop);
        logLine($dataDir, sprintf('confirmed shop %s, Admin API client %s', $shop['shopId'], $shop['apiKey']));
        respond(204, []);

        // no break
    // 3. Webhooks: verified, then logged (event name and the IDs only; no personal data).
    case '/app/webhook':
        [$shop, $data] = shopFromBody($dataDir, $body);
        $event = $data['data']['event'] ?? '?';
        $ids = array_map(static fn (array $row): string => (string) ($row['primaryKey'] ?? '?'), $data['data']['payload'] ?? []);
        logLine($dataDir, sprintf('webhook %s from shop %s: %s', $event, $shop['shopId'], implode(',', $ids)));
        respond(200, []);

        // no break
    // 4. Action button: the response must be signed with the shop secret.
    case '/app/action/sync-customer':
        [$shop, $data] = shopFromBody($dataDir, $body);
        $ids = $data['data']['ids'] ?? [];
        logLine($dataDir, sprintf('action button for %d customer(s) from shop %s', count($ids), $shop['shopId']));
        respond(200, [
            'actionType' => 'notification',
            'payload' => ['status' => 'success', 'message' => 'Queued (spike: nothing is sent).'],
        ], $shop['shopSecret']);

        // no break
    // 5. Admin module iframe: the query string is signed with the shop secret.
    case '/app/admin':
        parse_str($query, $params);
        $signature = $params['shopware-shop-signature'] ?? null;
        $signed = preg_replace('/&?shopware-shop-signature=[^&]*/', '', $query);
        $shop = isset($params['shop-id']) ? loadShop($dataDir, (string) $params['shop-id']) : null;
        if ($shop === null || !signatureMatches($shop['shopSecret'], (string) $signed, $signature)) {
            http_response_code(401);
            echo 'invalid shop signature';
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><body><h1>ActiveCampaign (spike)</h1><p>Signed iframe request from '
            . htmlspecialchars($shop['shopUrl']) . '.</p>'
            // The administration waits up to 5 s for this message before it shows a timeout.
            . '<script>window.parent.postMessage("sw-app-loaded", "*");</script>'
            . '</body></html>';
        exit;

    default:
        respond(404, ['error' => 'not found']);
}
