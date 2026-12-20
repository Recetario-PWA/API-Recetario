<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Cambia la conexión por defecto de Laravel a la base de datos del negocio activo.
 * Con eso los modelos, Sanctum y los controladores existentes trabajan sobre los datos del negocio
 * sin enterarse de que hay varios.
 */
class TenantManager
{
    private ?Tenant $current = null;
    private ?string $centralDefault = null;

    public function current(): ?Tenant
    {
        return $this->current;
    }

    public function centralConnection(): string
    {
        return config('tenancy.central_connection');
    }

    public function tenantConnection(): string
    {
        return config('tenancy.tenant_connection');
    }

    /** "panaderia.seguridad-laguna.com" -> negocio activo "panaderia" (o null). */
    public function resolveByHost(string $host): ?Tenant
    {
        $suffix = '.' . strtolower(config('tenancy.base_domain'));
        $host = strtolower($host);

        if (!str_ends_with($host, $suffix)) {
            return null;
        }
        $slug = substr($host, 0, -strlen($suffix));
        if ($slug === '' || str_contains($slug, '.')) {
            return null;
        }

        return Tenant::query()->where('slug', $slug)->where('active', true)->first();
    }

    /** A partir de aquí, todas las consultas van a la base del negocio. */
    public function initialize(Tenant $tenant): void
    {
        $conn = $this->tenantConnection();
        $this->centralDefault ??= DB::getDefaultConnection();

        config(["database.connections.$conn.database" => $this->databaseValue($tenant->database)]);
        DB::purge($conn);
        DB::setDefaultConnection($conn);

        // Que las claves de caché (límites de peticiones, etc.) no se mezclen entre negocios
        config(['cache.prefix' => 'tenant_' . $tenant->slug . '_']);
        Cache::purge();

        $this->current = $tenant;
    }

    /** Vuelve a la base central. */
    public function end(): void
    {
        if ($this->centralDefault !== null) {
            DB::purge($this->tenantConnection());
            DB::setDefaultConnection($this->centralDefault);
        }
        $this->current = null;
    }

    /** Ejecuta $fn dentro de un negocio y siempre regresa a la base central. */
    public function run(Tenant $tenant, Closure $fn): mixed
    {
        $previous = $this->current;
        $this->initialize($tenant);
        try {
            return $fn($tenant);
        } finally {
            $this->end();
            if ($previous) {
                $this->initialize($previous);
            }
        }
    }

    public static function validateSlug(string $slug): void
    {
        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,40}[a-z0-9])?$/', $slug)) {
            throw new InvalidArgumentException('El subdominio solo admite minúsculas, números y guiones (sin guion al inicio ni al final).');
        }
        if (in_array($slug, config('tenancy.reserved'), true)) {
            throw new InvalidArgumentException("El subdominio '$slug' está reservado.");
        }
    }

    public function databaseNameFor(string $slug): string
    {
        return config('tenancy.database_prefix') . str_replace('-', '_', $slug);
    }

    /** Crea la base de datos vacía del negocio. */
    public function createDatabase(string $name): void
    {
        $this->assertSafeName($name);

        if ($this->isSqlite()) {
            $path = $this->databaseValue($name);
            if (!file_exists($path)) {
                touch($path);
            }
            return;
        }

        DB::connection($this->centralConnection())->statement(
            "CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
    }

    public function dropDatabase(string $name): void
    {
        $this->assertSafeName($name);

        if ($this->isSqlite()) {
            @unlink($this->databaseValue($name));
            return;
        }

        DB::connection($this->centralConnection())->statement("DROP DATABASE IF EXISTS `$name`");
    }

    /** Migraciones del negocio (database/migrations/tenant) sobre su base. */
    public function migrate(Tenant $tenant): string
    {
        return $this->run($tenant, function () {
            Artisan::call('migrate', [
                '--database' => $this->tenantConnection(),
                '--path' => 'database/migrations/tenant',
                '--force' => true,
            ]);
            return Artisan::output();
        });
    }

    private function databaseValue(string $name): string
    {
        return $this->isSqlite()
            ? rtrim(config('tenancy.sqlite_path'), '/\\') . DIRECTORY_SEPARATOR . $name . '.sqlite'
            : $name;
    }

    private function isSqlite(): bool
    {
        return config('database.connections.' . $this->tenantConnection() . '.driver') === 'sqlite';
    }

    private function assertSafeName(string $name): void
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new InvalidArgumentException("Nombre de base de datos no válido: $name");
        }
    }
}
