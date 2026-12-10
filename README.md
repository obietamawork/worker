# Asisten Lamaran

Aplikasi pribadi untuk membantu melamar kerja: membuat cover letter PDF dari dokumen profil dan menyediakan bank jawaban siap salin untuk mengisi form di situs karier, serta mencatat setiap lamaran beserta riwayat statusnya. Pencarian dan penilaian lowongan menyusul. Aplikasi ini hanya berjalan di laptop sendiri, tanpa login.

CV (dengan foto) dan Resume (tanpa foto) bisa diunduh dari Beranda dalam bahasa Indonesia dan Inggris, versi Teknologi atau Bisnis, langsung dari `CV.md` dan `Resume.md`.

**Stack:** PHP 8.4, Laravel 13, SQLite, Inertia + React + TypeScript, Tailwind CSS 4, Docker Compose.

## Data pribadi

Dokumen profil ada di `docs/profil/` (CV, cover letter, data pribadi). Seluruh folder `docs/` **tidak pernah masuk git** (lihat `.gitignore`). Folder `docs/profil/` dipasang ke container dalam mode hanya-baca di `/profil`.

## Dokumen profil

Aplikasi membaca file berikut di `docs/profil/`, dan semuanya wajib ada:

- `CoverLetter.md`: template surat Format A (Indonesia) dan Format B (Inggris), template versi teks A dan B untuk kolom isian di situs karier, paragraf peran R1-R4, dan kalimat motivasi M1-M7 (`### M1.` sampai `### M7.`, masing-masing dengan blok `**ID:**` dan `**EN:**`, tanpa isian `{...}`).
- `DataPribadi.md`: tempat/tanggal lahir, alamat, NIK (opsional), dan daftar dokumen lampiran.
- `BankJawaban.md`: isian bank jawaban, dengan format:
  - `## Kategori` dan `### Entri` (opsional) untuk mengelompokkan isian;
  - tabel `| Isian | ID | EN |` untuk isian pendek, satu isian per baris;
  - `#### Label (ID)` dan `#### Label (EN)` untuk teks panjang, boleh diberi batas karakter, misalnya `[maks 300]`;
  - `[ISI SENDIRI: petunjuk]` sebagai seluruh isi untuk isian yang belum diisi;
  - baris `> ...` adalah catatan dan diabaikan.
- `CV.md` (bahasa Indonesia) dan `Resume.md` (bahasa Inggris): isi CV dan Resume, dengan format:
  - baris pertama `# CV - Nama` atau `# Resume - Nama`, lalu baris judul tebal `**...**` dan baris kontak yang dipisah ` | `;
  - `## Bagian` berisi `### Peran, Organisasi | tanggal`, paragraf, dan butir `- ...`;
  - bagian terakhir harus `## Versi Bisnis`, berisi `### Judul`, `### Profil`, dan `### Urutan bagian` (daftar semua judul bagian dalam urutan versi Bisnis).
- `foto_3x4.jpg`: foto untuk CV, JPEG atau PNG, maksimal 2 MB.

Setelah mengubah salah satunya, buka **Pengaturan → Impor ulang dokumen**, atau jalankan `docker compose exec app php artisan profil:impor`. Kalau ada yang salah, impor dibatalkan dan semua masalahnya disebutkan beserta nomor barisnya; data lama tetap dipakai. Impor juga menghitung jumlah halaman CV dan Resume; dokumen yang lebih dari 2 halaman disebutkan sebagai peringatan, tetapi impornya tetap berhasil. Contoh dokumen fiktif ada di `web/tests/Fixtures/profil/`.

## Penyiapan pertama

Hanya butuh Docker. Jalankan dari folder ini:

```bash
docker compose build app
docker compose run --rm app composer install
cp web/.env.example web/.env
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate --force
docker compose run --rm node install
docker compose run --rm node run build
```

Port bawaan `47821`. Untuk menggantinya, salin `.env.example` di root menjadi `.env`, lalu ubah `APP_PORT`.

## Pemakaian harian

```bash
docker compose up -d
```

Buka http://127.0.0.1:47821. Aplikasi hanya bisa dibuka dari laptop ini, karena port diikat ke `127.0.0.1` dan `[::1]`.

Perintah di atas juga menyalakan container `worker`, yang menjalankan pencarian lowongan (cek perusahaan pantauan dan mode AI) di belakang layar. Kalau halaman Lowongan menulis "Menunggu worker", jalankan `docker compose up -d worker`.

Setelah mengubah kode PHP, view, atau `web/.env`, jalankan `docker compose restart app worker`. Setelah mengubah kode React, jalankan `docker compose run --rm node run build`.

## Test

```bash
docker compose run --rm app php artisan test
```
