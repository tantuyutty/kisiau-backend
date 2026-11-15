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
        'name' => '信用卡',
        'type' => 'credit_card',
        'currency' => 'TWD',
        'opening_balance' => '-125.50',
        'user_id' => $otherUser->id,
        'balance' => '99999.00',
    ]);

    $response->assertCreated()->assertJsonPaths([
        'name' => '信用卡',
        'type' => 'credit_card',
        'currency' => 'TWD',
        'opening_balance' => '-125.50',
        'balance' => '-125.50',
        'user_id' => $user->id,
    ]);
    $this->assertDatabaseHas('accounts', [
        'id' => $response->json('id'),
        'name' => '信用卡',
        'type' => 'credit_card',
        'currency' => 'TWD',
        'opening_balance' => '-125.50',
        'user_id' => $user->id,
    ]);
});

test('creates an account with zero opening balance when omitted', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/accounts', [
        'name' => '現金',
        'type' => 'cash',
        'currency' => 'TWD',
    ]);

    $response->assertCreated()->assertJsonPaths([
        'opening_balance' => '0.00',
        'balance' => '0.00',
    ]);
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
    Transaction::factory()->for($source, 'account')->create(['amount' => '30.00']);
    Transaction::factory()->for($source, 'account')->transferTo($destination)->create(['amount' => '80.15']);
    Transaction::factory()->for($destination, 'account')->transferTo($source)->create(['amount' => '1.01']);
    Account::factory()->create(['opening_balance' => '9999.00']);

    $response = $this->actingAs($user)->getJson('/api/v1/accounts');

    $response->assertOk()->assertJsonCount(2)->assertJsonPaths([
        '0.id' => $source->id,
        '0.opening_balance' => '100.01',
        '0.balance' => '-8.83',
        '1.id' => $destination->id,
        '1.opening_balance' => '-20.02',
        '1.balance' => '59.12',
    ]);
});

test('retains cents when large transaction totals cancel each other', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create(['opening_balance' => '-0.01']);
    Transaction::factory()->for($account)->income()->count(10)->create(['amount' => '9999999999999.99']);
    Transaction::factory()->for($account)->count(10)->create(['amount' => '9999999999999.98']);

    $response = $this->actingAs($user)->getJson('/api/v1/accounts');

    $response->assertOk()->assertJsonPath('0.balance', '0.09');
});

test('returns 422 without creating an account when input is invalid', function (array $attributes, array $errors) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/accounts', array_replace([
        'name' => '現金',
        'type' => 'cash',
        'currency' => 'TWD',
    ], $attributes));

    $response->assertUnprocessable()->assertJsonValidationErrors($errors);
    $this->assertDatabaseEmpty('accounts');
})->with([
    'missing required values' => [['name' => null, 'type' => null, 'currency' => null], ['name', 'type', 'currency']],
    'name exceeds column length' => [['name' => str_repeat('a', 256)], ['name']],
    'unknown account type' => [['type' => 'unknown'], ['type']],
    'invalid currency' => [['currency' => 'US'], ['currency']],
    'lowercase currency' => [['currency' => 'usd'], ['currency']],
    'null opening balance' => [['opening_balance' => null], ['opening_balance']],
    'non-numeric opening balance' => [['opening_balance' => 'invalid'], ['opening_balance']],
    'excess decimal places' => [['opening_balance' => '0.001'], ['opening_balance']],
    'opening balance above capacity' => [['opening_balance' => '10000000000000.00'], ['opening_balance']],
    'opening balance below capacity' => [['opening_balance' => '-10000000000000.00'], ['opening_balance']],
]);

test('returns 401 without creating an account for a guest', function () {
    $response = $this->postJson('/api/v1/accounts', [
        'name' => '現金',
        'type' => 'cash',
        'currency' => 'TWD',
    ]);

    $response->assertUnauthorized();
    $this->assertDatabaseEmpty('accounts');
});

test('returns 401 instead of listing accounts for a guest', function () {
    $response = $this->getJson('/api/v1/accounts');

    $response->assertUnauthorized();
});
