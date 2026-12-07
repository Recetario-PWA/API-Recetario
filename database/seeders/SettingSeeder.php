<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Configuración de muestra del negocio. Solo crea la fila si no existe: no pisa lo que ya se configuró.
class SettingSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('settings')->exists()) {
            return;
        }

        $now = now();

        DB::table('settings')->insert([
            'business_name'    => 'Menú de muestra',
            // Número de PRUEBA: reemplázalo por el de la empresa (con lada de país, solo dígitos)
            'whatsapp_number'  => '528999996419',
            'ordering_enabled' => true,
            'pickup_enabled'   => true,
            'delivery_enabled' => true,
            'delivery_fee'     => 30,
            'dine_in_enabled'  => true,
            'tables_count'     => 10,
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);
    }
}
