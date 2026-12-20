<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ajustes globales de la plataforma (base central): precio, periodo de cobro y meses de prueba.
 * Lo guardado aquí manda sobre los valores por defecto de config/tenancy.php.
 */
class PlatformSetting extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'key';
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    public function getConnectionName(): ?string
    {
        return config('tenancy.central_connection');
    }

    /** @return array{price: float, period: string, trial_months: int} */
    public static function billing(): array
    {
        // Una consulta por petición (el contenedor es nuevo en cada petición y en cada prueba)
        if (app()->bound('platform.billing')) {
            return app('platform.billing');
        }

        $stored = static::query()->pluck('value', 'key');
        $billing = [
            'price' => (float) ($stored['price'] ?? config('tenancy.billing.price')),
            'period' => in_array($stored['period'] ?? null, ['year', 'month'], true) ? $stored['period'] : 'year',
            'trial_months' => (int) ($stored['trial_months'] ?? config('tenancy.billing.trial_months')),
        ];
        app()->instance('platform.billing', $billing);

        return $billing;
    }

    public static function saveBilling(float $price, string $period, int $trialMonths): void
    {
        foreach (['price' => $price, 'period' => $period, 'trial_months' => $trialMonths] as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }
        app()->forgetInstance('platform.billing');
    }
}
