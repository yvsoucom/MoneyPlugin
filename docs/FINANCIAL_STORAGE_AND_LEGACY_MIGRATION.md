# MoneyPlugin financial storage and legacy migration boundary

**Status: schema foundation only; payment and accounting runtime remain disabled.**

## Ownership

All new financial records belong to the isolated MoneyPlugin database. The Core
application must not load this repository's Laravel migrations, models,
providers, routes, controllers, views, or PHP code. This migration is intended
to be executed only by the future isolated MoneyPlugin migration runner.

MoneyPlugin stores Core user identifiers as opaque `core_user_id` strings.
There are deliberately no foreign keys, joins, or SQL lookups against Core
tables. User identity and authorization are established by the Core REST
gateway; the plugin receives only the minimum authenticated actor context over
the private runtime channel.

## New storage foundation

- `moneyplugin_accounts`: plugin-owned account identity per opaque Core user,
  account code, and currency. It is not a cached Core account row.
- `moneyplugin_ledger_transactions`: immutable transaction identity and
  idempotency boundary.
- `moneyplugin_ledger_entries`: balanced debit/credit postings in integer
  minor units. A posting service must reject unbalanced transactions and must
  never update or delete posted entries.
- `moneyplugin_payment_orders`: server-created order amount, currency,
  owner reference, provider, and lifecycle state. Browser-supplied amounts
  cannot be trusted as settlement values.
- `moneyplugin_payment_events`: provider event inbox with unique provider
  event identity for replay/deduplication.
- `moneyplugin_legacy_import_batches` and
  `moneyplugin_legacy_import_rows`: staged, hashed source snapshots and
  per-row outcomes for auditable migration and reconciliation.

All monetary values are integer minor units. Currency is explicit on every
account, order, and ledger entry. No floating-point amount columns are used in
the new financial foundation.

## Legacy data migration policy

The old implementation references Core-owned tables including `account`,
`savingslog`, `alipay`, `platformbalance`, `psubbalance`, and
`psavingslog`. Existing MoneyPlugin migrations also create inconsistent
plugin-prefixed variants of some of these tables. Neither set is an approved
source of truth for the new runtime until each legacy schema is inventoried.

Migration must be a separate, explicitly authorized process:

1. Keep legacy Core tables unchanged and read-only for the migration.
2. Capture a consistent source snapshot and record source database/table
   identity, row counts, and cryptographic hashes.
3. Stage every source row before transforming it. Preserve original primary
   keys and raw payloads for audit.
4. Map usernames to Core user IDs through a Core-authorized export/API process;
   never connect to Core SQL from MoneyPlugin. Unresolved identities are
   quarantined, not guessed.
5. Convert amounts using an approved currency/precision mapping. Reject
   ambiguous currencies, floating-point rounding discrepancies, duplicate
   transaction references, and records whose ownership cannot be established.
6. Import opening balances as balanced, explicitly identified migration
   postings. Import historical activity with original references and timestamps
   where reliable. Do not fabricate payment-provider events or claim that
   historical rows have verified signatures.
7. Reconcile per-user/per-currency balances, platform totals, transaction
   counts, rejected rows, and hashes. Require independent review and sign-off.
8. Cut over only after a controlled write freeze or equivalent change-capture
   boundary prevents lost transactions. Keep legacy records intact under the
   retention policy until sign-off and rollback window expire.

No automated importer or cutover is included in this schema commit. No legacy
table is dropped, altered, or renamed.

## Activation gate

This schema does not make MoneyPlugin operational. Activation remains blocked
until an isolated runtime, dedicated database credentials, protected secret
broker, isolated migration runner, authenticated Core gateway, immutable
balanced-ledger posting service, provider-specific webhook verification,
idempotent settlement, reconciliation, and acceptance tests are implemented
and verified.


## Core identity and cross-server delegation boundary

MoneyPlugin must not receive or forward a user's ordinary Core bearer token.
The same shared Core delegation contract applies whether MoneyPlugin runs on
the Core host, in a separate container, or on a different physical server.

The intended flow is a short-lived, single-use Core handoff code followed by
redemption by the MoneyPlugin server using its own supervisor-provisioned
identity (prefer per-plugin mutual TLS). Core then issues a short-lived token
for the Core API, bound to the authenticated MoneyPlugin server, Core user
subject, approved MoneyPlugin scopes, optional domain context, and verified
runtime generation. Every Core request must prove the same server identity;
a plugin ID header is not proof. Core rechecks current user status, scopes,
domain membership, and object-level authorization on every request.

MoneyPlugin scopes must be explicitly defined by Core and must not grant
direct access to Core financial tables. Background jobs use a separate
MoneyPlugin service identity and never impersonate a user. Delegated token
values, handoff codes, and private server credentials must not be logged,
stored in MoneyPlugin tables, or exposed to the browser.

The shared contract is documented in the Core repository at
`docs/plugins/PLUGIN_DELEGATION_AND_IDENTITY.md`. Its endpoints and the
required trusted remote server-identity lifecycle are not implemented yet.
Consequently MoneyPlugin remains inactive, payment processing remains
disabled, and no Core user bearer token may be forwarded to MoneyPlugin.
