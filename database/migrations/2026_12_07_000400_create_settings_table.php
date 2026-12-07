<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Configuración del negocio (una sola fila). La empresa decide, desde su panel,
     * cómo recibe pedidos: por WhatsApp, para recoger, a domicilio o en mesa (QR).
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('business_name', 80)->default('Mi restaurante');
            $table->string('whatsapp_number', 20)->nullable();
            $table->boolean('ordering_enabled')->default(true);
            $table->boolean('pickup_enabled')->default(true);
            $table->boolean('delivery_enabled')->default(false);
            $table->decimal('delivery_fee', 8, 2)->default(0);
            $table->boolean('dine_in_enabled')->default(false);
            $table->unsignedSmallInteger('tables_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
