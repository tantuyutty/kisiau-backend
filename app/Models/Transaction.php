<?php

namespace App\Models;

use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Appends(['type'])]
#[Table('transactions')]
#[Fillable([
    'account_id',
    'destination_account_id',
    'amount',
    'category',
    'title',
    'description',
    'occurred_at',
])]
class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory;

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'destination_account_id');
    }

    /**
     * Preserve cents when SQLite returns large decimal amounts as floats.
     */
    protected function amount(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?string => $value === null
                ? null
                : $this->asDecimal(is_float($value) ? number_format($value, 2, '.', '') : $value, 2),
        );
    }

    protected function type(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->destination_account_id !== null
                ? 'transfer'
                : ($this->amount > 0 ? 'income' : 'expense'),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }
}
