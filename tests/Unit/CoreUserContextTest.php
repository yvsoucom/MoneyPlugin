<?php
declare(strict_types=1);

namespace Plugins\MoneyPlugin\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Plugins\MoneyPlugin\src\Services\CoreUserContext;

final class CoreUserContextTest extends TestCase
{
    public function test_it_projects_only_the_core_identity_reference_and_display_name(): void
    {
        $context = CoreUserContext::fromCorePayload([
            'id' => 42,
            'name' => 'Student',
            'alias_name' => 'Learner',
            'email' => 'learner@example.test',
            'role' => 'admin',
        ]);

        self::assertSame('42', $context->coreUserId);
        self::assertSame('Learner', $context->displayName);
        self::assertObjectNotHasProperty('email', $context);
        self::assertObjectNotHasProperty('role', $context);
    }

    public function test_it_rejects_invalid_core_user_identifiers(): void
    {
        foreach ([[], ['id' => 0], ['id' => -1], ['id' => 'not-an-id']] as $payload) {
            try {
                CoreUserContext::fromCorePayload($payload);
                self::fail('Invalid Core identity payload was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
