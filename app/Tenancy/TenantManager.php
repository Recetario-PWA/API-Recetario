<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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

        $tenant = Tenant::query()->where('slug', $slug)->where('active', true)->first();

        // Con el cobro activado, un negocio vencido (pasada la gracia) deja de abrir hasta que se registre su pago
        if ($tenant && config('tenancy.billing.enforce') && $tenant->pastGrace()) {
            return null;
        }

        return $tenant;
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
            // Con el archivo abierto Windows no lo deja borrar
            DB::purge($this->tenantConnection());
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

    /**
     * Da de alta un negocio completo: base de datos, tablas, roles y (opcional) su usuario dueño.
     * Si algo falla no deja nada a medias. Devuelve el negocio y la contraseña del dueño (si se creó).
     *
     * @return array{tenant: Tenant, owner_email: ?string, owner_password: ?string}
     * @throws InvalidArgumentException si el subdominio o el correo no son válidos o ya existen
     */
    public function provision(
        string $slug,
        string $name,
        ?string $ownerEmail = null,
        string $ownerName = 'Administrador',
        ?string $ownerPassword = null,
        ?int $trialMonths = null,
        ?float $price = null,
        ?string $notes = null,
    ): array {
        $slug = strtolower($slug);
        self::validateSlug($slug);

        if (Tenant::where('slug', $slug)->exists()) {
            throw new InvalidArgumentException("Ya existe un negocio con el subdominio '$slug'.");
        }
        if ($ownerEmail !== null && !filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('El correo del dueño no es válido.');
        }

        $database = $this->databaseNameFor($slug);
        $tenant = null;
        $password = null;

        try {
            $this->createDatabase($database);
            $tenant = Tenant::create([
                'slug' => $slug,
                'name' => $name,
                'database' => $database,
                'trial_ends_at' => \App\Models\PlatformSetting::trialEnd(today(), $trialMonths),
                'price' => $price,
                'notes' => $notes,
            ]);
            $this->migrate($tenant);

            $this->run($tenant, function () use ($ownerEmail, $ownerName, $ownerPassword, &$password) {
                Artisan::call('db:seed', [
                    '--class' => 'RolSeeder',
                    '--database' => $this->tenantConnection(),
                    '--force' => true,
                ]);

                if ($ownerEmail !== null) {
                    $password = $ownerPassword ?: Str::password(14, symbols: false);
                    $this->makeOwner($ownerEmail, $ownerName, $password);
                }
            });
        } catch (\Throwable $e) {
            // No dejar un negocio a medias
            $tenant?->delete();
            try {
                $this->dropDatabase($database);
            } catch (\Throwable) {
            }
            throw $e;
        }

        return ['tenant' => $tenant, 'owner_email' => $ownerEmail, 'owner_password' => $password];
    }

    /** Crea el usuario administrador (rol 1) en el negocio activo. */
    private function makeOwner(string $email, string $name, string $password): void
    {
        $owner = new User([
            'user_name' => 'admin',
            'name' => $name,
            'last_name' => '-',
            'gender' => 'masculino',
            'email' => $email,
            'password' => Hash::make($password),
        ]);
        // El dueño debe cambiar la contraseña que le dio el super admin en su primer acceso
        $owner->forceFill(['rol_id' => 1, 'email_verified_at' => now(), 'is_owner' => true, 'must_change_password' => true])->save();
    }

    /** Correo del dueño del negocio (primer administrador), o null si no se puede leer. */
    public function ownerEmail(Tenant $tenant): ?string
    {
        try {
            return $this->run($tenant, fn () => User::where('rol_id', 1)->orderBy('id')->value('email'));
        } catch (\Throwable) {
            return null;
        }
    }

    /** Genera una contraseña nueva para el dueño del negocio y la devuelve (no se guarda en claro). */
    public function resetOwnerPassword(Tenant $tenant): ?array
    {
        return $this->run($tenant, function () {
            $owner = User::where('rol_id', 1)->orderBy('id')->first();
            if (!$owner) {
                return null;
            }
            $password = Str::password(14, symbols: false);
            $owner->forceFill(['password' => Hash::make($password), 'must_change_password' => true])->save();
            $owner->tokens()->delete(); // cierra sus sesiones con token
            return ['email' => $owner->email, 'password' => $password];
        });
    }

    /** Borra el negocio y TODOS sus datos (base de datos incluida). */
    public function destroy(Tenant $tenant): void
    {
        $this->dropDatabase($tenant->database);
        $tenant->delete();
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
