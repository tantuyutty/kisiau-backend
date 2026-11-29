<?php

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('creates an expense for the signed-in user account despite a supplied owner', function (string $amount, string $balance) {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $account = Account::factory()->for($user)->create(['opening_balance' => '100.00']);

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', [
        'account_id' => $account->id,
        'title' => '午餐',
        'description' => '便當',
        'amount' => $amount,
        'category' => 'food',
        'occurred_at' => '2026-11-13T12:00:00Z',
        'user_id' => $otherUser->id,
    ]);

    $response->assertCreated()->assertJsonPaths([
        'account_id' => $account->id,
        'destination_account_id' => null,
        'title' => '午餐',
        'description' => '便當',
        'amount' => $amount,
        'type' => 'expense',
        'category' => 'food',
        'occurred_at' => '2026-11-13T12:00:00.000000Z',
    ]);
    $this->assertDatabaseHas('transactions', [
        'id' => $response->json('id'),
        'account_id' => $account->id,
        'destination_account_id' => null,
        'title' => '午餐',
        'description' => '便當',
        'amount' => $amount,
        'category' => 'food',
        'occurred_at' => '2026-11-13 12:00:00',
    ]);
    expect($account->fresh()->balance)->toBe($balance);
})->with([
    'negative amount' => ['-125.50', '-25.50'],
    'negative cent' => ['-0.01', '99.99'],
    'minimum amount' => ['-9999999999999.99', '-9999999999899.99'],
]);

test('creates income without optional fields and adds it to the account balance', function (string $amount) {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', [
        'account_id' => $account->id,
        'amount' => $amount,
        'category' => 'salary',
        'occurred_at' => '2026-11-13T12:00:00Z',
    ]);

    $response->assertCreated()->assertJsonPaths([
        'title' => null,
        'description' => null,
        'destination_account_id' => null,
        'amount' => $amount,
        'type' => 'income',
        'account_id' => $account->id,
    ]);
    $this->assertDatabaseHas('transactions', [
        'id' => $response->json('id'),
        'account_id' => $account->id,
        'amount' => $amount,
        'category' => 'salary',
    ]);
    expect($account->fresh()->balance)->toBe($amount);
})->with([
    'one cent' => ['0.01'],
    'positive amount' => ['25.50'],
    'maximum amount' => ['9999999999999.99'],
]);

test('stores the UTC instant from an explicit transaction time offset', function (string $occurredAt, string $storedAt, string $serializedAt) {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', [
        'account_id' => $account->id,
        'amount' => '-125.50',
        'category' => 'food',
        'occurred_at' => $occurredAt,
    ]);

    $response->assertCreated()->assertJsonPath('occurred_at', $serializedAt);
    $this->assertDatabaseHas('transactions', [
        'id' => $response->json('id'),
        'occurred_at' => $storedAt,
    ]);
})->with([
    'positive offset crosses into the previous date' => [
        '2026-11-13T00:30:00+08:00', '2026-11-12 16:30:00', '2026-11-12T16:30:00.000000Z',
    ],
    'negative offset with minutes crosses into the next date' => [
        '2026-11-13T23:30:00-05:30', '2026-11-14 05:00:00', '2026-11-14T05:00:00.000000Z',
    ],
]);

test('returns 401 without creating a transaction for a guest', function () {
    $response = $this->postJson('/api/v1/transactions', [
        'account_id' => 1,
        'category' => 'food',
        'amount' => '-125.50',
        'occurred_at' => '2026-11-13T12:00:00Z',
    ]);

    $response->assertUnauthorized();
    $this->assertDatabaseEmpty('transactions');
});

