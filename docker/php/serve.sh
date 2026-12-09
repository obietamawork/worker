#!/bin/sh
# Server web aplikasi di dalam Docker.
#
# Kode di-mount dari laptop. Di Windows, mount itu (9p) lambat: setiap cek file butuh sekitar 4 ms,
# dan satu halaman Laravel menyentuh ratusan file. Supaya halaman tetap cepat, server ini:
#   1. memakai OPcache tanpa cek ulang stempel waktu file (opcache.validate_timestamps=0);
#   2. membaca konfigurasi dari cache di folder Linux (/tmp), dibuat sekali saat server start;
#   3. menyimpan view hasil kompilasi di folder Linux (/tmp), dikosongkan setiap start;
#   4. menjalankan beberapa proses sekaligus (PHP_CLI_SERVER_WORKERS), jadi HTML, CSS, dan JS
#      dilayani bersamaan. `php artisan serve` mengabaikan pengaturan ini kalau ada file .env.
#
# Akibatnya: setelah mengubah kode PHP, view, atau .env, jalankan `docker compose restart app`.
# Semua pengaturan di atas hanya berlaku untuk proses server ini. Perintah lain (tes, artisan)
# tetap membaca konfigurasi dan file terbaru, jadi tes tidak pernah memakai cache ini.
set -e

export APP_CONFIG_CACHE=/tmp/laravel-config.php
export VIEW_COMPILED_PATH=/tmp/laravel-views
export VIEW_CHECK_CACHE_TIMESTAMPS=false

rm -rf "$VIEW_COMPILED_PATH"
mkdir -p "$VIEW_COMPILED_PATH"
php artisan config:cache

# server.php milik Laravel memakai folder kerja sebagai folder public.
cd public
exec php \
    -d opcache.validate_timestamps=0 \
    -d realpath_cache_ttl=3600 \
    -S 0.0.0.0:8000 \
    ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
