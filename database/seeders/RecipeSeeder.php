<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Platillos de muestra para el menú digital. Se puede correr varias veces sin duplicar.
class RecipeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $dishes = [
            // ---- Entradas ----
            [
                'category' => 'Entradas', 'title' => 'Guacamole con totopos', 'price' => 95, 'prep_time' => '10 min', 'calories' => 320,
                'description' => 'Aguacate machacado al momento con jitomate, cebolla, cilantro y limón, acompañado de totopos de maíz crujientes.',
                'ingredients' => 'Aguacate, jitomate, cebolla, cilantro, limón, totopos de maíz',
                'tags' => ['Vegano', 'Sin gluten'], 'allergens' => [],
                'image' => 'https://images.unsplash.com/photo-1600891964092-4316c288032e?w=800',
            ],
            [
                'category' => 'Entradas', 'title' => 'Sopa de tortilla', 'price' => 85, 'prep_time' => '15 min', 'calories' => 280,
                'description' => 'Caldo de jitomate y chile pasilla con tiras de tortilla doradas, aguacate, queso panela y un toque de crema.',
                'ingredients' => 'Caldo de jitomate, tiras de tortilla, aguacate, queso panela, crema, chile pasilla',
                'tags' => ['Vegetariano', 'Picante'], 'allergens' => ['Lácteos'],
                'image' => 'https://images.unsplash.com/photo-1547592166-23ac45744acd?w=800',
            ],
            [
                'category' => 'Entradas', 'title' => 'Ensalada César', 'price' => 110, 'prep_time' => '15 min', 'calories' => 410,
                'description' => 'Lechuga romana fresca con crutones, parmesano y nuestro aderezo césar, coronada con pollo a la parrilla.',
                'ingredients' => 'Lechuga romana, crutones, parmesano, aderezo césar, pollo a la parrilla',
                'tags' => [], 'allergens' => ['Gluten', 'Lácteos', 'Huevo', 'Pescado'],
                'image' => 'https://images.unsplash.com/photo-1546793665-c74683f339c1?w=800',
            ],

            // ---- Platos fuertes ----
            [
                'category' => 'Platos fuertes', 'title' => 'Tacos al pastor', 'price' => 120, 'prep_time' => '20 min', 'calories' => 520,
                'description' => 'Tres tacos de cerdo marinado al pastor con piña, cebolla y cilantro sobre tortilla de maíz recién hecha.',
                'ingredients' => 'Cerdo marinado al pastor, piña, cebolla, cilantro, tortilla de maíz, salsa roja',
                'tags' => ['Picante', 'Sin gluten'], 'allergens' => [],
                'image' => 'https://images.unsplash.com/photo-1565299585323-38d6b0865b47?w=800',
            ],
            [
                'category' => 'Platos fuertes', 'title' => 'Spaghetti boloñesa', 'price' => 135, 'prep_time' => '25 min', 'calories' => 690,
                'description' => 'Pasta al dente con salsa de carne de res cocida a fuego lento, tomate, ajo y parmesano rallado.',
                'ingredients' => 'Spaghetti, carne de res, salsa de tomate, cebolla, ajo, queso parmesano',
                'tags' => [], 'allergens' => ['Gluten', 'Lácteos'],
                'image' => 'https://images.unsplash.com/photo-1551183053-bf91a1d81141?w=800',
            ],
            [
                'category' => 'Platos fuertes', 'title' => 'Hamburguesa de la casa', 'price' => 155, 'prep_time' => '20 min', 'calories' => 980,
                'description' => 'Carne de res de 180 g a la parrilla con queso cheddar, tocino crujiente, lechuga y jitomate en pan brioche. Incluye papas.',
                'ingredients' => 'Carne de res 180 g, queso cheddar, tocino, lechuga, jitomate, pan brioche, papas',
                'tags' => [], 'allergens' => ['Gluten', 'Lácteos', 'Huevo'],
                'image' => 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?w=800',
            ],
            [
                'category' => 'Platos fuertes', 'title' => 'Salmón a la plancha', 'price' => 220, 'prep_time' => '25 min', 'calories' => 620,
                'description' => 'Filete de salmón dorado a la plancha con puré de papa cremoso, espárragos y salsa de mantequilla con limón.',
                'ingredients' => 'Filete de salmón, puré de papa, espárragos, mantequilla, limón',
                'tags' => ['Sin gluten'], 'allergens' => ['Pescado', 'Lácteos'],
                'image' => 'https://images.unsplash.com/photo-1467003909585-2f8a72700288?w=800',
            ],

            // ---- Postres ----
            [
                'category' => 'Postres', 'title' => 'Pastel de chocolate', 'price' => 90, 'prep_time' => '5 min', 'calories' => 560,
                'description' => 'Bizcocho húmedo de chocolate con ganache, fresas frescas y una bola de helado de vainilla.',
                'ingredients' => 'Bizcocho de chocolate, ganache, fresas, helado de vainilla',
                'tags' => ['Vegetariano'], 'allergens' => ['Gluten', 'Lácteos', 'Huevo'],
                'image' => 'https://images.unsplash.com/photo-1578985545062-69928b1d9587?w=800',
            ],
            [
                'category' => 'Postres', 'title' => 'Flan napolitano', 'price' => 75, 'prep_time' => '5 min', 'calories' => 340,
                'description' => 'El clásico flan cremoso de queso con caramelo casero.',
                'ingredients' => 'Leche, huevo, queso crema, caramelo',
                'tags' => ['Vegetariano', 'Sin gluten'], 'allergens' => ['Lácteos', 'Huevo'],
                'image' => 'https://images.unsplash.com/photo-1528975604071-b4dc52a2d18c?w=800',
            ],

            // ---- Bebidas ----
            [
                'category' => 'Bebidas', 'title' => 'Limonada natural', 'price' => 45, 'prep_time' => '5 min', 'calories' => 90,
                'description' => 'Limón recién exprimido con agua mineral o natural, bien fría.',
                'ingredients' => 'Limón, agua mineral o natural, azúcar, hielo',
                'tags' => ['Vegano', 'Sin gluten'], 'allergens' => [],
                'image' => 'https://images.unsplash.com/photo-1621263764928-df1444c5e859?w=800',
            ],
            [
                'category' => 'Bebidas', 'title' => 'Agua de jamaica', 'price' => 40, 'prep_time' => '5 min', 'calories' => 70,
                'description' => 'Infusión fría de flor de jamaica, ligeramente dulce y muy refrescante.',
                'ingredients' => 'Flor de jamaica, azúcar, hielo',
                'tags' => ['Vegano', 'Sin gluten'], 'allergens' => [],
                'image' => 'https://images.unsplash.com/photo-1544145945-f90425340c7e?w=800',
            ],
            [
                'category' => 'Bebidas', 'title' => 'Café americano', 'price' => 50, 'prep_time' => '5 min', 'calories' => 5,
                'description' => 'Café de grano recién molido, intenso y aromático.',
                'ingredients' => 'Café de grano recién molido, agua caliente',
                'tags' => ['Vegano', 'Sin gluten'], 'allergens' => [],
                'image' => 'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?w=800',
            ],
        ];

        $now = now();

        // Dueño de los platillos: el primer usuario que exista (el admin del seeder de usuarios)
        $ownerId = DB::table('users')->orderBy('id')->value('id');

        if ($ownerId === null) {
            $this->command?->warn('No hay usuarios: corre primero UserSeeder.');
            return;
        }

        // Las categorías se crean primero (CategorySeeder); si faltan, se crean aquí
        $categoryIds = [];
        foreach (array_unique(array_column($dishes, 'category')) as $name) {
            $categoryIds[$name] = DB::table('categories')->where('name', $name)->value('id')
                ?? DB::table('categories')->insertGetId(['name' => $name, 'sort_order' => 99, 'created_at' => $now, 'updated_at' => $now]);
        }

        // updateOrInsert por título: se puede correr varias veces sin duplicar platillos
        foreach ($dishes as $d) {
            DB::table('recipes')->updateOrInsert(
                ['title' => $d['title']],
                [
                    'category_id'  => $categoryIds[$d['category']],
                    'description'  => $d['description'],
                    'ingredients'  => $d['ingredients'],
                    'instructions' => '-',
                    'price'        => $d['price'],
                    'prep_time'    => $d['prep_time'],
                    'calories'     => $d['calories'],
                    'tags'         => json_encode($d['tags'], JSON_UNESCAPED_UNICODE),
                    'allergens'    => json_encode($d['allergens'], JSON_UNESCAPED_UNICODE),
                    'image_path'   => $d['image'],
                    'available'    => true,
                    'servings'     => 1,
                    'user_id'      => $ownerId,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]
            );
        }
    }
}
