<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('users')->insert([
            [
                'user_name' => 'chef_john',
                'name' => 'John',
                'last_name' => 'Doe',
                'gender' => 'male',
                'email' => 'john@example.com',
                'password' => Hash::make('password123'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_name' => 'maria_cook',
                'name' => 'Maria',
                'last_name' => 'Gonzalez',
                'gender' => 'female',
                'email' => 'maria@example.com',
                'password' => Hash::make('password123'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_name' => 'veggie_lover',
                'name' => 'Luis',
                'last_name' => 'Martinez',
                'gender' => 'male',
                'email' => 'luis@example.com',
                'password' => Hash::make('password123'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

    }
}
