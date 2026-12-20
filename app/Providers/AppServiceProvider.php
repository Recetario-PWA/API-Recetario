<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Tenancy\TenantManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Base central: tabla de negocios (siempre se migra en la conexión por defecto).
        $this->loadMigrationsFrom(database_path('migrations/central'));

        // Sin multi-tenant (instalación de un solo negocio), las tablas del negocio van en la misma base.
        // Con multi-tenant se migran por negocio: php artisan tenants:migrate
        if (!config('tenancy.enabled')) {
            $this->loadMigrationsFrom(database_path('migrations/tenant'));
        }
    }
}
