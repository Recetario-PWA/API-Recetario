<?php

use App\Http\Controllers\api\AuthController;
use App\Http\Controllers\api\CommentController;
use App\Http\Controllers\api\RecipeController;
use App\Http\Controllers\api\UserController;
use App\Models\Recipe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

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

Route::prefix('auth')->controller(AuthController::class)->group(function(){
    Route::get('register', 'register');
    Route::get('activation', 'activation');
    Route::get('login', 'login');
    Route::get('tfa', 'twoFactionAuthentication');
    Route::get('about-me', 'aboutMe');
    Route::get('logout', 'logout');
});

Route::prefix('user')->controller(UserController::class)->group(function(){
    Route::put('{id}', 'update')->where('id', '[0-9]+'); 
    Route::delete('{id}', 'destroy')->where('id', '[0-9]+'); 
});

Route::prefix('recipes')->controller(RecipeController::class)->group(function(){
    Route::get('/', 'index');
    Route::get('/{id}', 'show')->where('id', '[0-9]+');
    Route::post('/', 'store');
    Route::put('{id}', 'update')->where('id', '[0-9]+'); 
    Route::delete('{id}', 'destroy')->where('id', '[0-9]+'); 
});

Route::prefix('comments')->controller(CommentController::class)->group(function(){
    Route::get('/', 'index');
    Route::get('/{id}', 'show')->where('id', '[0-9]+');
    Route::post('/', 'store');
    Route::put('{id}', 'update')->where('id', '[0-9]+');
    Route::delete('{id}', 'destroy')->where('id', '[0-9]+'); 
});