<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

// Configuración del negocio: siempre es una sola fila.
class Setting extends Model
{
    protected $fillable = [
        'business_name',
        'primary_color',
        'logo_path',
        'favicon_path',
        'whatsapp_number',
        'ordering_enabled',
        'pickup_enabled',
        'delivery_enabled',
        'delivery_fee',
        'dine_in_enabled',
        'tables_count',
        'description',
        'address',
        'phone',
        'business_email',
        'schedule',
        'instagram',
        'facebook',
    ];

    protected $casts = [
        'ordering_enabled' => 'boolean',
        'pickup_enabled' => 'boolean',
        'delivery_enabled' => 'boolean',
        'delivery_fee' => 'float',
        'dine_in_enabled' => 'boolean',
        'tables_count' => 'integer',
    ];

    // Las rutas internas no se exponen: la API entrega las URLs ya armadas
    protected $hidden = ['logo_path', 'favicon_path'];
    protected $appends = ['logo_url', 'favicon_url'];

    public function getLogoUrlAttribute(): ?string
    {
        return self::urlFor($this->logo_path);
    }

    public function getFaviconUrlAttribute(): ?string
    {
        return self::urlFor($this->favicon_path);
    }

    // En el disco público la URL es relativa (/storage/...): sirve en cualquier subdominio del negocio
    public static function urlFor(?string $path): ?string
    {
        if(!$path)
        {
            return null;
        }
        $disk = config('filesystems.recipes_disk');
        return $disk === 'public' ? '/storage/' . $path : Storage::disk($disk)->url($path);
    }

    // La fila de configuración; si aún no existe se crea con los valores por defecto
    public static function current(): self
    {
        return static::query()->first() ?? static::create([]);
    }
}
