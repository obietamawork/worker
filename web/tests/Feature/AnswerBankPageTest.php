<?php

namespace Tests\Feature;

use App\Models\ProfileSnapshot;
use App\Profile\ProfileImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class AnswerBankPageTest extends TestCase
{
    use ReadsProfileFixtures;
    use RefreshDatabase;

    public function test_belum_diimpor_menampilkan_pesan(): void
    {
        $this->get('/bank-jawaban')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('AnswerBank/Index')
            ->where('importedAt', null)
            ->where('categories', null));
    }

    public function test_snapshot_lama_tanpa_bank_meminta_impor_ulang(): void
    {
        $data = app(ProfileImporter::class)->read($this->fixtureDir())->toArray();
        unset($data['bank_jawaban']);
        ProfileSnapshot::create(['data' => $data, 'imported_at' => now()]);

        $this->get('/bank-jawaban')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('categories', null)
            ->where('importedAt', fn ($v) => is_string($v)));
        $this->get('/cover-letter')->assertOk()->assertInertia(fn (Assert $p) => $p->where('profileReady', true));
    }

    public function test_menampilkan_kategori_setelah_impor(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);
        $this->post('/pengaturan/impor');

        $this->get('/bank-jawaban')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('categories', 4)
            ->where('categories.0.name', 'Data diri')
            ->where('categories.3.name', 'Dokumen lampiran')
            ->has('categories.0.groups.0.items.0', fn (Assert $item) => $item
                ->where('label', 'Nama lengkap')
                ->where('id', 'Budi Contoh')
                ->etc()));
    }
}
