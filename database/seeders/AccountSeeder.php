<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::query()->each(function (User $user): void {
            $user->accounts()->firstOrCreate(
                ['name' => '現金'],
                ['type' => 'cash', 'currency' => 'TWD', 'opening_balance' => '0.00'],
            );
        });
    }
}
