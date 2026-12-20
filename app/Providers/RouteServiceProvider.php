<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            // Interno (lo llama Caddy): sin sesión ni middleware de grupo
            Route::get('internal/tls-check', \App\Http\Controllers\TlsCheckController::class);

            // Qué se está sirviendo en este host: el panel lo usa para mostrar el menú de super admin o el del negocio
            Route::middleware('api')->get('api/app-mode', fn (Request $request) => response()->json([
                'result' => true,
                'msg' => 'Modo.',
                'data' => ['mode' => \App\Http\Middleware\CentralOnly::isCentral($request) ? 'central' : 'tenant'],
            ]));

            // Plataforma (super admin): solo en el dominio central
            Route::middleware(['api', \App\Http\Middleware\CentralOnly::class])
                ->prefix('api/central')
                ->group(base_path('routes/central.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
