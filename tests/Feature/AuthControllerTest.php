<?php

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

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

test('returns 500 without registering the user if the default account insert fails', function () {
    DB::unprepared("CREATE TEMP TRIGGER reject_default_account BEFORE INSERT ON accounts BEGIN SELECT RAISE(ABORT, 'Account insert failed'); END");

    try {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => '新使用者',
            'email' => 'new@example.test',
            'password' => 'register-password',
            'password_confirmation' => 'register-password',
        ]);
    } finally {
        DB::unprepared('DROP TRIGGER reject_default_account');
    }

    $response->assertInternalServerError();
    $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
});
