<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Secciones del menú de muestra. Se puede correr varias veces sin duplicar.
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = ['Entradas', 'Platos fuertes', 'Postres', 'Bebidas'];

        $now = now();

        foreach ($categories as $order => $name) {
            DB::table('categories')->updateOrInsert(
                ['name' => $name],
                ['sort_order' => $order, 'created_at' => $now, 'updated_at' => $now]
            );
        }
    }
}
