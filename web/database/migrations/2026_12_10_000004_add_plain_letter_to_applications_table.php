<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            // Versi teks untuk kolom isian di situs karier, terpisah dari surat PDF supaya keduanya tidak saling menimpa.
            $table->string('plain_letter_format', 2)->nullable();
            $table->text('plain_letter_text')->nullable();
            $table->dateTime('plain_letter_saved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['plain_letter_format', 'plain_letter_text', 'plain_letter_saved_at']);
        });
    }
};
