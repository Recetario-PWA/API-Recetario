<?php

namespace App\Console\Commands;

use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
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
            $result = $tenants->provision(
                $slug,
                $this->argument('name'),
                $this->option('owner-email') ?: null,
                $this->option('owner-name'),
                $this->option('owner-password') ?: null,
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('No se pudo crear el negocio: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->info("Negocio '$slug' creado: https://$slug." . config('tenancy.base_domain'));
        if ($result['owner_email'] !== null) {
            $this->line('Dueño:      ' . $result['owner_email']);
            $this->line('Contraseña: ' . $result['owner_password'] . ($this->option('owner-password') ? '' : '   (guárdala: no se vuelve a mostrar)'));
        } else {
            $this->warn('Sin dueño: el negocio no tiene ningún administrador. Vuelve a crearlo con --owner-email=...');
        }

        return self::SUCCESS;
    }
}
