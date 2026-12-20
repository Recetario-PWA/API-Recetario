<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Throwable;

class TenantsMigrate extends Command
{
    protected $signature = 'tenants:migrate {--tenant= : Solo este subdominio (por defecto, todos los negocios activos)}';

    protected $description = 'Ejecuta las migraciones pendientes en la base de datos de cada negocio';

    public function handle(TenantManager $tenants): int
    {
        $query = Tenant::query()->where('active', true)->orderBy('id');
        if ($slug = $this->option('tenant')) {
            $query->where('slug', $slug);
        }

        $list = $query->get();
        if ($list->isEmpty()) {
            $this->warn('No hay negocios que migrar.');
            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($list as $tenant) {
            $this->line("== {$tenant->slug} ({$tenant->database})");
            try {
                $this->output->write($tenants->migrate($tenant));
            } catch (Throwable $e) {
                $failed++;
                $this->error("   Falló: " . $e->getMessage());
            }
        }

        $this->info(($list->count() - $failed) . ' de ' . $list->count() . ' negocios migrados.');
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
