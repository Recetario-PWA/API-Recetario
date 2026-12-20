<?php

use App\Http\Controllers\api\AccountController;
use App\Http\Controllers\api\AuthController;
use App\Http\Controllers\api\TeamController;
use App\Http\Controllers\api\BeamsAuthController;
use App\Http\Controllers\api\CategoryController;
use App\Http\Controllers\api\CouponController;
use App\Http\Controllers\api\OrderController;
use App\Http\Controllers\api\MailController;
use App\Http\Controllers\api\NotificationController;
use App\Http\Controllers\api\RecipeController;
use App\Http\Controllers\api\SettingController;
use App\Http\Controllers\api\UserController;
use App\Models\Recipe;
use App\Services\BeamsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/
// Atajo de desarrollo: entrega un token a CUALQUIER correo sin contraseña. Jamás fuera de local/pruebas.
if (app()->environment('local', 'testing')) {
    Route::post('login-prueba', [AuthController::class, 'loginPrueba']);
}

Route::prefix('auth')->controller(AuthController::class)->group(function(){
    Route::post('register', 'register');
    Route::post('login', 'login');
    Route::post('code', 'code');
    Route::put('change-password', 'changePassword');
    Route::put('verify-code', 'verifyCode');
    Route::post('resend-code', 'reSendCode');
    Route::post('resend-activation', 'resendActivation')->middleware('throttle:3,1');
    Route::get('about-me', 'aboutMe');
    Route::post('logout', 'logout')->middleware('auth:sanctum');
    Route::get('/email/verify', [MailController::class, 'activateAccount'])->name('activate.account');

});

// MENÚ PÚBLICO: se puede consultar sin iniciar sesión
Route::prefix('recipes')->controller(RecipeController::class)->group(function(){
    Route::get('/', 'index');
    Route::get('popular', 'popular');
    Route::get('/{id}', 'show')->where('id', '[0-9]+');
});

Route::get('categories', [CategoryController::class, 'index']);
Route::get('settings', [SettingController::class, 'show']);

// Pedidos y cupones: no requieren cuenta (si hay sesión se toma en cuenta, ej. cupones solo para cuentas)
Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:10,1');
Route::post('orders/track', [OrderController::class, 'track'])->middleware('throttle:60,1');
Route::post('coupons/validate', [CouponController::class, 'validateCode'])->middleware('throttle:30,1');

Route::middleware(['auth:sanctum'])->group(function(){
    // RUTAS COMPARTIDAS
    Route::middleware(['role:1,2,3'])->group(function(){
        Broadcast::routes();

        Route::prefix('user')->controller(UserController::class)->group(function(){
            Route::put('/', 'update');
            Route::delete('{id}', 'destroy')->where('id', '[0-9]+');
        });

        // Favoritos del cliente
        Route::prefix('recipes')->controller(RecipeController::class)->group(function(){
            Route::get('favorites', 'favorites');
            Route::get('favorites/ids', 'favoriteIds');
            Route::post('favorites', 'syncFavorites');
            Route::post('favorites/{id}', 'addFavorite')->where('id', '[0-9]+');
            Route::delete('favorites/{id}', 'removeFavorite')->where('id', '[0-9]+');
        });

        // Historial de pedidos y cupones del cliente con cuenta
        Route::get('orders/mine', [OrderController::class, 'mine']);
        Route::get('coupons/mine', [CouponController::class, 'mine']);

        Route::prefix('notifications')->controller(NotificationController::class)->group(function() {
            Route::get('/', [NotificationController::class, 'index']);
            Route::post('/{id}/read', [NotificationController::class, 'markAsRead']);
            Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
        });
    });

    // ADMINISTRACIÓN DEL MENÚ (la usará el panel de control de la empresa)
    Route::middleware(['role:1'])->group(function(){
        Route::prefix('recipes')->controller(RecipeController::class)->group(function(){
            Route::post('/', 'store');
            Route::post('{id}', 'update')->where('id', '[0-9]+');
            Route::delete('{id}', 'destroy')->where('id', '[0-9]+');
        });

        Route::put('settings', [SettingController::class, 'update']);

        // Mi cuenta (nombre y contraseña) y equipo del negocio
        Route::put('account/profile', [AccountController::class, 'updateProfile']);
        Route::put('account/password', [AccountController::class, 'changePassword']);
        Route::get('team', [TeamController::class, 'index']);
        Route::post('team', [TeamController::class, 'store']);
        Route::post('team/{id}/reset-password', [TeamController::class, 'resetPassword'])->where('id', '[0-9]+');
        Route::delete('team/{id}', [TeamController::class, 'destroy'])->where('id', '[0-9]+');

        // Estado de la suscripción del negocio (aviso en el panel del dueño)
        Route::get('subscription', function () {
            $tenant = app(\App\Tenancy\TenantManager::class)->current();
            if (!$tenant) {
                return response()->json(['result' => true, 'msg' => 'Sin suscripción.', 'data' => null]);
            }
            return response()->json(['result' => true, 'msg' => 'Suscripción.', 'data' => [
                'status' => $tenant->subscriptionStatus(),
                'ends_at' => $tenant->endsAt()?->toDateString(),
                'days_left' => $tenant->daysLeft(),
                'price' => $tenant->effectivePrice(),
            ]]);
        });

        // Pedidos: el negocio los ve y los marca (pendiente, confirmado, completado, cancelado)
        Route::get('orders', [OrderController::class, 'index']);
        Route::patch('orders/{id}/status', [OrderController::class, 'updateStatus'])->where('id', '[0-9]+');

        Route::prefix('coupons')->controller(CouponController::class)->group(function(){
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::put('{id}', 'update')->where('id', '[0-9]+');
            Route::delete('{id}', 'destroy')->where('id', '[0-9]+');
        });

        Route::prefix('categories')->controller(CategoryController::class)->group(function(){
            Route::post('/', 'store');
            Route::put('{id}', 'update')->where('id', '[0-9]+');
            Route::delete('{id}', 'destroy')->where('id', '[0-9]+');
        });
    });

    //SOLO ADMIN
    Route::middleware(['role:1'])->group(function(){
        Route::prefix('user')->controller(UserController::class)->group(function(){
            Route::post('role-update/{id}', 'roleUpdateRequest')->where('id', '[0-9]+');
            Route::get('/', 'index');
            Route::delete('{id}', 'destroy');
            Route::get('/all-requests', 'allRequest');
        });
    });
});
