<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Administrador de toda la plataforma. Vive en la base CENTRAL (no en la de un negocio).
 */
class SuperAdmin extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password'];

    protected $casts = ['password' => 'hashed'];

    public function getConnectionName(): ?string
    {
        return config('tenancy.central_connection');
    }
}
