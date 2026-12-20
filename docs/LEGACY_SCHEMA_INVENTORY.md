# MoneyPlugin legacy schema inventory and migration boundary

This inventory records the legacy schema observed in the existing MoneyPlugin branch. It is not authorization to import or mutate legacy/Core data.

## Migration execution boundary

- The plugin service provider does not register migrations with the host Laravel migration repository.
- Existing historical migrations remain in `database/migrations` for source archaeology only. They are not loaded by the provider and must never be passed to Laravel's automatic migration loader.
- The new financial foundation migration is placed in `database/migrations/isolated` and creates only MoneyPlugin-owned tables. It has no Core foreign keys and must be invoked explicitly by a verified isolated MoneyPlugin migration runner using its dedicated database connection.
- The provider fails closed by default: `moneyplugin.runtime.isolated` and `moneyplugin.runtime.routes_enabled` both default to `false`, so Core does not boot MoneyPlugin routes, views, or services in-process. The routes gate must remain off because the existing balance/admin controllers still reference legacy data models and have not been replaced.
- No old table is dropped, renamed in a live database, or modified by this source-tree change.

## Observed legacy sources and incompatibilities

| Legacy source / table | Observed use or schema | Treatment |
| --- | --- | --- |
| Core `account` | AccountingService updates by `username` and reads `savingsRMB`, `savingsUSD`, `savingsSEM`. | Core-owned. Never query from the plugin DB. Resolve identity through an authenticated Core REST API; balances are not imported as authoritative without signed-off reconciliation. |
| Core `savingslog` | Legacy accounting writes username, transaction number, date, amount, currency label, and balance snapshots. | Core-owned history. Export read-only. Do not map float snapshots directly into the new ledger. |
| Core `platformbalance` | Legacy accounting reads/writes aggregate fields such as `newsem`, `semincome`, `rmbincome`, `usdincome`, and fee totals. | Core-owned aggregate/control totals, not mutable plugin balance rows. |
| Core `psubbalance` | Legacy accounting updates per-payment-type aggregates, including currency-specific income and fee fields. | Core-owned aggregate/control totals; reconcile against ledger postings. |
| Core `psavingslog` | Legacy accounting appends platform/payment-type snapshots with username and currency labels. | Core-owned history. Export read-only; classify deterministically before converting to balanced postings. |
| Core `alipay` / `yzwp_alipay` | AccountingService looks up trade details and increments `paychecked`. | Core/payment integration boundary. Plugin must receive verified authorized facts through a REST contract or provider-event verification; no SQL fallback. |
| `MoneyPlugin_savingslog` | Old plugin migration defines integer `userid/currency` and floating `amount/savings/income/preincome/pay/new`. | Historical schema only; not compatible with Core `savingslog` or the immutable ledger. |
| `MoneyPlugin_psavingslog` | Old migration defines integer `userid/currency` and floating snapshot fields. | Historical schema only; not compatible with Core `psavingslog` or the new ledger. |
| `MoneyPlugin_platformbalance` | Old migration defines `cashtype` and floating aggregate fields. | Historical schema only; not the Core `platformbalance` schema. |
| `MoneyPlugin_psubbalance` | Old migration defines composite `paytype/cashtype` and floating aggregates. | Historical schema only; not the Core `psubbalance` schema. |
| `MoneyPlugin_prate`, `MoneyPlugin_ppaytype`, `moneyplugin_currencytype` | Old configuration/rate tables use floats or integer currency/payment-type identifiers. | Preserve as reference data. Currency codes, precision, effective dates, and payment semantics require explicit reviewed mappings. |

## New plugin-owned services

- `FinancialAccountService` provisions accounts only in the explicitly configured MoneyPlugin connection. It accepts an opaque Core user reference; it does not look up usernames or query Core.
- `LedgerPostingService` posts balanced entries only to MoneyPlugin-owned ledger tables. It validates positive integer minor units, currency balance, open account state, and idempotency-key reuse.
- Both services fail closed unless `MONEYPLUGIN_DB_CONNECTION` names a configured connection different from Laravel's default connection. Do not point the plugin connection at Core.

## Import rules

1. Use a read-only Core export or Core-authorized API. Never give the plugin Core database credentials.
2. Stage original payloads and deterministic SHA-256 hashes before conversion.
3. Resolve usernames to opaque Core user IDs only through an authenticated Core identity API/export. Quarantine unresolved or ambiguous identities.
4. Do not infer currency from a numeric ID or label without a versioned mapping. Never silently round binary floating-point amounts; convert exact decimal source representations under a reviewed currency precision rule.
5. Do not assume legacy `transactionno` is numeric. AccountingService generates values with a `TXN` prefix, while one old migration declares an unsigned bigint key. Preserve the original as a source reference and reject ambiguous/colliding rows.
6. Convert accepted events into balanced immutable postings grouped by currency. A snapshot or aggregate alone is not sufficient evidence for a posting.
7. Reconcile per-user/per-currency and platform totals; record rejected rows and reasons. Cut over only after a write freeze or complete change capture and signed reconciliation.
8. Do not enable payment processing, automatic import, or plugin activation as a consequence of this inventory or migration isolation.

## Core REST contract gap

The current Core API v1 exposes user-oriented bearer-token scopes such as `users.read`, but the inspected route/controller set does not provide a MoneyPlugin-specific identity context, financial export, or account/balance contract. Do not work around this by sharing Core database credentials or storing a user's bearer token as a plugin-wide credential. Before replacing legacy SQL calls, define a Core-owned REST boundary that provides the minimum authenticated actor reference and the explicitly authorized read-only migration/export data needed by MoneyPlugin. Keep financial writes owned by MoneyPlugin.

### Direct SQL footprint in AccountingService

A static inventory of the current `src/Services/Accounting/AccountingService.php` found 134 `DB::table()` calls across 13 methods:

| Method | Direct table dependencies |
| --- | --- |
| `semRecharge`, `directMoneyPay` | `alipay` |
| `rechargetransactionAccountingPayPal`, `rechargeTransactionAccounting`, `chargetransactionAccounting`, `moneypayTransactionAccounting`, `donationBrokerageTransactionAccounting`, `moneypayBrokerageTransactionAccounting` | `account`, `savingslog`, `platformbalance`, `psubbalance`, `psavingslog`, `yzwp_alipay` |
| `donationPlatformTransactionAccounting` | `platformbalance`, `psubbalance`, `psavingslog`, `yzwp_alipay` |
| `paysemansactionAccounting`, `bonussemansactionAccounting` | `account`, `savingslog`, `platformbalance`, `psubbalance`, `psavingslog` |
| `sempaybrokeragetransactionAccounting`, `semtransfertransactionAccounting` | `account`, `savingslog`, `platformbalance`, `psubbalance`, `psavingslog` |

The `alipay` reads and `yzwp_alipay.paychecked` writes are payment-order/provider integration dependencies; the remaining tables are Core-owned account and accounting data. Replacement must be method-by-method against reviewed REST contracts and plugin-owned ledger postings. Do not bulk-rewrite the service or preserve the old SQL through a fallback connection.

## Implementation blockers

- Existing `AccountingService` still directly queries Core tables (`account`, `savingslog`, `platformbalance`, `psubbalance`, `psavingslog`, and `alipay` / `yzwp_alipay`). Replace this with plugin-owned repositories/services and explicit Core REST contracts before activation.
- Old models/controllers still refer to legacy tables and float amounts; they are not safe as the new ledger API.
- Old provider services/routes require separate security review: signature verification, idempotency, replay protection, amount/currency binding, and disabled-by-default activation.
- Tests have not been run in this environment. No migration or payment operation has been executed.
