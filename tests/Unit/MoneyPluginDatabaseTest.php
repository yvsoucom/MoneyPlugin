<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Plugins\MoneyPlugin\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use Plugins\MoneyPlugin\src\Services\MoneyPluginDatabase;

final class MoneyPluginDatabaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $app = new Application(sys_get_temp_dir());
        $app->instance('config', new Repository([
            'database' => [
                'default' => 'mysql',
                'connections' => [
                    'mysql' => [
                        'driver' => 'mysql', 'host' => 'db.internal',
                        'port' => 3306, 'database' => 'core', 'username' => 'core_user',
                    ],
                    'moneyplugin' => [
                        'driver' => 'mysql', 'host' => 'db.internal',
                        'port' => 3306, 'database' => 'money', 'username' => 'money_user',
                    ],
                ],
            ],
            'moneyplugin' => ['database' => ['connection' => 'moneyplugin']],
        ]));
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        parent::tearDown();
    }

    public function test_it_rejects_the_core_default_connection(): void
    {
        config(['moneyplugin.database.connection' => 'mysql']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('non-default');
        (new MoneyPluginDatabase())->connection();
    }

    public function test_it_rejects_the_same_database_even_with_a_different_principal(): void
    {
        config(['database.connections.moneyplugin.database' => 'core']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('physically separate');
        (new MoneyPluginDatabase())->connection();
    }

    public function test_it_rejects_a_shared_database_principal(): void
    {
        config(['database.connections.moneyplugin.username' => 'core_user']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('dedicated database principal');
        (new MoneyPluginDatabase())->connection();
    }

    public function test_it_rejects_sqlite_memory_storage(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => '/tmp/core.sqlite'],
            'database.connections.moneyplugin' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('absolute file path');
        (new MoneyPluginDatabase())->connection();
    }
}
