<?php

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(LazilyRefreshDatabase::class);

test('registers a user with one owned default account', function () {
    $otherAccount = Account::factory()->create();

    $response = $this->postJson('/api/v1/auth/register', [
        'name' => '新使用者',
        'email' => 'new@example.test',
        'password' => 'register-password',
        'password_confirmation' => 'register-password',
        'default_account_id' => $otherAccount->id,
    ]);

    $response->assertCreated();
    $user = User::findOrFail($response->json('user.id'));
    $defaultAccountId = $response->json('user.default_account_id');
    $this->actingAs($user)->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('default_account_id', $defaultAccountId);
    $this->getJson('/api/v1/accounts')->assertOk()->assertJsonCount(1)->assertJsonPaths([
        '0.id' => $defaultAccountId,
        '0.name' => '預設',
        '0.currency' => 'TWD',
        '0.opening_balance' => '0.00',
        '0.balance' => '0.00',
        '0.archived_at' => null,
    ]);
});

test('returns 422 with a Chinese message when the email is already registered', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/register', [
        'name' => '新使用者',
        'email' => $user->email,
        'password' => 'register-password',
        'password_confirmation' => 'register-password',
    ])->assertUnprocessable()
        ->assertInvalid(['email' => '此電子郵件已被使用。']);
});

test('returns 500 without registering the user if the default account insert fails', function () {
    Account::factory()->create(['name' => '預設']);
    Schema::table('accounts', function (Blueprint $table): void {
        $table->unique('name');
    });

    $response = $this->postJson('/api/v1/auth/register', [
        'name' => '新使用者',
        'email' => 'new@example.test',
        'password' => 'register-password',
        'password_confirmation' => 'register-password',
    ]);

    $response->assertInternalServerError();
    $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
});
