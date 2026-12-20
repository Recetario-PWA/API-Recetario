<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

// Se conserva el nombre "Recipe" por ahora: cada registro es un platillo del menú.
class Recipe extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'calories',
        'tags',
        'allergens',
        'ingredients',
        'instructions',
        'image_path',
        'price',
        'category_id',
        'available',
        'prep_time',
        'servings',
        'user_id'
    ];

    protected $casts = [
        'price' => 'float',
        'available' => 'boolean',
        'tags' => 'array',
        'allergens' => 'array',
    ];

    // La API expone `category` como el nombre (texto) y `category_id`; la relación no se serializa.
    protected $with = ['categoryModel'];
    protected $hidden = ['categoryModel'];
    protected $appends = ['category'];

    public function categoryModel(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    /**
     * Con varios negocios en un mismo despliegue el dominio de APP_URL no sirve (cada negocio tiene el suyo),
     * así que las fotos guardadas en este servidor se entregan con ruta relativa (/storage/...), que el navegador
     * resuelve contra el subdominio del propio negocio. Las URLs externas se dejan igual.
     */
    protected function imagePath(): Attribute
    {
        return Attribute::get(fn ($value) => self::relativeStorageUrl($value));
    }

    public static function relativeStorageUrl(?string $value): ?string
    {
        if (!$value || !config('tenancy.enabled')) {
            return $value;
        }
        $path = parse_url($value, PHP_URL_PATH);

        return is_string($path) && str_starts_with($path, '/storage/') ? $path : $value;
    }

    protected function category(): Attribute
    {
        return Attribute::get(fn () => $this->categoryModel?->name);
    }

    // Clientes que marcaron el platillo como favorito (sirve para medir qué tan popular es)
    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorite_recipes')->withTimestamps();
    }

    public function user(): BelongsTo
    {
       return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
