<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

use Yvsou\PluginSdk\PluginApiKernel;
use Yvsou\PluginSdk\RegistrationClient;

require_once dirname(__DIR__) . '/vendor/autoload.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

function database(): PDO
{
    foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $key) {
        if (getenv($key) === false || getenv($key) === '') {
            respond(503, ['success' => false, 'error' => 'database_not_configured']);
        }
    }

    try {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            getenv('DB_HOST'),
            getenv('DB_PORT'),
            getenv('DB_DATABASE')
        );
        return new PDO($dsn, (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 3,
        ]);
    } catch (Throwable) {
        respond(503, ['success' => false, 'error' => 'database_unavailable']);
    }
}

function ensureFinancialTables(PDO $db): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS moneyplugin_accounts (
            id BIGSERIAL PRIMARY KEY,
            core_user_id VARCHAR(191) NOT NULL,
            account_code VARCHAR(64) NOT NULL,
            currency CHAR(3) NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL,
            CONSTRAINT mp_accounts_owner_code_currency_uq UNIQUE (core_user_id, account_code, currency)
        )"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS moneyplugin_ledger_transactions (
            id BIGSERIAL PRIMARY KEY,
            transaction_uuid UUID NOT NULL UNIQUE,
            core_user_id VARCHAR(191) NOT NULL,
            idempotency_key VARCHAR(191) NOT NULL,
            transaction_type VARCHAR(48) NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'pending',
            source_type VARCHAR(48) NULL,
            source_reference VARCHAR(191) NULL,
            description VARCHAR(500) NULL,
            posted_at TIMESTAMP NULL,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL,
            CONSTRAINT mp_ledger_owner_idempotency_uq UNIQUE (core_user_id, idempotency_key)
        )"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS moneyplugin_ledger_entries (
            id BIGSERIAL PRIMARY KEY,
            ledger_transaction_id BIGINT NOT NULL REFERENCES moneyplugin_ledger_transactions(id) ON DELETE RESTRICT,
            account_id BIGINT NOT NULL REFERENCES moneyplugin_accounts(id) ON DELETE RESTRICT,
            currency CHAR(3) NOT NULL,
            amount_minor BIGINT NOT NULL CHECK (amount_minor > 0),
            entry_side VARCHAR(6) NOT NULL CHECK (entry_side IN ('debit', 'credit')),
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL
        )"
    );
    $db->exec('CREATE INDEX IF NOT EXISTS mp_accounts_owner_status_idx ON moneyplugin_accounts (core_user_id, status)');
    $db->exec('CREATE INDEX IF NOT EXISTS mp_entries_account_currency_idx ON moneyplugin_ledger_entries (account_id, currency, id)');
}

function renderAccountSummary(PDO $db, int $subjectId): string
{
    $statement = $db->prepare(
        "SELECT account_code, currency, status
         FROM moneyplugin_accounts
         WHERE core_user_id = :owner
         ORDER BY account_code, currency
         LIMIT 100"
    );
    $statement->execute(['owner' => (string) $subjectId]);
    $accounts = $statement->fetchAll();

    if ($accounts === []) {
        return '<div class="money-account-summary"><p>No accounts available.</p></div>';
    }

    $html = '<ul class="money-account-summary">';
    foreach ($accounts as $account) {
        $code = htmlspecialchars((string) $account['account_code'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $currency = htmlspecialchars((string) $account['currency'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $status = htmlspecialchars((string) $account['status'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html .= '<li><span class="account-code">' . $code . '</span> ';
        $html .= '<span class="account-currency">' . $currency . '</span> ';
        $html .= '<span class="account-status">' . $status . '</span></li>';
    }
    return $html . '</ul>';
}


$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$plugin = 'moneyplugin';

try {
    $client = new RegistrationClient();
    $kernel = new PluginApiKernel(
        $plugin,
        static function (string $token, string $operation) use ($client, $plugin): array {
            $response = $client->introspectDelegation($plugin, $token);
            if (($response['success'] ?? false) !== true
                || ($response['plugin'] ?? null) !== $plugin
                || !is_int($response['subject_id'] ?? null)
                || !is_array($response['scopes'] ?? null)
                || !in_array($operation, $response['scopes'], true)) {
                throw new RuntimeException('Core delegation was rejected.');
            }
            return [
                'plugin' => $response['plugin'],
                'subject_id' => $response['subject_id'],
                'scopes' => $response['scopes'],
                'expires_at' => $response['expires_at'] ?? null,
            ];
        },
        [
            'account-summary' => static function (array $attributes, string $content, array $claims): string {
                $db = database();
                ensureFinancialTables($db);
                return renderAccountSummary($db, (int) $claims['subject_id']);
            },
        ],
        [
            'account-count' => static function (mixed $value, array $arguments, array $claims): mixed {
                $db = database();
                ensureFinancialTables($db);
                $statement = $db->prepare('SELECT COUNT(*) FROM moneyplugin_accounts WHERE core_user_id = :owner');
                $statement->execute(['owner' => (string) $claims['subject_id']]);
                return (int) $statement->fetchColumn();
            },
        ],
    );

    $headers = function_exists('getallheaders') ? getallheaders() : [];
    if (!is_array($headers)) $headers = [];
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) $headers['Authorization'] = $_SERVER['HTTP_AUTHORIZATION'];
    $raw = file_get_contents('php://input');
    $result = $kernel->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        is_string($path) ? $path : '/',
        $headers,
        is_string($raw) ? $raw : '',
    );
    http_response_code($result['status']);
    echo json_encode($result['body'], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Plugin API request failed: ' . $error->getMessage());
    respond(503, ['error' => 'plugin_runtime_unavailable']);
}
