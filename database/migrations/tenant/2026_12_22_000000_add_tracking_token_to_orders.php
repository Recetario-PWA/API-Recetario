<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Código secreto por pedido: quien no tiene cuenta lo guarda en su dispositivo para ver el estado de su pedido.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('tracking_token', 40)->nullable()->unique()->after('number');
        });

        // Pedidos anteriores: también reciben su código
        foreach (DB::table('orders')->whereNull('tracking_token')->pluck('id') as $id) {
            DB::table('orders')->where('id', $id)->update(['tracking_token' => Str::random(40)]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('tracking_token');
        });
    }
};