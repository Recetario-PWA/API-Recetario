<?php

namespace App\Http\Controllers\central;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\Tenant;
use App\Models\TenantPayment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Cobro de la suscripción anual. Los pagos se registran a mano (transferencia, efectivo...):
 * cada pago agrega un año de servicio contado a partir de la fecha más tardía entre hoy, el fin de la
 * prueba y el vencimiento anterior (así nunca se pierde tiempo pagado por adelantado).
 */
class CentralBillingController extends Controller
{
    public function summary(): JsonResponse
    {
        $tenants = Tenant::all();
        $counts = ['trial' => 0, 'active' => 0, 'expired' => 0];
        $soon = 0;
        foreach ($tenants as $t) {
            $counts[$t->subscriptionStatus()]++;
            $left = $t->daysLeft();
            if ($t->subscriptionStatus() !== Tenant::EXPIRED && $left !== null && $left <= 30) {
                $soon++;
            }
        }

        $payments = TenantPayment::query();
        $year = (clone $payments)->whereBetween('paid_at', [today()->startOfYear()->toDateString(), today()->endOfYear()->toDateString()])->sum('amount');
        $month = (clone $payments)->whereBetween('paid_at', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()])->sum('amount');

        return $this->ok('Resumen.', [
            'total' => $tenants->count(),
            'trial' => $counts['trial'],
            'active' => $counts['active'],
            'expired' => $counts['expired'],
            'expiring_soon' => $soon,
            'revenue_year' => (float) $year,
            'revenue_month' => (float) $month,
            'base_price' => PlatformSetting::billing()['price'],
            'period' => PlatformSetting::billing()['period'],
            'trial_length' => PlatformSetting::billing()['trial_length'],
            'trial_unit' => PlatformSetting::billing()['trial_unit'],
            'signup_enabled' => PlatformSetting::billing()['signup_enabled'],
            'grace_days' => (int) config('tenancy.billing.grace_days'),
            'enforced' => (bool) config('tenancy.billing.enforce'),
        ]);
    }

    /** Ajustes globales: precio, cobro anual o mensual y meses de prueba. */
    public function updateSettings(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'price' => 'required|numeric|min:0|max:99999',
            'period' => 'required|in:year,month',
            'trial_length' => 'required|integer|min:0|max:520',
            'trial_unit' => 'required|in:week,month,year',
            'signup_enabled' => 'sometimes|boolean',
        ], [
            'price.required' => 'Escribe el precio.',
            'price.numeric' => 'El precio debe ser un número.',
            'period.in' => 'Elige si el cobro es anual o mensual.',
            'trial_length.required' => 'Escribe la duración de la prueba (0 para no dar prueba).',
            'trial_length.integer' => 'La duración de la prueba debe ser un número entero.',
            'trial_unit.in' => 'Elige si la prueba se mide en semanas, meses o años.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        PlatformSetting::saveBilling((float) $request->price, $request->period, (int) $request->trial_length, $request->trial_unit, $request->boolean('signup_enabled', PlatformSetting::billing()['signup_enabled']));

        // Los negocios que aún no han pagado nada se ajustan a la nueva prueba: alta + meses de prueba.
        // Los que ya pagaron conservan sus fechas.
        foreach (Tenant::whereNull('paid_until')->get() as $tenant) {
            if ($tenant->payments()->exists()) {
                continue;
            }
            $tenant->update(['trial_ends_at' => PlatformSetting::trialEnd(Carbon::parse($tenant->created_at))->toDateString()]);
        }

        return $this->summary();
    }

    public function payments(int $id): JsonResponse
    {
        $tenant = Tenant::find($id);
        if (!$tenant) {
            return $this->fail('Negocio no encontrado.', 404);
        }

        return $this->ok('Pagos.', $tenant->payments()->get());
    }

    public function addPayment(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::find($id);
        if (!$tenant) {
            return $this->fail('Negocio no encontrado.', 404);
        }

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0|max:99999',
            'method' => 'required|string|in:transferencia,efectivo,tarjeta,otro',
            'note' => 'sometimes|nullable|string|max:255',
            'paid_at' => 'sometimes|nullable|date_format:Y-m-d',
        ], [
            'amount.required' => 'Escribe el monto cobrado.',
            'amount.numeric' => 'El monto debe ser un número.',
            'method.required' => 'Elige cómo pagó.',
            'method.in' => 'La forma de pago no es válida.',
            'paid_at.date_format' => 'La fecha del pago no es válida.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $payment = DB::connection(config('tenancy.central_connection'))->transaction(function () use ($tenant, $request) {
            $start = collect([today(), $tenant->trial_ends_at, $tenant->paid_until])
                ->filter()
                ->map(fn ($d) => Carbon::instance($d)->startOfDay())
                ->max();
            // El año empieza al día siguiente del último día con servicio
            $start = $start->isSameDay(today()) && !$tenant->paid_until && !$tenant->trial_ends_at ? today() : $start->copy()->addDay();
            $end = (PlatformSetting::billing()['period'] === 'month' ? $start->copy()->addMonthNoOverflow() : $start->copy()->addYear())->subDay();

            $payment = $tenant->payments()->create([
                'amount' => $request->amount,
                'method' => $request->method,
                'note' => $request->note ?: null,
                'paid_at' => $request->paid_at ?: today()->toDateString(),
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
            ]);
            $tenant->update(['paid_until' => $end->toDateString()]);

            return $payment;
        });

        return $this->ok('Pago registrado.', [
            'payment' => $payment,
            'tenant' => CentralTenantController::present($tenant->fresh()),
        ], 201);
    }

    /** Borra un pago registrado por error y recalcula hasta cuándo está pagado el negocio. */
    public function deletePayment(int $id, int $paymentId): JsonResponse
    {
        $tenant = Tenant::find($id);
        $payment = $tenant?->payments()->where('id', $paymentId)->first();
        if (!$tenant || !$payment) {
            return $this->fail('Pago no encontrado.', 404);
        }

        $payment->delete();
        $latest = $tenant->payments()->max('period_end');
        $tenant->update(['paid_until' => $latest]);

        return $this->ok('Pago eliminado.', CentralTenantController::present($tenant->fresh()));
    }

    private function ok(string $msg, $data = null, int $status = 200): JsonResponse
    {
        return response()->json(['result' => true, 'msg' => $msg, 'data' => $data], $status);
    }

    private function fail(string $msg, int $status, $data = null): JsonResponse
    {
        return response()->json(['result' => false, 'msg' => $msg, 'data' => $data], $status);
    }
}
