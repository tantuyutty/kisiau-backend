> For demo and practice

## Development

Development uses PostgreSQL 18 and the PHP `pdo_pgsql` extension. For a fresh local setup, create `.env` from `.env.example` and set `DB_PASSWORD` to a generated password (for example, `openssl rand -hex 32`) before starting PostgreSQL. Keep the existing `APP_KEY` when switching an existing installation.

```bash
composer install
php artisan key:generate --no-interaction
docker compose up -d --wait postgres
php artisan migrate --no-interaction
```

The container listens only on `127.0.0.1`, stores data in the `postgres-data` volume, and uses the `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` settings from `.env`. Set `DB_PORT` if port `5432` is occupied. Changing these credentials in `.env` does not change an already initialized PostgreSQL volume. For an existing PostgreSQL server, configure its connection details in `.env` instead of starting the container. Laravel uses UTC for the connection.

Switching `DB_CONNECTION` does not copy data. Keep a backup of any existing SQLite database and import its data into the migrated PostgreSQL schema before retiring SQLite. Treat stored transaction times as UTC only when that interpretation is known; PostgreSQL cannot recover a previously discarded offset.

The test suite defaults to in-memory SQLite. To exercise PostgreSQL locally, create a separate test database; the test suite resets its schema:

```bash
docker compose exec -T postgres sh -c 'createdb --username "$POSTGRES_USER" kisiau_test'
DB_CONNECTION=pgsql DB_DATABASE=kisiau_test vendor/bin/pest
```

## Accounts and transactions

Apply pending migrations, including `users.default_account_id` and `accounts.display_decimal_places`:

```bash
php artisan migrate --no-interaction
```

The account type removal migration permanently deletes existing account type values. Rolling it back restores a nullable column, not the previous classifications.

The initial transaction migration uses signed amounts and has no `type` column. Existing databases with that legacy column are upgraded by `2026_11_16_193603_remove_legacy_type_from_transactions_table.php` when running `php artisan migrate --no-interaction`. It replaces the legacy compound indexes with account indexes and drops only `type`, preserving transaction rows, amounts, accounts and users. Fresh databases skip the column removal. Rolling back restores a nullable column, not its old classifications or compound indexes. Do not use `migrate:fresh` to perform this upgrade: it deletes all existing data.

`POST /api/v1/auth/register` creates the user and an owned, active account named `預設` in the same database transaction. The account starts with TWD `0.00`; its ID is stored as `users.default_account_id` and returned in the registration user payload and `GET /api/user`. The migration leaves existing users' default account unset and creates no accounts for them.

All endpoints below require authentication through Sanctum.

| Method | Path | Behavior |
| --- | --- | --- |
| POST | `/api/v1/accounts` | Create an account owned by the signed-in user |
| GET | `/api/v1/accounts` | List owned accounts with calculated balances |
| PATCH | `/api/v1/accounts/{account}` | Change an owned account’s display precision |
| GET | `/api/user` | Return the signed-in user, including `default_account_id` |
| PATCH | `/api/v1/user/default-account` | Set or clear the signed-in user’s default account |
| POST | `/api/v1/transactions` | Record income, an expense, or a transfer |
| GET | `/api/v1/transactions` | List transactions belonging to owned accounts |
| GET | `/api/v1/transactions/{transaction}` | Show an owned transaction |
| PATCH | `/api/v1/transactions/{transaction}` | Update an owned transaction |
| DELETE | `/api/v1/transactions/{transaction}` | Delete an owned transaction |

Create an account:

```json
{
    "name": "現金",
    "currency": "TWD",
    "opening_balance": "100.00",
    "display_decimal_places": 0
}
```

Accounts are user-named containers; no account type is required, stored, or returned. Currency is an uppercase three-letter code. Opening balance defaults to zero and may be negative. Monetary response values are decimal strings with two fractional digits.

`display_decimal_places` is a display preference, not a rounding rule for stored amounts or API balances. It accepts a JSON integer from `0` to `2` and defaults to `2` for existing and new accounts. Create and list responses include it. To update it, send `{"display_decimal_places": 1}` to `PATCH /api/v1/accounts/{account}`; the response is the updated account. Missing or foreign accounts return `404`.

To set the default account, send `{"default_account_id": 1}` to `PATCH /api/v1/user/default-account`. The account must belong to the signed-in user and be unarchived; missing, foreign, or archived accounts return `404`. Send `{"default_account_id": null}` to clear the preference. A successful update returns `200` with the resulting `default_account_id`. Transactions still require an explicit `account_id`.

Record an expense:

```json
{
    "account_id": 1,
    "amount": "-125.50",
    "category": "food",
    "title": "午餐",
    "occurred_at": "2026-11-13T12:00:00+08:00"
}
```

Without a destination account, positive amounts are income and negative amounts are expenses. Amounts must be nonzero and have at most two decimal places. Category is required for income and expenses. Title and description are optional. `type` is derived for responses (`income`, `expense`, or `transfer`), not accepted as a classification input or stored.

`occurred_at` must be an ISO 8601 timestamp with seconds and an explicit UTC offset: `YYYY-MM-DDTHH:mm:ss±HH:mm` or `YYYY-MM-DDTHH:mm:ssZ`. Invalid dates and timestamps without a time zone return `422`. The timestamp is converted to UTC before storage and returned in UTC, e.g. `2026-11-13T12:00:00+08:00` returns `2026-11-13T04:00:00.000000Z`.

Record a transfer:

```json
{
    "account_id": 1,
    "destination_account_id": 2,
    "amount": "-150.25",
    "occurred_at": "2026-11-13T12:00:00Z"
}
```

A destination account identifies a transfer. Its amount must be negative: one transaction debits `account_id` and credits `destination_account_id` with the opposite amount. Both accounts must belong to the signed-in user, be different, be unarchived, and use the same currency. Category is optional for transfers. Insufficient balances do not block transactions.

Balances are calculated, not separately stored:

```text
balance = opening balance + sum(source account amounts) - sum(incoming transfer amounts)
```

Transactions belong to accounts rather than storing a redundant `user_id`. Client-supplied owner and balance fields cannot override ownership or the calculated balance. Missing, foreign, or archived accounts return 404 when recording a transaction; invalid input and cross-currency transfers return 422.

Use `/api/v1/transactions?account_id=2` to list an owned account's transactions, including both incoming and outgoing transfers. Account lists retain archived accounts and their historical balances.

`GET /api/v1/transactions` also accepts the optional `from` (inclusive) and `to` (exclusive) query parameters. Either bound can be used on its own or combined with `account_id`. Both use the same ISO 8601 format as `occurred_at` and are converted to UTC before filtering. Invalid bounds, or `to` at or before `from`, return `422`.

For November 2026 in Taipei, use `from=2026-11-01T00:00:00+08:00` and `to=2026-12-01T00:00:00+08:00`. URL-encode the parameters (in particular, `+` becomes `%2B`).

The transaction detail and update endpoints return `200` with the transaction. `PATCH` changes only submitted fields, and the resulting transaction must follow the same rules as a new one. To turn a transfer with no category into an expense, submit `destination_account_id: null` and a `category` together. `DELETE` permanently removes the transaction and returns `204` with no body; balances reflect the deletion automatically. All three endpoints return `404` for missing or foreign transactions.

For future schema changes, generate a new migration, implement its `up()` and `down()` methods, then run `migrate`:

```bash
php artisan make:migration add_notes_to_accounts_table --table=accounts --no-interaction
php artisan migrate --no-interaction
```
