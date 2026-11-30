<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('searches', function (Blueprint $table) {
            $table->id();
            $table->string('query', 100)->nullable();
            $table->string('name', 150);
            $table->string('region', 150)->nullable();
            $table->string('country', 150)->nullable();
            $table->decimal('latitude', 8, 4);
            $table->decimal('longitude', 8, 4);
            $table->decimal('temperature', 5, 1)->nullable();
            $table->string('units', 10);
            $table->string('condition', 50)->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('searches');
    }
};
