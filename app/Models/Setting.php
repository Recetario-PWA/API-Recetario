<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Configuración del negocio: siempre es una sola fila.
class Setting extends Model
{
    protected $fillable = [
        'business_name',
        'whatsapp_number',
        'ordering_enabled',
        'pickup_enabled',
        'delivery_enabled',
        'delivery_fee',
        'dine_in_enabled',
        'tables_count',
    ];

    protected $casts = [
        'ordering_enabled' => 'boolean',
        'pickup_enabled' => 'boolean',
        'delivery_enabled' => 'boolean',
        'delivery_fee' => 'float',
        'dine_in_enabled' => 'boolean',
        'tables_count' => 'integer',
    ];

    // La fila de configuración; si aún no existe se crea con los valores por defecto
    public static function current(): self
    {
        return static::query()->first() ?? static::create([]);
    }
}
