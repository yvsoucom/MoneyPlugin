# MoneyPlugin standalone development runtime

This is an isolated process/database smoke-test scaffold, not the completed financial application API.

## Start

```sh
docker compose -f docker-compose.dev.yml up --build -d
curl http://127.0.0.1:8082/healthz
```

The app container is a separate PHP process and PostgreSQL runs in its own named volume. No Core database connection is configured or mounted.

## Stop

```sh
docker compose -f docker-compose.dev.yml down
```

Add `-v` only when intentionally deleting the local development database.

## Current boundary

Only `/healthz` and `/api/health` are exposed. All other routes return 404. Payment creation, payment callbacks, account and ledger APIs remain disabled. The health endpoint does not prove that financial migrations or payment integrations are ready. Do not pass a browser's personal Core bearer token to this container.

This scaffold is for local development only. Do not publish it directly to the Internet or reuse its sample database password in a shared environment.
