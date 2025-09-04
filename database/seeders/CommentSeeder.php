<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CommentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('comments')->insert([
            [
                'content' => 'Delicious recipe, my family loved it!',
                'score' => 5,
                'recipe_id' => 1, // Spaghetti
                'user_id' => 2, // Maria
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'content' => 'Really tasty and easy to make.',
                'score' => 4,
                'recipe_id' => 2, // Tacos
                'user_id' => 3, // Luis
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'content' => 'I added chicken and it was great!',
                'score' => 5,
                'recipe_id' => 3, // Salad
                'user_id' => 1, // John
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
