<?php
/**
 * Explicit MoneyPlugin database boundary.
 *
 * MoneyPlugin must use a physically separate database and a dedicated
 * database principal. A merely different Laravel connection name is not
 * an isolation boundary.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Plugins\\MoneyPlugin\\src\\Services;

use Illuminate\\Database\\Connection;
use Illuminate\\Support\\Facades\\DB;
use LogicException;

final class MoneyPluginDatabase
{
    public function connection(): Connection
    {
        $name = config('moneyplugin.database.connection');
        $default = config('database.default');

        if (!is_string($name) || $name === '' || !is_string($default) || $name === $default) {
            throw new LogicException('MoneyPlugin requires a dedicated non-default database connection.');
        }

        $plugin = config('database.connections.' . $name);
        $core = config('database.connections.' . $default);
        if (!is_array($plugin) || !is_array($core)) {
            throw new LogicException('MoneyPlugin or Core database connection is not configured.');
        }

        $driver = strtolower((string) ($plugin['driver'] ?? ''));
        if (!in_array($driver, ['sqlite', 'mysql', 'mariadb', 'pgsql'], true)
            || strtolower((string) ($core['driver'] ?? '')) !== $driver) {
            throw new LogicException('MoneyPlugin database driver is unsupported or incompatible with Core.');
        }

        if ($driver === 'sqlite') {
            $pluginPath = $this->path((string) ($plugin['database'] ?? ''));
            $corePath = $this->path((string) ($core['database'] ?? ''));
            if ($pluginPath === '' || $pluginPath === ':memory:' || !str_starts_with($pluginPath, DIRECTORY_SEPARATOR)) {
                throw new LogicException('MoneyPlugin SQLite storage must use a dedicated absolute file path.');
            }
            if ($pluginPath === $corePath) {
                throw new LogicException('MoneyPlugin database must be physically separate from Core.');
            }
            $a = @stat($pluginPath);
            $b = @stat($corePath);
            if (is_array($a) && is_array($b)
                && ($a['dev'] ?? null) === ($b['dev'] ?? null)
                && ($a['ino'] ?? null) === ($b['ino'] ?? null)) {
                throw new LogicException('MoneyPlugin database must be physically separate from Core.');
            }
        } else {
            $sameEndpoint = strtolower((string) ($plugin['host'] ?? '')) === strtolower((string) ($core['host'] ?? ''))
                && (string) ($plugin['port'] ?? '') === (string) ($core['port'] ?? '');
            $sameDatabase = (string) ($plugin['database'] ?? '') === (string) ($core['database'] ?? '');
            if ($sameEndpoint && $sameDatabase) {
                throw new LogicException('MoneyPlugin database must be physically separate from Core.');
            }
            $pluginUser = (string) ($plugin['username'] ?? '');
            $coreUser = (string) ($core['username'] ?? '');
            if ($pluginUser === '' || $coreUser === '' || hash_equals($pluginUser, $coreUser)) {
                throw new LogicException('MoneyPlugin requires a dedicated database principal.');
            }
        }

        return DB::connection($name);
    }

    private function path(string $path): string
    {
        if ($path === '' || $path === ':memory:') {
            return $path;
        }
        $real = realpath($path);
        return $real !== false ? $real : rtrim($path, DIRECTORY_SEPARATOR);
    }
}
