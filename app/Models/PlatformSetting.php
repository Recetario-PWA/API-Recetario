<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Ajustes globales de la plataforma (base central): precio, periodo de cobro y duración de la prueba.
 * Lo guardado aquí manda sobre los valores por defecto de config/tenancy.php.
 */
class PlatformSetting extends Model
{
    public const UNITS = ['week', 'month', 'year'];

    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'key';
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    public function getConnectionName(): ?string
    {
        return config('tenancy.central_connection');
    }

    /** @return array{price: float, period: string, trial_length: int, trial_unit: string, signup_enabled: bool} */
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
            // Antes solo había "meses de prueba" (clave trial_months): se respeta si no hay duración nueva
            'trial_length' => (int) ($stored['trial_length'] ?? $stored['trial_months'] ?? config('tenancy.billing.trial_months')),
            'trial_unit' => in_array($stored['trial_unit'] ?? null, self::UNITS, true) ? $stored['trial_unit'] : 'month',
            // Registro público de negocios: abierto salvo que el super admin lo cierre
            'signup_enabled' => ($stored['signup_enabled'] ?? '1') === '1',
        ];
        app()->instance('platform.billing', $billing);

        return $billing;
    }

    public static function saveBilling(float $price, string $period, int $trialLength, string $trialUnit, bool $signupEnabled = true): void
    {
        foreach (['price' => $price, 'period' => $period, 'trial_length' => $trialLength, 'trial_unit' => $trialUnit, 'signup_enabled' => $signupEnabled ? '1' : '0'] as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }
        app()->forgetInstance('platform.billing');
    }

    /** Fecha en que termina una prueba que empieza en $from, con la duración global (o $length en la misma unidad). */
    public static function trialEnd(Carbon $from, ?int $length = null): Carbon
    {
        $b = self::billing();
        $n = $length ?? $b['trial_length'];
        $end = $from->copy()->startOfDay();

        return match ($b['trial_unit']) {
            'week' => $end->addWeeks($n),
            'year' => $end->addYearsNoOverflow($n),
            default => $end->addMonthsNoOverflow($n),
        };
    }
}
