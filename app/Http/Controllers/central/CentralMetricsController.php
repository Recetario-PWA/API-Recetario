<?php

namespace App\Http\Controllers\central;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Tenancy\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Métricas de la plataforma para el super admin: ingresos, crecimiento y uso de cada negocio. */
class CentralMetricsController extends Controller
{
    private const DAYS = 30;

    public function __construct(private TenantManager $tenants)
    {
    }

    public function index(): JsonResponse
    {
        $all = Tenant::orderBy('name')->get();

        // Contar en cada base de negocio es lo más caro: se guarda 2 minutos
        $usage = Cache::remember('central_metrics_usage', 120, fn () => $this->usage($all));

        $billing = PlatformSetting::billing();
        $perMonth = $billing['period'] === 'month' ? 1 : 1 / 12;

        $paying = $all->filter(fn (Tenant $t) => $t->subscriptionStatus() === Tenant::ACTIVE);
        $mrr = $paying->sum(fn (Tenant $t) => $t->effectivePrice() * $perMonth);

        // Renovaciones que vienen en los próximos 30 días
        $renewals = $all->filter(function (Tenant $t) {
            $left = $t->daysLeft();
            return $t->subscriptionStatus() !== Tenant::EXPIRED && $left !== null && $left <= 30;
        });

        $withPayment = TenantPayment::query()->distinct()->count('tenant_id');

        $rows = $all->map(function (Tenant $t) use ($usage) {
            $u = $usage[$t->id] ?? ['recipes' => 0, 'orders' => 0, 'users' => 0, 'orders_30d' => 0, 'sales_30d' => 0, 'last_order_at' => null, 'error' => true];
            unset($u['daily']);
            return [
                'id' => $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'active' => $t->active,
                'status' => $t->subscriptionStatus(),
            ] + $u;
        })->values();

        // Ingresos por mes y altas por mes (últimos 12)
        $months = collect(range(11, 0))->map(fn ($i) => today()->startOfMonth()->subMonthsNoOverflow($i));
        $revenue = $months->map(fn ($m) => (float) TenantPayment::whereBetween('paid_at', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])->sum('amount'));
        $signups = $months->map(fn ($m) => Tenant::whereBetween('created_at', [$m->startOfDay(), $m->copy()->endOfMonth()->endOfDay()])->count());

        // Pedidos por día en toda la plataforma (últimos 30)
        $days = collect(range(self::DAYS - 1, 0))->map(fn ($i) => today()->subDays($i)->toDateString());
        $perDay = $days->map(fn ($d) => collect($usage)->sum(fn ($u) => $u['daily'][$d] ?? 0));

        return response()->json(['result' => true, 'msg' => 'Métricas.', 'data' => [
            'totals' => [
                'tenants' => $all->count(),
                'recipes' => $rows->sum('recipes'),
                'orders' => $rows->sum('orders'),
                'users' => $rows->sum('users'),
                'orders_30d' => $rows->sum('orders_30d'),
                'sales_30d' => (float) $rows->sum('sales_30d'),
                'inactive' => $rows->where('orders_30d', 0)->count(),
            ],
            'revenue' => [
                'mrr' => round($mrr, 2),
                'arr' => round($mrr * 12, 2),
                'renewals_count' => $renewals->count(),
                'renewals_amount' => round($renewals->sum(fn (Tenant $t) => $t->effectivePrice()), 2),
                'conversion' => $all->count() ? round($withPayment / $all->count() * 100) : 0,
            ],
            'months' => $months->map(fn ($m) => $m->format('Y-m'))->values(),
            'revenue_by_month' => $revenue->values(),
            'signups_by_month' => $signups->values(),
            'days' => $days->values(),
            'orders_by_day' => $perDay->values(),
            'tenants' => $rows,
        ]]);
    }

    /** @return array<int, array<string, mixed>> */
    private function usage($tenants): array
    {
        $since = today()->subDays(self::DAYS - 1)->startOfDay();
        $out = [];

        foreach ($tenants as $tenant) {
            try {
                $out[$tenant->id] = $this->tenants->run($tenant, function () use ($since) {
                    $daily = DB::table('orders')
                        ->where('status', '!=', 'cancelled')
                        ->where('created_at', '>=', $since)
                        ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
                        ->groupBy('d')
                        ->pluck('c', 'd')
                        ->map(fn ($c) => (int) $c)
                        ->all();
                    $recent = DB::table('orders')->where('status', '!=', 'cancelled')->where('created_at', '>=', $since);

                    return [
                        'recipes' => DB::table('recipes')->count(),
                        'orders' => DB::table('orders')->count(),
                        'users' => DB::table('users')->count(),
                        'orders_30d' => (clone $recent)->count(),
                        'sales_30d' => (float) (clone $recent)->sum('total'),
                        'last_order_at' => DB::table('orders')->max('created_at'),
                        'daily' => $daily,
                    ];
                });
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $out;
    }
}
