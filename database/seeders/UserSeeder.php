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
                'user_name' => 'Nael',
                'name' => 'Fernando',
                'last_name' => 'Zapata',
                'gender' => 'masculino',
                'email' => 'fernandoyael399@gmail.com',
                'password' => Hash::make('password123'),
                'rol_id' => "1",
                'created_at' => now(),
                'updated_at' => now(),
                'email_verified_at' => now(),
            ],
            [
                'user_name' => 'maria_cook',
                'name' => 'Maria',
                'last_name' => 'Gonzalez',
                'gender' => 'femenino',
                'email' => 'deitachicuervo@gmail.com',
                'password' => Hash::make('password123'),
                'created_at' => now(),
                'updated_at' => now(), 
                'rol_id' => "2",
                'email_verified_at' => now(),

            ],
            [
                'user_name' => 'iceli',
                'name' => 'Jessica',
                'last_name' => 'Juarez',
                'gender' => 'femenino',
                'email' => 'jljh1993@gmail.com',
                'password' => Hash::make('Min22194*'),
                'created_at' => now(),
                'updated_at' => now(),
                'rol_id' => "3",
                'email_verified_at' => now(),
            ],
        ]);

    }
}
