<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $accounts = $request->user()->accounts()->withBalance()->orderBy('id')->get();

        return response()->json($accounts);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['cash', 'bank', 'credit_card'])],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'opening_balance' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:-9999999999999.99,9999999999999.99'],
        ]);

        $account = $request->user()->accounts()->create($validated);

        return response()->json($account->fresh(), 201);
    }
}
