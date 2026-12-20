<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class TenantCreate extends Command
{
    protected $signature = 'tenants:create
        {slug : Subdominio del negocio (panaderia -> panaderia.<dominio base>)}
        {name : Nombre del negocio}
        {--owner-email= : Correo del usuario dueño (administrador del negocio)}
        {--owner-name=Administrador : Nombre del dueño}
        {--owner-password= : Contraseña del dueño (si no se indica, se genera una)}';

    protected $description = 'Da de alta un negocio: crea su base de datos, sus tablas, los roles y su usuario dueño';

    public function handle(TenantManager $tenants): int
    {
        $slug = strtolower($this->argument('slug'));

        try {
            TenantManager::validateSlug($slug);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        if (Tenant::where('slug', $slug)->exists()) {
            $this->error("Ya existe un negocio con el subdominio '$slug'.");
            return self::FAILURE;
        }

        $email = $this->option('owner-email');
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('El correo del dueño no es válido.');
            return self::FAILURE;
        }

        $database = $tenants->databaseNameFor($slug);
        $tenant = null;

        try {
            $tenants->createDatabase($database);
            $tenant = Tenant::create(['slug' => $slug, 'name' => $this->argument('name'), 'database' => $database]);

            $this->info("Base de datos '$database' creada. Migrando...");
            $tenants->migrate($tenant);

            $password = null;
            $tenants->run($tenant, function () use ($email, &$password) {
                Artisan::call('db:seed', [
                    '--class' => 'RolSeeder',
                    '--database' => $this->laravel['config']['tenancy.tenant_connection'],
                    '--force' => true,
                ]);

                if ($email !== null) {
                    $password = $this->option('owner-password') ?: Str::password(14, symbols: false);
                    $owner = new User([
                        'user_name' => 'admin',
                        'name' => $this->option('owner-name'),
                        'last_name' => '-',
                        'gender' => 'masculino',
                        'email' => $email,
                        'password' => Hash::make($password),
                    ]);
                    $owner->forceFill(['rol_id' => 1, 'email_verified_at' => now()])->save();
                }
            });
        } catch (Throwable $e) {
            // No dejar un negocio a medias
            $tenant?->delete();
            try {
                $tenants->dropDatabase($database);
            } catch (Throwable) {
            }
            $this->error('No se pudo crear el negocio: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->info("Negocio '$slug' creado: https://$slug." . config('tenancy.base_domain'));
        if ($email !== null) {
            $this->line("Dueño:      $email");
            $this->line('Contraseña: ' . $password . ($this->option('owner-password') ? '' : '   (guárdala: no se vuelve a mostrar)'));
        } else {
            $this->warn('Sin dueño: el negocio no tiene ningún administrador. Vuelve a crearlo con --owner-email=...');
        }

        return self::SUCCESS;
    }
}
