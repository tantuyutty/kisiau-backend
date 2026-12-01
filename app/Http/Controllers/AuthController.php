<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        abort_unless($request->hasSession(), 403);
        $session = $request->session();

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->attempt($credentials)) {
            return response()->json([
                'message' => '帳號或密碼錯誤。',
            ], 401);
        }

        $session->regenerate();

        return response()->json([
            'user' => Auth::guard('web')->user(),
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.unique' => '此電子郵件已被使用。',
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create($validated);
            $account = $user->accounts()->create([
                'name' => '預設',
                'currency' => 'TWD',
                'opening_balance' => '0.00',
            ]);

            $user->default_account_id = $account->id;
            $user->save();

            return $user;
        });

        return response()->json([
            'user' => $user,
        ], 201);
    }

    public function logout(Request $request): JsonResponse
    {
        abort_unless($request->hasSession(), 403);
        $session = $request->session();

        Auth::guard('web')->logout();

        $session->invalidate();
        $session->regenerateToken();

        return response()->json([
            'message' => '已登出。',
        ]);
    }
}
