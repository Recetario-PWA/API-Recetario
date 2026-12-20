<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SuperAdminCreate extends Command
{
    protected $signature = 'superadmin:create
        {email : Correo (con él inicia sesión)}
        {--name=Super admin : Nombre}
        {--password= : Contraseña (si no se indica, se genera una)}';

    protected $description = 'Crea (o actualiza la contraseña de) un super admin de la plataforma';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('El correo no es válido.');
            return self::FAILURE;
        }

        $password = $this->option('password') ?: Str::password(16, symbols: false);
        if (strlen($password) < 10) {
            $this->error('La contraseña debe tener al menos 10 caracteres.');
            return self::FAILURE;
        }

        $admin = SuperAdmin::where('email', $email)->first();
        if ($admin) {
            $admin->update(['password' => $password]);
            $this->info("Contraseña actualizada para $email");
        } else {
            SuperAdmin::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
            $this->info("Super admin creado: $email");
        }
        $this->line('Contraseña: ' . $password . ($this->option('password') ? '' : '   (guárdala: no se vuelve a mostrar)'));

        return self::SUCCESS;
    }
}
