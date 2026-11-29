<?php

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(LazilyRefreshDatabase::class);

test('preserves historical transactions and allows new expenses after upgrading the legacy schema', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create(['opening_balance' => '100.00']);
    Schema::table('transactions', function (Blueprint $table) {
        $table->string('type');
        $table->dropIndex(['account_id']);
        $table->dropIndex(['destination_account_id']);
        $table->index(['account_id', 'type']);
        $table->index(['destination_account_id', 'type']);
    });
    $legacyId = DB::table('transactions')->insertGetId([
        'account_id' => $account->id,
        'amount' => '-12.50',
        'type' => 'expense',
        'title' => '保留交易',
        'category' => 'food',
        'occurred_at' => '2026-11-13 12:00:00',
    ]);
    $migration = require database_path('migrations/2026_11_16_193603_remove_legacy_type_from_transactions_table.php');

    $migration->up();

    $this->actingAs($user)->getJson('/api/v1/transactions')->assertOk()->assertJsonFragment([
        'id' => $legacyId,
        'title' => '保留交易',
        'amount' => '-12.50',
    ]);
    $response = $this->postJson('/api/v1/transactions', [
        'account_id' => $account->id,
        'amount' => '-1.25',
        'category' => 'food',
        'occurred_at' => '2026-11-14T12:00:00Z',
    ]);
    $response->assertCreated()->assertJsonPaths(['amount' => '-1.25', 'type' => 'expense']);
    $this->assertDatabaseHas('transactions', ['id' => $response->json('id'), 'amount' => '-1.25']);
    expect($account->fresh()->balance)->toBe('86.25');
});
