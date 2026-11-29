<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    private const TIMESTAMP_RULES = [
        'bail',
        'required',
        'date_format:'.DATE_RFC3339.',Y-m-d\TH:i:s\Z',
        'regex:/(?:Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])\z/',
    ];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'account_id' => ['nullable', 'integer'],
            'from' => ['sometimes', ...self::TIMESTAMP_RULES],
            'to' => ['sometimes', ...self::TIMESTAMP_RULES],
        ]);

        $from = isset($validated['from']) ? Date::parse($validated['from'])->utc() : null;
        $to = isset($validated['to']) ? Date::parse($validated['to'])->utc() : null;

        if ($from !== null && $to !== null && $to <= $from) {
            throw ValidationException::withMessages([
                'to' => 'The to field must be after from.',
            ]);
        }

        $accountId = isset($validated['account_id'])
            ? $request->user()->accounts()->findOrFail($validated['account_id'])->id
            : null;

        $transactions = Transaction::query()
            ->whereHas('account', fn (Builder $accounts) => $accounts->whereBelongsTo($request->user()))
            ->when($accountId !== null, fn (Builder $transactions) => $transactions
                ->where(fn (Builder $accounts) => $accounts
                    ->where('account_id', $accountId)
                    ->orWhere('destination_account_id', $accountId)))
            ->when($from !== null, fn (Builder $transactions) => $transactions->where('occurred_at', '>=', $from))
            ->when($to !== null, fn (Builder $transactions) => $transactions->where('occurred_at', '<', $to))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get();

        return response()->json($transactions);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'account_id' => ['required', 'integer'],
            'destination_account_id' => ['nullable', 'integer', 'different:account_id'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => [
                'required',
                'numeric',
                'decimal:0,2',
                'between:-9999999999999.99,9999999999999.99',
                Rule::when($request->filled('destination_account_id'), ['lt:0']),
            ],
            'category' => ['required_without:destination_account_id', 'nullable', 'string', 'max:255'],
            'occurred_at' => self::TIMESTAMP_RULES,
        ]);

        if ($validated['amount'] == 0) {
            throw ValidationException::withMessages([
                'amount' => 'The amount field must not be zero.',
            ]);
        }

        $account = $request->user()->accounts()
            ->whereNull('archived_at')
            ->findOrFail($validated['account_id']);

        if (isset($validated['destination_account_id'])) {
            $destination = $request->user()->accounts()
                ->whereNull('archived_at')
                ->findOrFail($validated['destination_account_id']);

            if ($destination->currency !== $account->currency) {
                throw ValidationException::withMessages([
                    'destination_account_id' => 'Transfer accounts must use the same currency.',
                ]);
            }
        }

        $validated['occurred_at'] = Date::parse($validated['occurred_at'])->utc();

        $transaction = $account->transactions()->create($validated);

        return response()->json($transaction->fresh(), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Transaction $transaction)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Transaction $transaction)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Transaction $transaction)
    {
        //
    }
}
