# MoneyPlugin identity and Core API boundary

SPDX-License-Identifier: GPL-3.0-or-later

## Current state

MoneyPlugin owns its financial tables and stores Core user identifiers only as
opaque references. It must never connect to Core's database or accept a
browser-supplied Core user ID as proof of identity.

CoreApiClient currently fails closed. It does not send requests and does not
accept or forward a user's personal Core bearer token. The Core plugin-delegation
protocol and isolated runtime identity are not implemented, so no user-facing
REST route may be enabled yet.

## User identity

When Core delegation is implemented:

- Resolve the current user through the trusted CoreApiClient.
- Convert the Core response into CoreUserContext.
- Pass that context object to MoneyPlugin services that need a user reference.
- Do not pass raw user IDs from request parameters or request bodies.
- Do not accept user bearer tokens as service method parameters.
- Never treat the Core ID as a local role or permission grant.

FinancialAccountService::openForCoreUser() therefore accepts a CoreUserContext,
not a string user ID. The context contains only the opaque Core ID and optional
display name; it does not copy email, role, or permissions.

## Authorization

Core remains authoritative for user status, domain membership, and permissions.
MoneyPlugin must request authorization through approved Core REST operations
for each operation that depends on Core-owned rights. Plugin-owned account,
ledger, and payment records remain in the MoneyPlugin database.

Background jobs use a separately scoped MoneyPlugin service identity and must
not impersonate a human user.

## Fail-closed rules

- Legacy routes remain quarantined.
- moneyplugin.runtime.routes_enabled and moneyplugin.payments.enabled remain false.
- Payment creation and provider webhooks remain disabled until signature
  verification, replay protection, idempotent settlement, and acceptance tests
  are complete.
- Do not enable MoneyPlugin merely because its database is configured.
