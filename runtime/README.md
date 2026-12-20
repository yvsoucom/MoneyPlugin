# MoneyPlugin standalone development runtime

MoneyPlugin runs in a separate PHP process with its own PostgreSQL database. It has no Core database connection. Every request is authenticated by a short-lived delegation credential, introspected by Core, and scoped to the Core user subject returned by Core.

## Start

```sh
CORE_API_BASE_URL=https://core.example.com docker compose -f docker-compose.dev.yml up --build -d
curl http://127.0.0.1:8082/healthz
```

Set `CORE_API_BASE_URL` to the HTTPS Core origin. TLS peer and hostname verification are enabled. Override the development database password outside local development.

## Implemented REST operations

- `POST /api/v1/core/shortcodes/render` requires `shortcodes.render`.
  - `tag: account-summary` returns the authenticated Core user's own account identifiers, currencies, and statuses.
- `POST /api/v1/core/filters/apply` requires `filters.apply`.
  - `tag: account-count` returns the authenticated Core user's own account count.
- The runtime rejects unknown tags, wrong audiences, missing scopes, invalid JSON, and oversized requests.
- The minimum account and ledger tables are initialized in the MoneyPlugin database if absent.

The Core subject ID comes only from successful Core introspection. It is not accepted from shortcode attributes or request data.

## Not enabled yet

Account provisioning/mutation, ledger posting, balance calculation, payment orders, provider callbacks, settlement, refunds, and legacy financial-data import remain disabled. Although isolated Laravel service foundations exist, they are not loaded by this minimal runtime. No payment or ledger mutation endpoint is exposed.

Keep the Core MoneyPlugin instance disabled until the full plugin-to-Core authorization contract, immutable ledger posting, idempotent settlement, webhook signature verification, and reconciliation tests are complete.

## Stop

```sh
docker compose -f docker-compose.dev.yml down
```

Add `-v` only when intentionally deleting the local development database.
