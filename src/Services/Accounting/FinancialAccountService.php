<?php
/**
 * MoneyPlugin-owned financial account provisioning.
 *
 * The Core user ID is an opaque reference supplied by an authenticated Core
 * identity contract. This class never queries Core or validates usernames.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\MoneyPlugin\src\Services\Accounting;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

final class FinancialAccountService
{
    /**
     * Provision an account in MoneyPlugin's database for a Core identity already
     * authenticated by the caller through the approved Core REST boundary.
     *
     * @return array{id:int, core_user_id:string, account_code:string, currency:string, status:string}
     */
    public function openForCoreUser(string $coreUserId, string $accountCode, string $currency): array
    {
        $coreUserId = trim($coreUserId);
        $accountCode = trim($accountCode);
        $currency = strtoupper(trim($currency));

        if ($coreUserId === '' || strlen($coreUserId) > 191) {
            throw new InvalidArgumentException('A valid opaque Core user reference is required.');
        }
        if (!preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $accountCode)) {
            throw new InvalidArgumentException('Invalid MoneyPlugin account code.');
        }
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException('Currency must be a three-letter code.');
        }

        $connection = $this->connection();

        return $connection->transaction(function () use ($connection, $coreUserId, $accountCode, $currency): array {
            $existing = $connection->table('moneyplugin_accounts')
                ->where('core_user_id', $coreUserId)
                ->where('account_code', $accountCode)
                ->where('currency', $currency)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return [
                    'id' => (int) $existing->id,
                    'core_user_id' => $existing->core_user_id,
                    'account_code' => $existing->account_code,
                    'currency' => $existing->currency,
                    'status' => $existing->status,
                ];
            }

            $id = $connection->table('moneyplugin_accounts')->insertGetId([
                'core_user_id' => $coreUserId,
                'account_code' => $accountCode,
                'currency' => $currency,
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'id' => (int) $id,
                'core_user_id' => $coreUserId,
                'account_code' => $accountCode,
                'currency' => $currency,
                'status' => 'open',
            ];
        }, 3);
    }

    private function connection(): Connection
    {
        $name = config('moneyplugin.database.connection');
        $default = config('database.default');

        if (!is_string($name) || $name === '' || $name === $default) {
            throw new LogicException('MoneyPlugin requires an explicitly configured, non-default database connection.');
        }

        try {
            return DB::connection($name);
        } catch (\Throwable $exception) {
            throw new RuntimeException('MoneyPlugin database connection is unavailable.', 0, $exception);
        }
    }
}
