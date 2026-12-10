<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profile_snapshots', function (Blueprint $table) {
            // Jumlah halaman CV/Resume per kombinasi, misalnya {"cv.id.teknologi": 2}; dihitung setelah impor.
            $table->json('cv_pages')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('profile_snapshots', function (Blueprint $table) {
            $table->dropColumn('cv_pages');
        });
    }
};
