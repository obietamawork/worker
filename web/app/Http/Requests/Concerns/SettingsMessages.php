<?php

namespace App\Http\Requests\Concerns;

/** Pesan validasi berbahasa Indonesia untuk form di halaman Pengaturan. */
trait SettingsMessages
{
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'string' => ':Attribute harus berupa teks.',
            'max' => ':Attribute maksimal :max karakter.',
            'integer' => ':Attribute harus berupa angka bulat.',
            'between' => ':Attribute harus antara :min dan :max.',
            'boolean' => ':Attribute tidak valid.',
            'in' => ':Attribute tidak dikenal.',
            'regex' => 'Format :attribute tidak valid.',
            // Kunci "url.url", bukan "url": pesan berkunci nama field berlaku untuk semua aturan field itu
            // dan akan menimpa pesan daftar blokir dan duplikat.
            'url.url' => 'Link halaman karier harus berupa URL yang valid.',
            'starts_with' => ':Attribute harus diawali http:// atau https://.',
            'unique' => ':Attribute ini sudah ada.',
        ];
    }

    public function attributes(): array
    {
        return [
            'enabled' => 'mode AI',
            'model' => 'model',
            'engine' => 'mesin pencari',
            'per_run' => 'batas per proses',
            'per_day' => 'batas per hari',
            'blocked_domains' => 'daftar blokir',
            'analysis_model' => 'model analisis',
            'analysis_per_run' => 'batas analisis per proses',
            'analysis_per_day' => 'batas analisis per hari',
            'query' => 'kata kunci',
            'active' => 'status aktif',
            'url' => 'link halaman karier',
            'company' => 'nama perusahaan',
        ];
    }
}
