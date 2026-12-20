<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Información que el cliente necesita para decidir qué pedir:
     * descripción, calorías, etiquetas de dieta y alérgenos.
     */
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->text('description')->nullable()->after('title');
            $table->unsignedSmallInteger('calories')->nullable()->after('prep_time');
            $table->json('tags')->nullable()->after('calories');
            $table->json('allergens')->nullable()->after('tags');
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn(['description', 'calories', 'tags', 'allergens']);
        });
    }
};
