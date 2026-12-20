<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const PENDING = 'pending';
    public const CONFIRMED = 'confirmed';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::PENDING, self::CONFIRMED, self::COMPLETED, self::CANCELLED];

    protected $fillable = [
        'number',
        'tracking_token',
        'user_id',
        'customer_name',
        'type',
        'address',
        'table_number',
        'notes',
        'subtotal',
        'discount',
        'delivery_fee',
        'total',
        'coupon_id',
        'coupon_code',
        'status',
    ];

    // El código de seguimiento solo lo recibe quien hizo el pedido; no sale en las listas del panel
    protected $hidden = ['tracking_token'];

    protected $casts = [
        'subtotal' => 'float',
        'discount' => 'float',
        'delivery_fee' => 'float',
        'total' => 'float',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
