<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('creates a transaction for the signed-in user despite a supplied owner', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', [
        'title' => '午餐',
        'description' => '便當',
        'amout' => '125.50',
        'type' => 'expense',
        'user_id' => $otherUser->id,
    ]);

    $response->assertCreated()
        ->assertJsonPaths([
            'title' => '午餐',
            'description' => '便當',
            'amout' => '125.50',
            'type' => 'expense',
            'user_id' => $user->id,
        ]);
    $this->assertDatabaseHas('transactions', [
        'id' => $response->json('id'),
        'title' => '午餐',
        'description' => '便當',
        'amout' => '125.50',
        'type' => 'expense',
        'user_id' => $user->id,
    ]);
});

test('creates a transaction without optional fields for zero or negative amounts', function (string $amount) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', [
        'amout' => $amount,
        'type' => 'expense',
    ]);

    $response->assertCreated()
        ->assertJsonPaths([
            'title' => null,
            'description' => null,
            'amout' => $amount,
            'type' => 'expense',
            'user_id' => $user->id,
        ]);
    $this->assertDatabaseHas('transactions', [
        'id' => $response->json('id'),
        'title' => null,
        'description' => null,
        'amout' => $amount,
        'type' => 'expense',
        'user_id' => $user->id,
    ]);
})->with([
    'zero' => ['0'],
    'negative' => ['-25.50'],
]);

test('returns 401 without creating a transaction for a guest', function () {
    $response = $this->postJson('/api/v1/transactions', [
        'amout' => '125.50',
        'type' => 'expense',
    ]);

    $response->assertUnauthorized();
    $this->assertDatabaseEmpty('transactions');
});

test('returns 422 without creating a transaction when input is invalid', function (array $attributes, array $errors) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/transactions', array_replace([
        'amout' => '125.50',
        'type' => 'expense',
    ], $attributes));

    $response->assertUnprocessable()->assertJsonValidationErrors($errors);
    $this->assertDatabaseEmpty('transactions');
})->with([
    'missing required values' => [['amout' => null, 'type' => null], ['amout', 'type']],
    'non-numeric amount' => [['amout' => 'invalid'], ['amout']],
    'excess decimal places' => [['amout' => '12.345'], ['amout']],
    'amount above decimal capacity' => [['amout' => '10000000000000.00'], ['amout']],
    'amount below decimal capacity' => [['amout' => '-10000000000000.00'], ['amout']],
    'title exceeds column length' => [['title' => str_repeat('a', 256)], ['title']],
    'description exceeds column length' => [['description' => str_repeat('a', 256)], ['description']],
    'type exceeds column length' => [['type' => str_repeat('a', 256)], ['type']],
]);
