<?php

return [
    // Folder dokumen profil di dalam container (di-mount dari docs/profil, hanya-baca).
    'profile_path' => env('PROFIL_PATH', '/profil'),

    // Zona waktu untuk tanggal surat dan waktu yang ditampilkan (data disimpan dalam UTC).
    'timezone' => 'Asia/Jakarta',

    // Penerima surat kalau isian penerima dikosongkan, per format surat.
    'default_recipient' => [
        'id' => 'Bapak/Ibu Pimpinan HRD',
        'en' => 'Hiring Team',
    ],
];
