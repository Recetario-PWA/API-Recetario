<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Las categorías pasan de ser un texto en recipes.category a una tabla propia,
     * para poder crearlas, ordenarlas y editarlas desde el panel.
     * Conserva los datos existentes.
     */
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('recipes', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable()->after('price');
            $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
        });

        // Migrar las categorías que ya estaban escritas en los platillos
        $now = now();
        $order = 0;
        foreach (DB::table('recipes')->select('category')->distinct()->orderBy('category')->pluck('category') as $name) {
            $id = DB::table('categories')->insertGetId([
                'name' => $name,
                'sort_order' => $order++,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('recipes')->where('category', $name)->update(['category_id' => $id]);
        }

        Schema::table('recipes', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }

    public function down(): void
    {
        Schema::table('recipes', function (Blueprint $table) {
            $table->string('category', 50)->default('General')->after('price');
        });

        DB::table('recipes')
            ->join('categories', 'categories.id', '=', 'recipes.category_id')
            ->update(['recipes.category' => DB::raw('categories.name')]);

        Schema::table('recipes', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropColumn('category_id');
        });

        Schema::dropIfExists('categories');
    }
};
