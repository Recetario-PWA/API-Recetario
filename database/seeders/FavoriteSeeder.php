<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Favoritos de muestra para que haya platillos "populares". Se puede correr varias veces.
class FavoriteSeeder extends Seeder
{
    public function run(): void
    {
        $userIds = DB::table('users')->orderBy('id')->pluck('id')->all();

        if (count($userIds) === 0) {
            $this->command?->warn('No hay usuarios: corre primero UserSeeder.');
            return;
        }

        // Cada usuario de muestra marca estos platillos (los primeros coinciden entre usuarios,
        // así unos quedan más populares que otros)
        $picks = [
            ['Tacos al pastor', 'Hamburguesa de la casa', 'Pastel de chocolate', 'Limonada natural'],
            ['Tacos al pastor', 'Café americano', 'Hamburguesa de la casa'],
            ['Tacos al pastor', 'Flan napolitano'],
        ];

        $now = now();

        foreach ($userIds as $i => $userId) {
            foreach ($picks[$i % count($picks)] as $title) {
                $recipeId = DB::table('recipes')->where('title', $title)->value('id');

                if ($recipeId) {
                    DB::table('favorite_recipes')->insertOrIgnore([
                        'user_id' => $userId,
                        'recipe_id' => $recipeId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }
}
