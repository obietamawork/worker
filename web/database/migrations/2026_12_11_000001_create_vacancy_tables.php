<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lowongan yang dikumpulkan otomatis (rancangan Plan 4). Nama tabel `vacancies`, karena `jobs` dipakai antrean Laravel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watched_pages', function (Blueprint $table) {
            $table->id();
            $table->string('url')->unique();
            $table->string('company')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('last_checked_at')->nullable();
            $table->string('last_result')->nullable();
            $table->timestamps();
        });

        Schema::create('vacancies', function (Blueprint $table) {
            $table->id();
            $table->string('url')->unique();
            $table->string('domain');
            $table->string('source', 10);
            $table->foreignId('watched_page_id')->nullable()->constrained()->nullOnDelete();
            $table->string('company')->nullable();
            $table->string('position')->nullable();
            $table->string('title')->nullable();
            $table->string('location')->nullable();
            $table->string('employment_type')->nullable();
            $table->string('salary')->nullable();
            $table->date('deadline')->nullable();
            $table->date('posted_on')->nullable();
            $table->text('ad_text')->nullable();
            $table->text('snippet')->nullable();
            $table->json('facts')->nullable();
            $table->string('read_status', 10);
            $table->string('read_error')->nullable();
            // Lowongan tidak pernah dihapus, hanya disembunyikan disertai alasan (rancangan induk 2).
            $table->string('hidden_reason')->nullable();
            $table->dateTime('hidden_at')->nullable();
            $table->timestamps();
        });

        Schema::create('skipped_urls', function (Blueprint $table) {
            $table->id();
            $table->string('url')->unique();
            $table->string('reason');
            $table->timestamps();
        });

        Schema::create('search_keywords', function (Blueprint $table) {
            $table->id();
            $table->string('query')->unique();
            $table->boolean('active')->default(true);
            $table->dateTime('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('vacancy_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('status', 10);
            $table->json('summary')->nullable();
            $table->string('message')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vacancy_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('query');
            $table->string('engine', 20);
            $table->string('model', 100);
            $table->double('cost')->default(0);
            $table->unsignedInteger('searches')->default(0);
            $table->unsignedInteger('results')->default(0);
            $table->string('status', 10);
            $table->string('error')->nullable();
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('ai_calls');
        Schema::dropIfExists('vacancy_runs');
        Schema::dropIfExists('search_keywords');
        Schema::dropIfExists('skipped_urls');
        Schema::dropIfExists('vacancies');
        Schema::dropIfExists('watched_pages');
    }
};
