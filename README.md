> For demo and practice

## Development

```
composer install
```

## Accounts and transactions

Apply the pending account and transaction migrations:

```bash
php artisan migrate --no-interaction
```

The account type removal migration permanently deletes existing account type values. Rolling it back restores a nullable column, not the previous classifications.

All endpoints below require authentication through Sanctum.

| Method | Path | Behavior |
| --- | --- | --- |
| POST | `/api/v1/accounts` | Create an account owned by the signed-in user |
| GET | `/api/v1/accounts` | List owned accounts with calculated balances |
| POST | `/api/v1/transactions` | Record income, an expense, or a transfer |
| GET | `/api/v1/transactions` | List transactions belonging to owned accounts |

Create an account:

```json
{
    "name": "現金",
    "currency": "TWD",
    "opening_balance": "100.00"
}
```

Accounts are user-named containers; no account type is required, stored, or returned. Currency is an uppercase three-letter code. Opening balance defaults to zero and may be negative. Monetary response values are decimal strings with two fractional digits.

Record an expense:

```json
{
    "account_id": 1,
    "type": "expense",
    "amount": "125.50",
    "category": "food",
    "title": "午餐",
    "occurred_at": "2026-11-13T12:00:00Z"
}
```

For income, use `type: "income"`; the amount is added instead of subtracted. Amounts must be positive and have at most two decimal places. Category is required for income and expenses. Title and description are optional. `occurred_at` must be a valid date and is returned as a UTC ISO 8601 timestamp.

Record a transfer:

```json
{
    "account_id": 1,
    "destination_account_id": 2,
    "type": "transfer",
    "amount": "150.25",
    "occurred_at": "2026-11-13T12:00:00Z"
}
```

A transfer is one transaction: it subtracts from `account_id` and adds to `destination_account_id`. Both accounts must belong to the signed-in user, be different, be unarchived, and use the same currency. Category is optional for transfers. Destination account is not allowed for income or expenses. Insufficient balances do not block transactions.

Balances are calculated, not separately stored:

```text
balance = opening balance + income - expenses - outgoing transfers + incoming transfers
```

Transactions belong to accounts rather than storing a redundant `user_id`. Client-supplied owner and balance fields cannot override ownership or the calculated balance. Missing, foreign, or archived accounts return 404 when recording a transaction; invalid input and cross-currency transfers return 422.

Use `/api/v1/transactions?account_id=2` to list an owned account's transactions, including both incoming and outgoing transfers. Account lists retain archived accounts and their historical balances.

For future schema changes, generate a new migration, implement its `up()` and `down()` methods, then run `migrate`:

```bash
php artisan make:migration add_notes_to_accounts_table --table=accounts --no-interaction
php artisan migrate --no-interaction
```
