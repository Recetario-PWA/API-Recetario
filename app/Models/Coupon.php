<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    protected $fillable = [
        'code',
        'description',
        'type',
        'value',
        'min_order',
        'starts_at',
        'ends_at',
        'max_uses',
        'max_uses_per_user',
        'requires_account',
        'active',
    ];

    protected $casts = [
        'value' => 'float',
        'min_order' => 'float',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'max_uses' => 'integer',
        'max_uses_per_user' => 'integer',
        'requires_account' => 'boolean',
        'active' => 'boolean',
    ];

    // Los códigos siempre se guardan en mayúsculas y sin espacios
    protected static function booted(): void
    {
        static::saving(function (Coupon $coupon) {
            $coupon->code = strtoupper(trim($coupon->code));
        });
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    // Un pedido cancelado libera el uso del cupón
    public function usesCount(): int
    {
        return $this->orders()->where('status', '!=', Order::CANCELLED)->count();
    }

    public function usesBy(User $user): int
    {
        return $this->orders()->where('status', '!=', Order::CANCELLED)->where('user_id', $user->id)->count();
    }

    // Devuelve el motivo por el que NO se puede usar, o null si es válido
    public function problemFor(float $subtotal, ?User $user): ?string
    {
        if (!$this->active) {
            return 'Este cupón no está disponible.';
        }
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'Este cupón aún no está vigente.';
        }
        if ($this->ends_at && $this->ends_at->isPast()) {
            return 'Este cupón ya venció.';
        }
        if ($this->requires_account && $user === null) {
            return 'Inicia sesión para usar este cupón.';
        }
        if ($subtotal < $this->min_order) {
            return 'Este cupón requiere una compra mínima de $' . rtrim(rtrim(number_format($this->min_order, 2, '.', ''), '0'), '.') . '.';
        }
        if ($this->max_uses !== null && $this->usesCount() >= $this->max_uses) {
            return 'Este cupón ya se agotó.';
        }
        if ($user !== null && $this->max_uses_per_user !== null && $this->usesBy($user) >= $this->max_uses_per_user) {
            return 'Ya usaste este cupón el máximo de veces permitido.';
        }

        return null;
    }

    // Descuento en pesos para ese subtotal (nunca mayor al subtotal; el envío no se descuenta)
    public function discountFor(float $subtotal): float
    {
        $discount = $this->type === 'percent'
            ? $subtotal * ($this->value / 100)
            : $this->value;

        return round(min($discount, $subtotal), 2);
    }
}