test('returns 422 without creating a transaction when input is invalid', function (array $attributes, array $errors) {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', array_replace([
        'account_id' => $account->id,
        'amount' => '-125.50',
        'category' => 'food',
        'occurred_at' => '2026-11-13T12:00:00Z',
    ], $attributes));

    $response->assertUnprocessable()->assertJsonValidationErrors($errors);
    $this->assertDatabaseEmpty('transactions');
    expect($account->fresh()->balance)->toBe('0.00');
})->with([
    'missing required values' => [
        ['account_id' => null, 'amount' => null, 'category' => null, 'occurred_at' => null],
        ['account_id', 'amount', 'category', 'occurred_at'],
    ],
    'non-integer account' => [['account_id' => 'invalid'], ['account_id']],
    'non-numeric amount' => [['amount' => 'invalid'], ['amount']],
    'zero amount' => [['amount' => '0'], ['amount']],
    'decimal zero amount' => [['amount' => '0.00'], ['amount']],
    'negative zero amount' => [['amount' => '-0.00'], ['amount']],
    'excess decimal places' => [['amount' => '12.345'], ['amount']],
    'amount above decimal capacity' => [['amount' => '10000000000000.00'], ['amount']],
    'amount below decimal capacity' => [['amount' => '-10000000000000.00'], ['amount']],
    'title exceeds column length' => [['title' => str_repeat('a', 256)], ['title']],
    'description exceeds column length' => [['description' => str_repeat('a', 256)], ['description']],
    'non-integer destination' => [['destination_account_id' => 'invalid'], ['destination_account_id']],
    'invalid occurrence date' => [['occurred_at' => 'not-a-date'], ['occurred_at']],
    'impossible occurrence date' => [['occurred_at' => '2026-02-30T12:00:00+08:00'], ['occurred_at']],
    'occurrence time without a UTC offset' => [['occurred_at' => '2026-11-13T12:00:00'], ['occurred_at']],
    'occurrence time with an out-of-range UTC offset' => [['occurred_at' => '2026-11-13T12:00:00+24:00'], ['occurred_at']],
    'category exceeds column length' => [['category' => str_repeat('a', 256)], ['category']],
    'missing category without destination' => [['destination_account_id' => null, 'category' => null], ['category']],
    'positive transfer amount' => [['amount' => '25.50', 'destination_account_id' => 123], ['amount']],
]);

test('transfers once between two accounts even when the source balance becomes negative', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create(['opening_balance' => '100.00']);
    $destination = Account::factory()->for($user)->create(['opening_balance' => '20.00']);

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', [
        'account_id' => $source->id,
        'destination_account_id' => $destination->id,
        'occurred_at' => '2026-11-13T12:00:00Z',
        'amount' => '-150.25',
    ]);

    $response->assertCreated()->assertJsonPaths([
        'account_id' => $source->id,
        'destination_account_id' => $destination->id,
        'type' => 'transfer',
        'category' => null,
        'amount' => '-150.25',
    ]);
    $this->assertDatabaseHas('transactions', [
        'id' => $response->json('id'),
        'account_id' => $source->id,
        'destination_account_id' => $destination->id,
        'amount' => '-150.25',
    ]);
    $this->assertDatabaseCount('transactions', 1);
    expect($source->fresh()->balance)->toBe('-50.25');
    expect($destination->fresh()->balance)->toBe('170.25');
});

test('returns 404 without writing either side when a transfer account belongs to another user', function (string $field) {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $destination = Account::factory()->for($user)->create();
    $foreignAccount = Account::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', array_replace([
        'account_id' => $source->id,
        'destination_account_id' => $destination->id,
        'occurred_at' => '2026-11-13T12:00:00Z',
        'amount' => '-10.00',
    ], [$field => $foreignAccount->id]));

    $response->assertNotFound();
    $this->assertDatabaseEmpty('transactions');
    expect($source->fresh()->balance)->toBe('0.00');
    expect($destination->fresh()->balance)->toBe('0.00');
    expect($foreignAccount->fresh()->balance)->toBe('0.00');
})->with(['source' => ['account_id'], 'destination' => ['destination_account_id']]);

test('returns 404 without creating a transfer through an archived account', function (string $field) {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $destination = Account::factory()->for($user)->create();
    $archived = Account::factory()->for($user)->archived()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', array_replace([
        'account_id' => $source->id,
        'destination_account_id' => $destination->id,
        'occurred_at' => '2026-11-13T12:00:00Z',
        'amount' => '-10.00',
    ], [$field => $archived->id]));

    $response->assertNotFound();
    $this->assertDatabaseEmpty('transactions');
})->with(['source' => ['account_id'], 'destination' => ['destination_account_id']]);

test('returns 404 without creating a transfer through a missing account', function (string $field) {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $destination = Account::factory()->for($user)->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', array_replace([
        'account_id' => $source->id,
        'destination_account_id' => $destination->id,
        'occurred_at' => '2026-11-13T12:00:00Z',
        'amount' => '-10.00',
    ], [$field => 999999]));

    $response->assertNotFound();
    $this->assertDatabaseEmpty('transactions');
})->with(['source' => ['account_id'], 'destination' => ['destination_account_id']]);

test('returns 422 without creating a transfer to the same account', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', [
        'account_id' => $account->id,
        'destination_account_id' => $account->id,
        'occurred_at' => '2026-11-13T12:00:00Z',
        'amount' => '-10.00',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors('destination_account_id');
    $this->assertDatabaseEmpty('transactions');
});

test('returns 422 without moving funds between different currencies', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $destination = Account::factory()->for($user)->create(['currency' => 'USD']);

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', [
        'account_id' => $source->id,
        'destination_account_id' => $destination->id,
        'occurred_at' => '2026-11-13T12:00:00Z',
        'amount' => '-10.00',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors('destination_account_id');
    $this->assertDatabaseEmpty('transactions');
    expect($source->fresh()->balance)->toBe('0.00');
    expect($destination->fresh()->balance)->toBe('0.00');
});

