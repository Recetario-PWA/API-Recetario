<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un pago anual registrado a mano por el super admin. Vive en la base central. */
class TenantPayment extends Model
{
    protected $fillable = ['tenant_id', 'amount', 'method', 'note', 'paid_at', 'period_start', 'period_end'];

    protected $casts = [
        'amount' => 'float',
        'paid_at' => 'date:Y-m-d',
        'period_start' => 'date:Y-m-d',
        'period_end' => 'date:Y-m-d',
    ];

    public function getConnectionName(): ?string
    {
        return config('tenancy.central_connection');
    }
}
