<?php

use App\Http\Controllers\central\CentralAccountController;
use App\Http\Controllers\central\CentralAdminController;
use App\Http\Controllers\central\CentralAuthController;
use App\Http\Controllers\central\CentralBillingController;
use App\Http\Controllers\central\CentralMetricsController;
use App\Http\Controllers\central\CentralSignupController;
use App\Http\Controllers\central\CentralTenantController;
use Illuminate\Support\Facades\Route;

/*
| API del dominio central (admin.<dominio>): super admins y negocios.
| Se carga con el prefijo /api/central y solo responde en los dominios de TENANCY central_domains.
*/

// Registro público de negocios (sin sesión): cada paso con su propio límite por IP
Route::get('signup/status', [CentralSignupController::class, 'status']);
Route::get('signup/check', [CentralSignupController::class, 'check'])->middleware('throttle:40,1');
Route::post('signup/start', [CentralSignupController::class, 'start'])->middleware('throttle:5,60');
Route::post('signup/resend', [CentralSignupController::class, 'resend'])->middleware('throttle:5,60');
Route::post('signup/confirm', [CentralSignupController::class, 'confirm'])->middleware('throttle:10,10');

Route::middleware('throttle:8,1')->group(function () {
    Route::post('auth/login', [CentralAuthController::class, 'login']);
    Route::post('auth/code', [CentralAuthController::class, 'code']);
    Route::post('auth/resend-code', [CentralAuthController::class, 'resend']);
});

Route::middleware('auth:superadmin')->group(function () {
    Route::get('auth/me', [CentralAuthController::class, 'me']);
    Route::put('account/profile', [CentralAccountController::class, 'profile']);
    Route::middleware('throttle:6,10')->group(function () {
        Route::post('account/email', [CentralAccountController::class, 'requestEmail']);
        Route::post('account/email/confirm', [CentralAccountController::class, 'confirmEmail']);
    });
    Route::post('auth/logout', [CentralAuthController::class, 'logout']);

    Route::get('tenants', [CentralTenantController::class, 'index']);
    Route::post('tenants', [CentralTenantController::class, 'store']);
    Route::put('tenants/{id}', [CentralTenantController::class, 'update'])->whereNumber('id');
    Route::post('tenants/{id}/owner-password', [CentralTenantController::class, 'resetOwnerPassword'])->whereNumber('id');
    Route::delete('tenants/{id}', [CentralTenantController::class, 'destroy'])->whereNumber('id');

    Route::get('summary', [CentralBillingController::class, 'summary']);
    Route::get('metrics', [CentralMetricsController::class, 'index']);
    Route::put('billing-settings', [CentralBillingController::class, 'updateSettings']);
    Route::get('tenants/{id}/payments', [CentralBillingController::class, 'payments'])->whereNumber('id');
    Route::post('tenants/{id}/payments', [CentralBillingController::class, 'addPayment'])->whereNumber('id');
    Route::delete('tenants/{id}/payments/{paymentId}', [CentralBillingController::class, 'deletePayment'])->whereNumber(['id', 'paymentId']);

    Route::get('admins',[CentralAdminController::class, 'index']);
    Route::post('admins', [CentralAdminController::class, 'store']);
    Route::delete('admins/{id}', [CentralAdminController::class, 'destroy'])->whereNumber('id');
});