test('lists only the signed-in user transactions', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();
    $transaction = Transaction::factory()->for($account)->income()->create();
    Transaction::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/transactions');

    $response->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $transaction->id);
});

test('includes incoming and outgoing transfers when filtering by account', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $destination = Account::factory()->for($user)->create();
    $incoming = Transaction::factory()->for($source, 'account')->transferTo($destination)->create();
    $outgoing = Transaction::factory()->for($destination, 'account')->transferTo($source)->create();
    Transaction::factory()->for($source, 'account')->income()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/transactions?account_id='.$destination->id);

    $response->assertOk()->assertJsonCount(2)->assertJsonPaths([
        '0.id' => $outgoing->id,
        '1.id' => $incoming->id,
    ]);
});

test('filters both transfer directions by account and UTC range with an exclusive end', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();
    $otherAccount = Account::factory()->for($user)->create();
    $incoming = Transaction::factory()->for($otherAccount)->transferTo($account)->create(['occurred_at' => '2026-10-31 16:00:00']);
    $outgoing = Transaction::factory()->for($account)->transferTo($otherAccount)->create(['occurred_at' => '2026-11-30 15:59:59']);
    Transaction::factory()->for($otherAccount)->transferTo($account)->create(['occurred_at' => '2026-10-31 15:59:59']);
    Transaction::factory()->for($account)->transferTo($otherAccount)->create(['occurred_at' => '2026-11-30 16:00:00']);
    Transaction::factory()->for($otherAccount)->create(['occurred_at' => '2026-11-15 12:00:00']);

    $response = $this->actingAs($user)->getJson('/api/v1/transactions?'.http_build_query([
        'account_id' => $account->id,
        'from' => '2026-11-01T00:00:00+08:00',
        'to' => '2026-12-01T00:00:00+08:00',
    ]));

    $response->assertOk()->assertJsonCount(2)->assertJsonPaths([
        '0.id' => $outgoing->id,
        '1.id' => $incoming->id,
    ]);
});

test('filters owned transactions when only one date bound is provided', function (string $bound, string $matchingTime, string $excludedTime) {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();
    $matching = Transaction::factory()->for($account)->create(['occurred_at' => $matchingTime]);
    Transaction::factory()->for($account)->create(['occurred_at' => $excludedTime]);
    Transaction::factory()->create(['occurred_at' => $matchingTime]);

    $response = $this->actingAs($user)->getJson('/api/v1/transactions?'.http_build_query([
        $bound => '2026-11-01T00:00:00Z',
    ]));

    $response->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $matching->id);
})->with([
    'from includes the start' => ['from', '2026-11-01 00:00:00', '2026-10-31 23:59:59'],
    'to excludes the end' => ['to', '2026-10-31 23:59:59', '2026-11-01 00:00:00'],
]);

test('returns 422 for an invalid transaction date range', function (array $query, string $field) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/transactions?'.http_build_query($query));

    $response->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing offset' => [['from' => '2026-11-01T00:00:00'], 'from'],
    'invalid calendar date' => [['to' => '2026-11-31T00:00:00Z'], 'to'],
    'empty bound' => [['to' => ''], 'to'],
    'equal instants with different offsets' => [
        ['from' => '2026-11-01T00:00:00Z', 'to' => '2026-11-01T08:00:00+08:00'], 'to',
    ],
    'end before start after offset conversion' => [
        ['from' => '2026-11-01T01:00:00Z', 'to' => '2026-11-01T08:00:00+08:00'], 'to',
    ],
]);

test('returns 404 instead of listing another user account transactions', function () {
    $user = User::factory()->create();
    $foreignAccount = Account::factory()->create();
    Transaction::factory()->for($foreignAccount, 'account')->create();

    $response = $this->actingAs($user)->getJson('/api/v1/transactions?account_id='.$foreignAccount->id);

    $response->assertNotFound();
});

test('returns 401 instead of listing transactions for a guest', function () {
    $response = $this->getJson('/api/v1/transactions');

    $response->assertUnauthorized();
});

test('shows an owned transaction from an archived account', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->archived()->create();
    $transaction = Transaction::factory()->for($account)->income()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/transactions/'.$transaction->id);

    $response->assertOk()->assertJsonPaths([
        'id' => $transaction->id,
        'account_id' => $account->id,
        'amount' => '100.00',
        'type' => 'income',
    ]);
});

test('returns 401 for guest requests to an individual transaction', function (string $method) {
    $transaction = Transaction::factory()->create();

    $response = $this->json($method, '/api/v1/transactions/'.$transaction->id, ['title' => 'changed']);

    $response->assertUnauthorized();
    $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'title' => null]);
})->with(['GET', 'PATCH', 'DELETE']);

