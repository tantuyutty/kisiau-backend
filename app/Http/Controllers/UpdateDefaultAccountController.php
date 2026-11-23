<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UpdateDefaultAccountController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'default_account_id' => ['present', 'nullable', 'integer:strict', 'min:1'],
        ]);

        $user = $request->user();
        $defaultAccountId = $validated['default_account_id'];

        if ($defaultAccountId !== null) {
            abort_unless($user->accounts()->whereKey($defaultAccountId)->whereNull('archived_at')->exists(), 404);
        }

        $user->default_account_id = $defaultAccountId;
        $user->save();

        return response()->json(['default_account_id' => $user->default_account_id]);
    }
}
