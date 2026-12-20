<?php
declare(strict_types=1);

namespace Plugins\MoneyPlugin\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Plugins\MoneyPlugin\src\Services\CoreApiClient;
use RuntimeException;

final class CoreApiClientTest extends TestCase
{
    public function test_it_fails_closed_without_a_plugin_bound_delegation(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Core API delegation is unavailable');

        (new CoreApiClient())->currentUser();
    }

    public function test_it_rejects_malformed_domain_ids(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CoreApiClient())->domainMembership('../17');
    }

    public function test_it_does_not_allow_valid_domain_lookup_without_delegation(): void
    {
        $this->expectException(RuntimeException::class);
        (new CoreApiClient())->domainMembership('17');
    }
}
