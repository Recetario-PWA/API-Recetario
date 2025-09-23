<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'ingredients',
        'instructions',
        'image_path',
        'prep_time',
        'servings',
        'user_id'   
    ];

    public function user(): BelongsTo
    {
       return $this->belongsTo(User::class, 'user_id', 'id');
    }
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }
}
