<?php

use App\Http\Controllers\central\CentralAdminController;
use App\Http\Controllers\central\CentralAuthController;
use App\Http\Controllers\central\CentralTenantController;
use Illuminate\Support\Facades\Route;

/*
| API del dominio central (admin.<dominio>): super admins y negocios.
| Se carga con el prefijo /api/central y solo responde en los dominios de TENANCY central_domains.
*/

Route::middleware('throttle:8,1')->group(function () {
    Route::post('auth/login', [CentralAuthController::class, 'login']);
    Route::post('auth/code', [CentralAuthController::class, 'code']);
    Route::post('auth/resend-code', [CentralAuthController::class, 'resend']);
});

Route::middleware('auth:superadmin')->group(function () {
    Route::get('auth/me', [CentralAuthController::class, 'me']);
    Route::post('auth/logout', [CentralAuthController::class, 'logout']);

    Route::get('tenants', [CentralTenantController::class, 'index']);
    Route::post('tenants', [CentralTenantController::class, 'store']);
    Route::put('tenants/{id}', [CentralTenantController::class, 'update'])->whereNumber('id');
    Route::post('tenants/{id}/owner-password', [CentralTenantController::class, 'resetOwnerPassword'])->whereNumber('id');
    Route::delete('tenants/{id}', [CentralTenantController::class, 'destroy'])->whereNumber('id');

    Route::get('admins', [CentralAdminController::class, 'index']);
    Route::post('admins', [CentralAdminController::class, 'store']);
    Route::delete('admins/{id}', [CentralAdminController::class, 'destroy'])->whereNumber('id');
});
