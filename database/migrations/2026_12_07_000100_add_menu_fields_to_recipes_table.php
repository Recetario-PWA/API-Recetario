<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Campos para usar la tabla de recetas como platillos de un menú digital.
     */
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->decimal('price', 8, 2)->default(0)->after('image_path');
            $table->string('category', 50)->default('General')->after('price');
            $table->boolean('available')->default(true)->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn(['price', 'category', 'available']);
        });
    }
};