test('returns 404 for another user’s transaction without changing it', function (string $method) {
    $user = User::factory()->create();
    $transaction = Transaction::factory()->create();

    $response = $this->actingAs($user)->json($method, '/api/v1/transactions/'.$transaction->id, ['title' => 'changed']);

    $response->assertNotFound();
    $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'title' => null]);
})->with(['GET', 'PATCH', 'DELETE']);

test('updates only supplied fields and moves a transfer credit to the new destination', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $oldDestination = Account::factory()->for($user)->create();
    $newDestination = Account::factory()->for($user)->create();
    $transaction = Transaction::factory()->for($source)->transferTo($oldDestination)->create([
        'title' => '保留標題',
        'description' => '舊備註',
    ]);

    $response = $this->actingAs($user)->patchJson('/api/v1/transactions/'.$transaction->id, [
        'destination_account_id' => (string) $newDestination->id,
        'amount' => '-25.50',
        'description' => null,
        'occurred_at' => '2026-11-14T00:30:00+08:00',
        'type' => 'income',
    ]);

    $response->assertOk()->assertJsonPaths([
        'id' => $transaction->id,
        'account_id' => $source->id,
        'destination_account_id' => $newDestination->id,
        'title' => '保留標題',
        'description' => null,
        'amount' => '-25.50',
        'type' => 'transfer',
        'occurred_at' => '2026-11-13T16:30:00.000000Z',
    ]);
    $this->assertDatabaseHas('transactions', [
        'id' => $transaction->id,
        'destination_account_id' => $newDestination->id,
        'description' => null,
        'amount' => '-25.50',
        'occurred_at' => '2026-11-13 16:30:00',
    ]);
    expect($source->fresh()->balance)->toBe('-25.50');
    expect($oldDestination->fresh()->balance)->toBe('0.00');
    expect($newDestination->fresh()->balance)->toBe('25.50');
});

test('requires a category when removing a transfer destination and accepts it in the same patch', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $destination = Account::factory()->for($user)->create();
    $transaction = Transaction::factory()->for($source)->transferTo($destination)->create();
    $this->actingAs($user);

    $this->patchJson('/api/v1/transactions/'.$transaction->id, ['destination_account_id' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category');
    $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'destination_account_id' => $destination->id]);

    $this->patchJson('/api/v1/transactions/'.$transaction->id, ['destination_account_id' => null, 'category' => 'food'])
        ->assertOk()
        ->assertJsonPaths(['destination_account_id' => null, 'category' => 'food', 'amount' => '-100.00', 'type' => 'expense']);
    expect($destination->fresh()->balance)->toBe('0.00');
});

test('returns 422 for a positive transfer amount even when the destination was not submitted', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $destination = Account::factory()->for($user)->create();
    $transaction = Transaction::factory()->for($source)->transferTo($destination)->create();

    $response = $this->actingAs($user)->patchJson('/api/v1/transactions/'.$transaction->id, ['amount' => '12.50']);

    $response->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'amount' => '-100.00']);
});

test('returns 422 when a patched destination matches the unchanged source', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $transaction = Transaction::factory()->for($source)->create();

    $response = $this->actingAs($user)->patchJson('/api/v1/transactions/'.$transaction->id, [
        'destination_account_id' => (string) $source->id,
    ]);

    $response->assertUnprocessable()->assertInvalid(['destination_account_id' => 'Transfer accounts must be different.']);
    $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'destination_account_id' => null]);
});

test('returns 404 when an update attempts to move a transaction to another user’s account', function (string $field) {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create();
    $foreignAccount = Account::factory()->create();
    $transaction = Transaction::factory()->for($source)->create();

    $response = $this->actingAs($user)->patchJson('/api/v1/transactions/'.$transaction->id, [$field => $foreignAccount->id]);

    $response->assertNotFound();
    $this->assertDatabaseHas('transactions', [
        'id' => $transaction->id,
        'account_id' => $source->id,
        'destination_account_id' => null,
    ]);
})->with(['account_id', 'destination_account_id']);

test('deletes an owned transfer and removes its effect on both balances', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create(['opening_balance' => '50.00']);
    $destination = Account::factory()->for($user)->create(['opening_balance' => '20.00']);
    $transaction = Transaction::factory()->for($source)->transferTo($destination)->create();

    $response = $this->actingAs($user)->deleteJson('/api/v1/transactions/'.$transaction->id);

    $response->assertNoContent();
    $this->assertModelMissing($transaction);
    expect($source->fresh()->balance)->toBe('50.00');
    expect($destination->fresh()->balance)->toBe('20.00');
});
