<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UpdateDefaultAccountController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get("/user", function (Request $request) {
    return $request->user();
})->middleware("auth:sanctum");

Route::prefix("v1")->group(function () {
    Route::get("test", function () {
        return response()->json(["message" => "API is working"]);
    });

    Route::prefix("auth")
        ->controller(AuthController::class)
        ->group(function () {
            Route::post("login", "login")->middleware("throttle:login");
            Route::post("register", "register")->middleware(
                "throttle:register",
            );
            Route::post("logout", "logout")->middleware("auth:sanctum");
        });

    Route::controller(AccountController::class)
        ->middleware("auth:sanctum")
        ->group(function () {
            Route::get("accounts", "index");
            Route::post("accounts", "store");
            Route::patch("accounts/{account}", "update")->whereNumber(
                "account",
            );
        });

    Route::patch(
        "user/default-account",
        UpdateDefaultAccountController::class,
    )->middleware("auth:sanctum");

    Route::controller(TransactionController::class)
        ->middleware('auth:sanctum')
        ->group(function () {
            Route::get('transactions', 'index');
            Route::post('transactions', 'store');
            Route::get('transactions/{transaction}', 'show')->whereNumber('transaction');
            Route::patch('transactions/{transaction}', 'update')->whereNumber('transaction');
            Route::delete('transactions/{transaction}', 'destroy')->whereNumber('transaction');
        });
});
