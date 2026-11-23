<?php

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('sets or clears the signed-in user’s default account', function (bool $clear) {
    $user = User::factory()->create();
    $current = Account::factory()->for($user)->create();
    $replacement = Account::factory()->for($user)->create();
    $user->default_account_id = $current->id;
    $user->save();
    $defaultAccountId = $clear ? null : $replacement->id;

    $this->actingAs($user)->patchJson('/api/v1/user/default-account', [
        'default_account_id' => $defaultAccountId,
    ])->assertOk()->assertExactJson(['default_account_id' => $defaultAccountId]);

    $this->getJson('/api/user')->assertOk()->assertJsonPath('default_account_id', $defaultAccountId);
    $this->assertDatabaseHas('users', ['id' => $user->id, 'default_account_id' => $defaultAccountId]);
})->with(['replace' => [false], 'clear' => [true]]);

test('returns 404 without changing the default for unavailable accounts', function (string $availability) {
    $user = User::factory()->create();
    $current = Account::factory()->for($user)->create();
    $user->default_account_id = $current->id;
    $user->save();
    $unavailableAccountId = match ($availability) {
        'foreign' => Account::factory()->create()->id,
        'archived' => Account::factory()->for($user)->archived()->create()->id,
        'missing' => $current->id + 1,
    };

    $this->actingAs($user)->patchJson('/api/v1/user/default-account', [
        'default_account_id' => $unavailableAccountId,
    ])->assertNotFound();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'default_account_id' => $current->id]);
})->with(['foreign', 'archived', 'missing']);

test('returns 422 for a missing or invalid default account ID', function (array $payload) {
    $user = User::factory()->create();
    $current = Account::factory()->for($user)->create();
    $user->default_account_id = $current->id;
    $user->save();

    $this->actingAs($user)->patchJson('/api/v1/user/default-account', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('default_account_id');

    $this->assertDatabaseHas('users', ['id' => $user->id, 'default_account_id' => $current->id]);
})->with([
    'missing' => [[]],
    'zero' => [['default_account_id' => 0]],
    'fractional' => [['default_account_id' => 1.5]],
    'string' => [['default_account_id' => '1']],
]);

test('returns 401 for an unauthenticated default account update', function () {
    $this->patchJson('/api/v1/user/default-account', ['default_account_id' => null])
        ->assertUnauthorized();
});
