<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil analisis AI per lowongan (rancangan Plan 5 4.1). Satu baris per lowongan; analisis ulang menimpanya.
 * Biaya setiap panggilan juga dicatat di ai_calls dengan engine 'analisis'.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vacancy_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vacancy_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 10);
            $table->string('model', 100);
            $table->double('cost')->default(0);
            $table->json('result')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vacancy_analyses');
    }
};
