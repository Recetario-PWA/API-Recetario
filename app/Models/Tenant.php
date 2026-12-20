<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un negocio. Vive en la base CENTRAL; sus datos (recetas, pedidos, usuarios...) viven en su propia base.
 */
class Tenant extends Model
{
    protected $fillable = ['slug', 'name', 'database', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function getConnectionName(): ?string
    {
        return config('tenancy.central_connection');
    }
}
