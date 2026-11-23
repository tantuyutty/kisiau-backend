<?php

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('creates an account for the signed-in user with a negative opening balance', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/accounts', [
        'name' => '旅遊基金',
        'currency' => 'TWD',
        'opening_balance' => '-125.50',
        'display_decimal_places' => 1,
        'user_id' => $otherUser->id,
        'balance' => '99999.00',
    ]);

    $response->assertCreated()->assertJsonPaths([
        'name' => '旅遊基金',
        'currency' => 'TWD',
        'opening_balance' => '-125.50',
        'balance' => '-125.50',
        'user_id' => $user->id,
        'display_decimal_places' => 1,
    ])->assertJsonMissingPath('type');
    $this->assertDatabaseHas('accounts', [
        'id' => $response->json('id'),
        'name' => '旅遊基金',
        'currency' => 'TWD',
        'opening_balance' => '-125.50',
        'display_decimal_places' => 1,
        'user_id' => $user->id,
    ]);
});

test('ignores account type and creates an account with zero opening balance when omitted', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/accounts', [
        'name' => '現金',
        'type' => 'custom-container',
        'currency' => 'TWD',
    ]);

    $response->assertCreated()->assertJsonPaths([
        'opening_balance' => '0.00',
        'balance' => '0.00',
        'display_decimal_places' => 2,
    ])->assertJsonMissingPath('type');
    $this->assertDatabaseHas('accounts', [
        'id' => $response->json('id'),
        'user_id' => $user->id,
        'opening_balance' => '0.00',
    ]);
});

test('lists only owned accounts with balances including income expenses and both transfer directions', function () {
    $user = User::factory()->create();
    $source = Account::factory()->for($user)->create(['opening_balance' => '100.01']);
    $destination = Account::factory()->for($user)->create(['opening_balance' => '-20.02']);
    Transaction::factory()->for($source, 'account')->income()->create(['amount' => '0.10']);
    Transaction::factory()->for($source, 'account')->income()->create(['amount' => '0.20']);
    Transaction::factory()->for($source, 'account')->create(['amount' => '-30.00']);
    Transaction::factory()->for($source, 'account')->transferTo($destination)->create(['amount' => '-80.15']);
    Transaction::factory()->for($destination, 'account')->transferTo($source)->create(['amount' => '-1.01']);
    Account::factory()->create(['opening_balance' => '9999.00']);

    $response = $this->actingAs($user)->getJson('/api/v1/accounts');

    $response->assertOk()->assertJsonCount(2)->assertJsonPaths([
        '0.id' => $source->id,
        '0.opening_balance' => '100.01',
        '0.balance' => '-8.83',
        '1.id' => $destination->id,
        '1.opening_balance' => '-20.02',
        '1.balance' => '59.12',
    ])->assertJsonMissingPaths(['0.type', '1.type']);
});

test('retains cents when large transaction totals cancel each other', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create(['opening_balance' => '-0.01']);
    Transaction::factory()->for($account)->income()->count(10)->create(['amount' => '9999999999999.99']);
    Transaction::factory()->for($account)->count(10)->create(['amount' => '-9999999999999.98']);

    $response = $this->actingAs($user)->getJson('/api/v1/accounts');

    $response->assertOk()->assertJsonPath('0.balance', '0.09');
});

test('returns 422 without creating an account when input is invalid', function (array $attributes, array $errors) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/accounts', array_replace([
        'name' => '現金',
        'currency' => 'TWD',
    ], $attributes));

    $response->assertUnprocessable()->assertJsonValidationErrors($errors);
    $this->assertDatabaseEmpty('accounts');
})->with([
    'missing required values' => [['name' => null, 'currency' => null], ['name', 'currency']],
    'name exceeds column length' => [['name' => str_repeat('a', 256)], ['name']],
    'invalid currency' => [['currency' => 'US'], ['currency']],
    'lowercase currency' => [['currency' => 'usd'], ['currency']],
    'null opening balance' => [['opening_balance' => null], ['opening_balance']],
    'non-numeric opening balance' => [['opening_balance' => 'invalid'], ['opening_balance']],
    'excess decimal places' => [['opening_balance' => '0.001'], ['opening_balance']],
    'opening balance above capacity' => [['opening_balance' => '10000000000000.00'], ['opening_balance']],
    'opening balance below capacity' => [['opening_balance' => '-10000000000000.00'], ['opening_balance']],
    'invalid display precision' => [['display_decimal_places' => 3], ['display_decimal_places']],
]);

test('returns 401 without creating an account for a guest', function () {
    $response = $this->postJson('/api/v1/accounts', [
        'name' => '現金',
        'currency' => 'TWD',
    ]);

    $response->assertUnauthorized();
    $this->assertDatabaseEmpty('accounts');
});

test('returns 401 instead of listing accounts for a guest', function () {
    $response = $this->getJson('/api/v1/accounts');

    $response->assertUnauthorized();
});

test('updates display precision without changing account details or balance precision', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create(['opening_balance' => '12.34']);
    Transaction::factory()->for($account)->income()->create(['amount' => '0.01']);

    $response = $this->actingAs($user)->patchJson("/api/v1/accounts/{$account->id}", [
        'display_decimal_places' => 0,
        'opening_balance' => '999.99',
    ]);

    $response->assertOk()->assertJsonPaths([
        'display_decimal_places' => 0,
        'opening_balance' => '12.34',
        'balance' => '12.35',
    ]);
    $this->getJson('/api/v1/accounts')->assertOk()->assertJsonPath('0.display_decimal_places', 0);
});

test('returns 422 without changing display precision for invalid input', function (array $payload) {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();

    $this->actingAs($user)->patchJson("/api/v1/accounts/{$account->id}", $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('display_decimal_places');

    $this->assertDatabaseHas('accounts', ['id' => $account->id, 'display_decimal_places' => 2]);
})->with([
    'missing' => [[]],
    'null' => [['display_decimal_places' => null]],
    'negative' => [['display_decimal_places' => -1]],
    'above maximum' => [['display_decimal_places' => 3]],
    'fractional' => [['display_decimal_places' => 1.5]],
    'string' => [['display_decimal_places' => '1']],
]);

test('returns 404 without updating another user’s account', function () {
    $user = User::factory()->create();
    $account = Account::factory()->create();

    $this->actingAs($user)->patchJson("/api/v1/accounts/{$account->id}", ['display_decimal_places' => 0])
        ->assertNotFound();

    $this->assertDatabaseHas('accounts', ['id' => $account->id, 'display_decimal_places' => 2]);
});

test('returns 401 without updating an account for a guest', function () {
    $account = Account::factory()->create();

    $this->patchJson("/api/v1/accounts/{$account->id}", ['display_decimal_places' => 0])
        ->assertUnauthorized();

    $this->assertDatabaseHas('accounts', ['id' => $account->id, 'display_decimal_places' => 2]);
});
