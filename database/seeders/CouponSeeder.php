<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Cupones de muestra. Se puede correr varias veces: actualiza por código sin duplicar.
class CouponSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $coupons = [
            // Código público (para promos en redes): no requiere cuenta
            [
                'code' => 'BIENVENIDO10',
                'description' => '10% de descuento en tu pedido',
                'type' => 'percent', 'value' => 10, 'min_order' => 0,
                'max_uses' => null, 'max_uses_per_user' => 1,
                'requires_account' => false,
            ],
            // Beneficios para quien tiene cuenta: aparecen en "Mis cupones"
            [
                'code' => 'CUENTA15',
                'description' => '15% de descuento en pedidos desde $200',
                'type' => 'percent', 'value' => 15, 'min_order' => 200,
                'max_uses' => null, 'max_uses_per_user' => 2,
                'requires_account' => true,
            ],
            [
                'code' => 'POSTRE30',
                'description' => '$30 de descuento en pedidos desde $150',
                'type' => 'fixed', 'value' => 30, 'min_order' => 150,
                'max_uses' => null, 'max_uses_per_user' => 1,
                'requires_account' => true,
            ],
        ];

        foreach ($coupons as $coupon) {
            DB::table('coupons')->updateOrInsert(
                ['code' => $coupon['code']],
                $coupon + ['active' => true, 'created_at' => $now, 'updated_at' => $now]
            );
        }
    }
}
