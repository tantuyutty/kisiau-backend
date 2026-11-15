<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'account_id' => Account::factory(),
            'destination_account_id' => null,
            'title' => null,
            'description' => null,
            'amount' => '100.00',
            'type' => 'expense',
            'category' => 'food',
            'occurred_at' => '2026-11-13 12:00:00',
        ];
    }

    public function income(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'income',
            'category' => 'salary',
        ]);
    }

    public function transferTo(Account $destination): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'transfer',
            'destination_account_id' => $destination->id,
            'category' => null,
        ]);
    }
}
