<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    private const DISPLAY_DECIMAL_PLACES_RULES = ['required', 'integer:strict', 'between:0,2'];

    public function index(Request $request): JsonResponse
    {
        $accounts = $request->user()->accounts()->withBalance()->orderBy('id')->get();

        return response()->json($accounts);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'opening_balance' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:-9999999999999.99,9999999999999.99'],
            'display_decimal_places' => ['sometimes', ...self::DISPLAY_DECIMAL_PLACES_RULES],
        ]);

        $account = $request->user()->accounts()->create($validated);

        return response()->json($account->fresh(), 201);
    }

    public function update(Request $request, string $account): JsonResponse
    {
        $ownedAccount = $request->user()->accounts()->findOrFail($account);
        $validated = $request->validate([
            'display_decimal_places' => self::DISPLAY_DECIMAL_PLACES_RULES,
        ]);

        $ownedAccount->update($validated);

        return response()->json($ownedAccount);
    }
}
