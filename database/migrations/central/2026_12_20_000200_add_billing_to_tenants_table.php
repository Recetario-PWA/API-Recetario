<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Suscripción de cada negocio: fin de la prueba gratis, hasta cuándo está pagado, precio pactado y notas.
     * Más el historial de pagos (se registran a mano desde el panel del super admin).
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->date('trial_ends_at')->nullable();
            $table->date('paid_until')->nullable();
            $table->decimal('price', 8, 2)->nullable(); // null = precio base de la plataforma
            $table->text('notes')->nullable();
        });

        Schema::create('tenant_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->decimal('amount', 8, 2);
            $table->string('method', 30);
            $table->string('note')->nullable();
            $table->date('paid_at');
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamps();
        });

        // Los negocios que ya existían reciben la prueba completa a partir de hoy
        $months = (int) config('tenancy.billing.trial_months', 3);
        DB::table('tenants')->whereNull('trial_ends_at')->update(['trial_ends_at' => now()->addMonths($months)->toDateString()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_payments');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['trial_ends_at', 'paid_until', 'price', 'notes']);
        });
    }
};
