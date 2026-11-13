> For demo and practice

## Create a transaction

`POST /api/v1/transactions` requires Sanctum authentication.

```json
{
    "title": "Lunch",
    "description": "Meal",
    "amout": "125.50",
    "type": "expense"
}
```

- `amout` and `type` are required. `amout` retains the existing database column spelling and accepts signed amounts with up to two decimal places within `DECIMAL(15, 2)` capacity.
- `title` and `description` are optional and nullable. All string fields allow up to 255 characters.
- `user_id` is assigned from the authenticated user, never from the payload.
- Returns the created transaction as JSON with status `201`; invalid input returns `422`, and unauthenticated requests return `401`.
