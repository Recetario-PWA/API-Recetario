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
                'gender' => 'masculino',
                'email' => 'deitachicuervo@gmail.com',
                'password' => Hash::make('password123'),
                'created_at' => now(),
                'updated_at' => now(),
                'email_verified_at' => now(),
            ],
            [
                'user_name' => 'maria_cook',
                'name' => 'Maria',
                'last_name' => 'Gonzalez',
                'gender' => 'femenino',
                'email' => 'maria@example.com',
                'password' => Hash::make('password123'),
                'created_at' => now(),
                'updated_at' => now(), 
                'email_verified_at' => now(),

            ],
            [
                'user_name' => 'veggie_lover',
                'name' => 'Luis',
                'last_name' => 'Martinez',
                'gender' => 'masculino',
                'email' => 'luis@example.com',
                'password' => Hash::make('password123'),
                'created_at' => now(),
                'updated_at' => now(),
                'email_verified_at' => now(),
            ],
        ]);

    }
}
