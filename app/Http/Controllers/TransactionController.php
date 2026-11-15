<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'account_id' => ['nullable', 'integer'],
        ]);

        $accountId = isset($validated['account_id'])
            ? $request->user()->accounts()->findOrFail($validated['account_id'])->id
            : null;

        $transactions = Transaction::query()
            ->whereHas('account', fn (Builder $accounts) => $accounts->whereBelongsTo($request->user()))
            ->when($accountId !== null, fn (Builder $transactions) => $transactions
                ->where(fn (Builder $accounts) => $accounts
                    ->where('account_id', $accountId)
                    ->orWhere('destination_account_id', $accountId)))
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
            'destination_account_id' => ['required_if:type,transfer', 'prohibited_unless:type,transfer', 'nullable', 'integer', 'different:account_id'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
            'type' => ['required', Rule::in(['income', 'expense', 'transfer'])],
            'category' => ['required_unless:type,transfer', 'nullable', 'string', 'max:255'],
            'occurred_at' => ['required', 'date'],
        ]);

        $account = $request->user()->accounts()
            ->whereNull('archived_at')
            ->findOrFail($validated['account_id']);

        if ($validated['type'] === 'transfer') {
            $destination = $request->user()->accounts()
                ->whereNull('archived_at')
                ->findOrFail($validated['destination_account_id']);

            if ($destination->currency !== $account->currency) {
                throw ValidationException::withMessages([
                    'destination_account_id' => 'Transfer accounts must use the same currency.',
                ]);
            }
        }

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
