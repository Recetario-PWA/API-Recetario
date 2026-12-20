<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function getConnection(): ?string
    {
        return config('tenancy.central_connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('platform_settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->string('value', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('platform_settings');
    }
};
