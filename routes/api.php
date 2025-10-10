<?php

use App\Http\Controllers\api\AuthController;
use App\Http\Controllers\api\BeamsAuthController;
use App\Http\Controllers\api\CommentController;
use App\Http\Controllers\api\MailController;
use App\Http\Controllers\api\NotificationController;
use App\Http\Controllers\api\RecipeController;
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
Route::post('login-prueba', [AuthController::class, 'loginPrueba']);

Route::prefix('auth')->controller(AuthController::class)->group(function(){
    Route::post('register', 'register');
    Route::post('login', 'login');
    Route::post('code', 'code');
    Route::post('resend-code', 'reSendCode');
    Route::get('about-me', 'aboutMe')->middleware('auth:sanctum');
    Route::post('logout', 'logout')->middleware('auth:sanctum');
    Route::get('/email/verify', [MailController::class, 'activateAccount'])->name('activate.account');

});

Route::middleware(['auth:sanctum', 'role:1,3'])->group(function(){

    Broadcast::routes();

    Route::prefix('user')->controller(UserController::class)->group(function(){
        Route::put('/', 'update');
        Route::delete('{id}', 'destroy')->where('id', '[0-9]+'); 
    });

    Route::prefix('recipes')->controller(RecipeController::class)->group(function(){
        Route::get('favorites', 'favorites');
        Route::get('user-recipes', 'userRecipes');
        Route::get('/', 'index');
        Route::get('/', 'index');
        Route::get('/{id}', 'show')->where('id', '[0-9]+');
        Route::post('/', 'store');
        Route::post('{id}', 'update')->where('id', '[0-9]+'); 
        Route::delete('{id}', 'destroy')->where('id', '[0-9]+'); 
    });

    Route::prefix('comments')->controller(CommentController::class)->group(function(){
        Route::get('/', 'index');
        Route::get('history-comments', 'historyComments');
        Route::get('/{id}', 'show')->where('id', '[0-9]+');
        Route::post('/', 'store');
        Route::put('{id}', 'update')->where('id', '[0-9]+');
        Route::delete('{id}', 'destroy')->where('id', '[0-9]+'); 
    });

    Route::prefix('notifications')->controller(NotificationController::class)->group(function() {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
    });
});
Route::middleware(['auth:sanctum', 'role:2'])->group(function(){

    Broadcast::routes();

    Route::prefix('user')->controller(UserController::class)->group(function(){
        Route::put('/', 'update');
        Route::delete('{id}', 'destroy')->where('id', '[0-9]+'); 
        //Recibe token y comment (por qué quiere subir de rango)
        Route::post('role-request', 'roleRequest');
    });

    Route::prefix('recipes')->controller(RecipeController::class)->group(function(){
        Route::get('favorites', 'favorites');
        Route::get('user-recipes', 'userRecipes');
        Route::get('/', 'index');
        Route::get('/{id}', 'show')->where('id', '[0-9]+');
    });

    Route::prefix('comments')->controller(CommentController::class)->group(function(){
        Route::get('/', 'index');
        Route::get('history-comments', 'historyComments');
        Route::get('/{id}', 'show')->where('id', '[0-9]+');
    });

    Route::prefix('notifications')->controller(NotificationController::class)->group(function() {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
    });
});

Route::middleware(['auth:sanctum', 'role:1'])->group(function(){

    Broadcast::routes();

    Route::prefix('user')->controller(UserController::class)->group(function(){
        //Recibe id (de la solicitud) y status (true o false) depende si lo cancelo
        Route::post('role-update/{id}', 'roleUpdateRequest')->where('id', '[0-9]+');
        Route::get('/', 'index');
    });
});
