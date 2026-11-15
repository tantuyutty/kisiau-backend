<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Expression;

#[Appends(['balance'])]
#[Fillable(['name', 'type', 'currency', 'opening_balance'])]
#[Hidden(['income_cents', 'outgoing_cents', 'incoming_cents'])]
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(Transaction::class, 'destination_account_id')
            ->where('type', 'transfer');
    }

    /**
     * Aggregate whole cents to avoid floating-point accumulation on SQLite.
     *
     * @param  Builder<Account>  $query
     */
    #[Scope]
    protected function withBalance(Builder $query): void
    {
        $integerType = in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
            ? 'SIGNED'
            : 'BIGINT';
        $cents = new Expression("CAST(ROUND(amount * 100) AS {$integerType})");

        $query->withSum([
            'transactions as income_cents' => fn (Builder $transactions) => $transactions->where('type', 'income'),
            'transactions as outgoing_cents' => fn (Builder $transactions) => $transactions->whereIn('type', ['expense', 'transfer']),
            'incomingTransfers as incoming_cents',
        ], $cents);
    }

    protected function balance(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $account = array_key_exists('income_cents', $this->getAttributes())
                    ? $this
                    : self::query()->withBalance()->findOrFail($this->getKey());

                return (string) BigDecimal::of($account->income_cents ?? 0)
                    ->plus($account->incoming_cents ?? 0)
                    ->minus($account->outgoing_cents ?? 0)
                    ->dividedBy(100, 2)
                    ->plus($account->opening_balance);
            },
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'archived_at' => 'datetime',
        ];
    }
}
