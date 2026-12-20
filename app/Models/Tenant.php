<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un negocio. Vive en la base CENTRAL; sus datos (recetas, pedidos, usuarios...) viven en su propia base.
 *
 * Suscripción (un solo plan, sin límites): prueba gratis y luego un pago anual.
 *   en prueba -> activo (pagado) -> vencido
 */
class Tenant extends Model
{
    public const TRIAL = 'trial';
    public const ACTIVE = 'active';
    public const EXPIRED = 'expired';

    protected $fillable = ['slug', 'name', 'database', 'active', 'trial_ends_at', 'paid_until', 'price', 'notes'];

    protected $casts = [
        'active' => 'boolean',
        'trial_ends_at' => 'date:Y-m-d',
        'paid_until' => 'date:Y-m-d',
        'price' => 'float',
    ];

    public function getConnectionName(): ?string
    {
        return config('tenancy.central_connection');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(TenantPayment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }

    /** Último día con servicio: lo más tardío entre el fin de la prueba y el pago. */
    public function endsAt(): ?Carbon
    {
        $dates = array_filter([$this->trial_ends_at, $this->paid_until]);

        return $dates ? Carbon::instance(max($dates)) : null;
    }

    public function subscriptionStatus(): string
    {
        $today = today();
        if ($this->paid_until && $this->paid_until->gte($today)) {
            return self::ACTIVE;
        }
        if ($this->trial_ends_at && $this->trial_ends_at->gte($today)) {
            return self::TRIAL;
        }

        return self::EXPIRED;
    }

    /** Días que faltan para terminar (negativo = ya venció). Null si no tiene fecha. */
    public function daysLeft(): ?int
    {
        $end = $this->endsAt();

        return $end ? (int) today()->diffInDays($end->startOfDay(), false) : null;
    }

    /** ¿Venció hace más días que el periodo de gracia? */
    public function pastGrace(): bool
    {
        $left = $this->daysLeft();

        return $left !== null && $left < -((int) config('tenancy.billing.grace_days'));
    }

    public function effectivePrice(): float
    {
        return (float) ($this->price ?? PlatformSetting::billing()['price']);
    }
}
