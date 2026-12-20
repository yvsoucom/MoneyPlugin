<?php
/**
 * MoneyPlugin-owned double-entry ledger posting service.
 *
 * This service never connects to Core tables. It requires an explicitly named,
 * non-default Laravel database connection dedicated to MoneyPlugin.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\MoneyPlugin\src\Services\Accounting;

use Plugins\MoneyPlugin\src\Services\CoreUserContext;
use Plugins\MoneyPlugin\src\Services\MoneyPluginDatabase;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

final class LedgerPostingService
{
    /**
     * @param array<int, array{account_id:int, currency:string, amount_minor:int, side:string}> $entries
     * @return array{id:int, transaction_uuid:string, status:string, reused:bool}
     */
    public function post(
        CoreUserContext $actor,
        string $idempotencyKey,
        string $transactionType,
        array $entries,
        ?string $sourceType = null,
        ?string $sourceReference = null,
        ?string $description = null
    ): array {
        $this->validateInput($idempotencyKey, $transactionType, $entries);
        $connection = $this->connection();

        $normalized = array_map(static fn (array $entry): array => [
            'account_id' => (int) $entry['account_id'],
            'currency' => strtoupper($entry['currency']),
            'amount_minor' => (int) $entry['amount_minor'],
            'side' => strtolower($entry['side']),
        ], $entries);
        usort($normalized, static fn (array $a, array $b): int =>
            [$a['account_id'], $a['currency'], $a['side'], $a['amount_minor']]
            <=> [$b['account_id'], $b['currency'], $b['side'], $b['amount_minor']]
        );

        return $connection->transaction(function () use (
            $connection, $actor, $idempotencyKey, $transactionType, $normalized,
            $sourceType, $sourceReference, $description
        ): array {
            $existing = $connection->table('moneyplugin_ledger_transactions')
                ->where('core_user_id', $actor->coreUserId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existingEntries = $connection->table('moneyplugin_ledger_entries')
                    ->where('ledger_transaction_id', $existing->id)
                    ->get(['account_id', 'currency', 'amount_minor', 'entry_side'])
                    ->map(static fn ($row): array => [
                        'account_id' => (int) $row->account_id,
                        'currency' => strtoupper($row->currency),
                        'amount_minor' => (int) $row->amount_minor,
                        'side' => strtolower($row->entry_side),
                    ])->all();
                usort($existingEntries, static fn (array $a, array $b): int =>
                    [$a['account_id'], $a['currency'], $a['side'], $a['amount_minor']]
                    <=> [$b['account_id'], $b['currency'], $b['side'], $b['amount_minor']]
                );

                if ($existing->transaction_type !== $transactionType
                    || $existing->source_type !== $sourceType
                    || $existing->source_reference !== $sourceReference
                    || $existing->description !== $description
                    || $existingEntries !== $normalized) {
                    throw new LogicException('Idempotency key was already used for a different ledger posting.');
                }

                return [
                    'id' => (int) $existing->id,
                    'transaction_uuid' => $existing->transaction_uuid,
                    'status' => $existing->status,
                    'reused' => true,
                ];
            }

            $accountIds = array_values(array_unique(array_column($normalized, 'account_id')));
            $accounts = $connection->table('moneyplugin_accounts')
                ->whereIn('id', $accountIds)
                ->where('core_user_id', $actor->coreUserId)
                ->lockForUpdate()
                ->get(['id', 'currency', 'status'])
                ->keyBy('id');

            if ($accounts->count() !== count($accountIds)) {
                throw new InvalidArgumentException('One or more ledger accounts do not exist.');
            }

            foreach ($normalized as $entry) {
                $account = $accounts->get($entry['account_id']);
                if ($account->status !== 'open' || strtoupper($account->currency) !== $entry['currency']) {
                    throw new InvalidArgumentException('Ledger account is closed or currency does not match.');
                }
            }

            $transactionId = $connection->table('moneyplugin_ledger_transactions')->insertGetId([
                'transaction_uuid' => (string) Str::uuid(),
                'core_user_id' => $actor->coreUserId,
                'idempotency_key' => $idempotencyKey,
                'transaction_type' => $transactionType,
                'status' => 'pending',
                'source_type' => $sourceType,
                'source_reference' => $sourceReference,
                'description' => $description,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalized as $entry) {
                $connection->table('moneyplugin_ledger_entries')->insert([
                    'ledger_transaction_id' => $transactionId,
                    'account_id' => $entry['account_id'],
                    'currency' => $entry['currency'],
                    'amount_minor' => $entry['amount_minor'],
                    'entry_side' => $entry['side'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $connection->table('moneyplugin_ledger_transactions')
                ->where('id', $transactionId)
                ->update(['status' => 'posted', 'posted_at' => now(), 'updated_at' => now()]);

            $posted = $connection->table('moneyplugin_ledger_transactions')
                ->where('id', $transactionId)
                ->first(['id', 'transaction_uuid', 'status']);

            return [
                'id' => (int) $posted->id,
                'transaction_uuid' => $posted->transaction_uuid,
                'status' => $posted->status,
                'reused' => false,
            ];
        }, 3);
    }

    private function validateInput(string $idempotencyKey, string $transactionType, array $entries): void
    {
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 191) {
            throw new InvalidArgumentException('A valid idempotency key is required.');
        }
        if ($transactionType === '' || strlen($transactionType) > 48) {
            throw new InvalidArgumentException('A valid transaction type is required.');
        }
        if (count($entries) < 2) {
            throw new InvalidArgumentException('A ledger posting requires at least two entries.');
        }

        $totals = [];
        foreach ($entries as $entry) {
            if (!isset($entry['account_id'], $entry['currency'], $entry['amount_minor'], $entry['side'])) {
                throw new InvalidArgumentException('Every ledger entry must specify account, currency, amount, and side.');
            }
            if (!is_int($entry['account_id']) || $entry['account_id'] < 1
                || !is_int($entry['amount_minor']) || $entry['amount_minor'] < 1) {
                throw new InvalidArgumentException('Account IDs and minor-unit amounts must be positive integers.');
            }
            $currency = strtoupper((string) $entry['currency']);
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                throw new InvalidArgumentException('Currency must be a three-letter ISO-style code.');
            }
            $side = strtolower((string) $entry['side']);
            if (!in_array($side, ['debit', 'credit'], true)) {
                throw new InvalidArgumentException('Entry side must be debit or credit.');
            }
            $currentTotal = $totals[$currency][$side] ?? 0;
            if ($entry['amount_minor'] > PHP_INT_MAX - $currentTotal) {
                throw new InvalidArgumentException('Ledger total exceeds the supported integer minor-unit range.');
            }
            $totals[$currency][$side] = $currentTotal + $entry['amount_minor'];
        }

        foreach ($totals as $currency => $sides) {
            if (($sides['debit'] ?? 0) !== ($sides['credit'] ?? 0)) {
                throw new InvalidArgumentException("Ledger entries are not balanced for {$currency}.");
            }
        }
    }

    private function connection(): Connection
    {
        return app(MoneyPluginDatabase::class)->connection();
    }
}
