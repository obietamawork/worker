<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->string('company', 150);
            $table->string('position', 150);
            $table->string('match_key')->index();
            $table->string('status');
            $table->string('source', 150)->nullable();
            $table->string('job_url', 2000)->nullable();
            $table->date('applied_on')->nullable();
            $table->text('notes')->nullable();
            $table->json('form_answers');
            $table->string('letter_format', 2)->nullable();
            $table->string('letter_filename', 200)->nullable();
            $table->text('letter_text')->nullable();
            $table->dateTime('letter_saved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
