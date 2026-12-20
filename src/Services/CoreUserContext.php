<?php
/**
 * Core identity projection from a validated, request-scoped delegation.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Plugins\MoneyPlugin\src\Services;

use InvalidArgumentException;

final class CoreUserContext
{
    private function __construct(
        public readonly string $coreUserId,
        public readonly ?string $displayName = null,
    ) {
    }

    /**
     * @param array<string, mixed> $payload Returned only by the trusted Core API client.
     */
    public static function fromCorePayload(array $payload): self
    {
        $id = filter_var($payload['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new InvalidArgumentException('Core API user payload has no valid ID.');
        }

        $name = $payload['alias_name'] ?? $payload['name'] ?? null;

        return new self((string) $id, is_string($name) ? $name : null);
    }
}
