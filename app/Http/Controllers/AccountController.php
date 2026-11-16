<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'opening_balance' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:-9999999999999.99,9999999999999.99'],
        ]);

        $account = $request->user()->accounts()->create($validated);

        return response()->json($account->fresh(), 201);
    }
}
