<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RecipeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('recipes')->insert([
            [
                'title' => 'Spaghetti Bolognese',
                'ingredients' => 'Spaghetti, beef, tomato sauce, onion, garlic, olive oil, salt, pepper',
                'instructions' => 'Cook pasta. Prepare sauce with beef and tomatoes. Mix and serve.',
                'image_path' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTlrQ_phnjI54o5G43bZt8w5rzAQUztbFwOZw&s',
                'prep_time' => '30 min',
                'servings' => 4,
                'user_id' => 1, // John
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title' => 'Vegetarian Tacos',
                'ingredients' => 'Tortillas, beans, avocado, lettuce, tomato, onion, salsa',
                'instructions' => 'Warm tortillas. Add beans and veggies. Top with salsa.',
                'image_path' => 'https://i.blogs.es/bee283/tacos-tofu-mango/650_1200.jpg',
                'prep_time' => '20 min',
                'servings' => 3,
                'user_id' => 2, // Maria
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title' => 'Caesar Salad',
                'ingredients' => 'Lettuce, croutons, parmesan, caesar dressing, chicken (optional)',
                'instructions' => 'Mix lettuce with dressing. Add croutons and cheese.',
                'image_path' => 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTHX1wizyBixkrUkyNdAw-dYjLaA-f2vnHGSg&s',
                'prep_time' => '15 min',
                'servings' => 2,
                'user_id' => 3, // Luis
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

    }
}
