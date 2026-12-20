<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Usuarios: `is_owner` (el dueño, que administra el equipo) y `must_change_password` (primer acceso).
     * Configuración: datos de contacto y presentación del negocio.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_owner')->default(false);
            $table->boolean('must_change_password')->default(false);
        });

        // El equipo no tiene por qué declarar un género: deja de ser obligatorio
        Schema::table('users', function (Blueprint $table) {
            $table->string('gender', 40)->nullable()->change();
        });

        // En negocios que ya existían, el dueño es el primer administrador
        $ownerId = DB::table('users')->where('rol_id', 1)->orderBy('id')->value('id');
        if ($ownerId) {
            DB::table('users')->where('id', $ownerId)->update(['is_owner' => true]);
        }

        Schema::table('settings', function (Blueprint $table) {
            $table->string('description', 300)->nullable();
            $table->string('address', 200)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('business_email', 120)->nullable();
            $table->string('schedule', 300)->nullable();
            $table->string('instagram', 80)->nullable();
            $table->string('facebook', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_owner', 'must_change_password']);
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['description', 'address', 'phone', 'business_email', 'schedule', 'instagram', 'facebook']);
        });
    }
};
