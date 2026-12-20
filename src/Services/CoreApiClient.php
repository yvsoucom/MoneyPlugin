<?php
/**
 * Fail-closed Core API boundary for MoneyPlugin.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Plugins\MoneyPlugin\src\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * The isolated runtime delegation protocol is not implemented yet.
 * Never accept or forward the browser's personal Core bearer token here.
 */
final class CoreApiClient
{
    /** @return array<string, mixed> */
    public function currentUser(): array
    {
        throw new RuntimeException(
            'Core API delegation is unavailable until the isolated plugin identity is provisioned.'
        );
    }

    /** @return array<string, mixed> */
    public function domainMembership(string $domainId): array
    {
        if (preg_match('/\A(?:[0-9]+\.)*[0-9]+\z/D', $domainId) !== 1) {
            throw new InvalidArgumentException('Invalid Core domain identifier.');
        }

        throw new RuntimeException(
            'Core API delegation is unavailable until the isolated plugin identity is provisioned.'
        );
    }
}
