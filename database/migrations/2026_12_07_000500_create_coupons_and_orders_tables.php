<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pedidos guardados (aunque se envíen por WhatsApp) y cupones de descuento.
     */
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('description', 150);
            $table->string('type', 10);                       // percent | fixed
            $table->decimal('value', 8, 2);                   // % o monto en pesos
            $table->decimal('min_order', 8, 2)->default(0);   // compra mínima
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();           // total entre todos los clientes
            $table->unsignedInteger('max_uses_per_user')->nullable();  // por cliente con cuenta
            $table->boolean('requires_account')->default(true);        // true = beneficio solo para cuentas
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 12)->nullable()->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('customer_name', 60);
            $table->string('type', 10);                       // pickup | delivery | dine_in
            $table->string('address', 200)->nullable();
            $table->unsignedSmallInteger('table_number')->nullable();
            $table->string('notes', 200)->nullable();
            $table->decimal('subtotal', 9, 2);
            $table->decimal('discount', 9, 2)->default(0);
            $table->decimal('delivery_fee', 8, 2)->default(0);
            $table->decimal('total', 9, 2);
            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->foreign('coupon_id')->references('id')->on('coupons')->nullOnDelete();
            $table->string('coupon_code', 30)->nullable();
            $table->string('status', 12)->default('pending'); // pending | confirmed | completed | cancelled
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('recipe_id')->nullable();
            $table->foreign('recipe_id')->references('id')->on('recipes')->nullOnDelete();
            $table->string('title', 100);                     // se guarda el nombre y precio del momento
            $table->decimal('price', 8, 2);
            $table->unsignedTinyInteger('quantity');
            $table->string('note', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('coupons');
    }
};
