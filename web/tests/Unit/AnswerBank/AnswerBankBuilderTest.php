<?php

namespace Tests\Unit\AnswerBank;

use App\AnswerBank\AnswerBankBuilder;
use App\Profile\Profile;
use App\Profile\ProfileImporter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

/**
 * Memakai Tests\TestCase karena builder memakai locale Carbon dan profil dibaca lewat container.
 */
class AnswerBankBuilderTest extends TestCase
{
    use ReadsProfileFixtures;

    private Profile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = app(ProfileImporter::class)->read($this->fixtureDir());
    }

    public function test_tanpa_bank_jawaban_menghasilkan_null(): void
    {
        $data = $this->profile->toArray();
        $data['bank_jawaban'] = null;

        $this->assertNull((new AnswerBankBuilder)->build(Profile::fromArray($data), CarbonImmutable::parse('2025-12-10')));
    }

    public function test_data_pribadi_ditambahkan_ke_data_diri(): void
    {
        $bank = (new AnswerBankBuilder)->build($this->profile, CarbonImmutable::parse('2025-12-10'));
        $items = collect($bank[0]['groups'][0]['items']);

        $this->assertSame(
            ['Nama lengkap', 'Nomor HP', 'Email', 'LinkedIn', 'Program studi', 'IPK', 'Tahun lulus', 'Tempat lahir', 'Tanggal lahir', 'Tanggal lahir (DD/MM/YYYY)', 'Usia (tahun)', 'Tempat, tanggal lahir', 'Alamat lengkap'],
            $items->pluck('label')->all(),
        );
        $this->assertSame('Klaten', $items->firstWhere('label', 'Tempat lahir')['id']);
        $this->assertSame(['5 Maret 2002', '5 March 2002'], [$items->firstWhere('label', 'Tanggal lahir')['id'], $items->firstWhere('label', 'Tanggal lahir')['en']]);
        $this->assertSame('05/03/2002', $items->firstWhere('label', 'Tanggal lahir (DD/MM/YYYY)')['id']);
        $this->assertSame('23', $items->firstWhere('label', 'Usia (tahun)')['id']);
        $this->assertSame('Jl. Contoh No. 1, Klaten 57400', $items->firstWhere('label', 'Alamat lengkap')['id']);
    }

    public function test_usia_dihitung_tepat_di_hari_ulang_tahun(): void
    {
        $age = fn (string $today) => collect((new AnswerBankBuilder)->build($this->profile, CarbonImmutable::parse($today))[0]['groups'][0]['items'])
            ->firstWhere('label', 'Usia (tahun)')['id'];

        $this->assertSame('23', $age('2026-03-04'));
        $this->assertSame('24', $age('2026-03-05'));
    }

    public function test_nik_tampil_hanya_kalau_ada(): void
    {
        $data = $this->profile->toArray();
        $data['data_pribadi']['nik'] = '1234567890123456';
        $items = collect((new AnswerBankBuilder)->build(Profile::fromArray($data), CarbonImmutable::parse('2025-12-10'))[0]['groups'][0]['items']);

        $this->assertSame('1234567890123456', $items->last()['id']);
        $this->assertSame('NIK', $items->last()['label']);
    }

    public function test_kategori_data_diri_dibuat_kalau_tidak_ada(): void
    {
        $data = $this->profile->toArray();
        array_shift($data['bank_jawaban']);
        $bank = (new AnswerBankBuilder)->build(Profile::fromArray($data), CarbonImmutable::parse('2025-12-10'));

        $this->assertSame(['Data diri', 'Pengalaman', 'Pertanyaan umum', 'Dokumen lampiran'], array_column($bank, 'name'));
        $this->assertSame('Tempat lahir', $bank[0]['groups'][0]['items'][0]['label']);
    }

    public function test_status_dokumen_lampiran(): void
    {
        $skck = fn (string $today) => collect(last((new AnswerBankBuilder)->build($this->profile, CarbonImmutable::parse($today)))['groups'][0]['items'])
            ->firstWhere('label', 'SKCK');

        $this->assertSame(['Berlaku sampai 1 Januari 2026 · sisa 214 hari', 'normal'], array_values(Arr::only($skck('2025-06-01'), ['note', 'tone'])));
        $this->assertSame(['Berlaku sampai 1 Januari 2026 · sisa 22 hari', 'warning'], array_values(Arr::only($skck('2025-12-10'), ['note', 'tone'])));
        $this->assertSame(['Berlaku sampai hari ini', 'warning'], array_values(Arr::only($skck('2026-01-01'), ['note', 'tone'])));
        $this->assertSame(['Kedaluwarsa sejak 1 Januari 2026', 'danger'], array_values(Arr::only($skck('2026-01-02'), ['note', 'tone'])));

        $docs = collect(last((new AnswerBankBuilder)->build($this->profile, CarbonImmutable::parse('2025-12-10')))['groups'][0]['items']);
        $this->assertSame(['Belum ada', 'muted'], [$docs->firstWhere('label', 'Ijazah S1')['note'], $docs->firstWhere('label', 'Ijazah S1')['tone']]);
        $this->assertSame(['Ada', 'normal'], [$docs->firstWhere('label', 'CV')['note'], $docs->firstWhere('label', 'CV')['tone']]);
    }

    public function test_slug_unik_dan_kunci_unik(): void
    {
        $data = $this->profile->toArray();
        $data['bank_jawaban'][] = ['name' => 'Pengalaman', 'groups' => []];
        $bank = (new AnswerBankBuilder)->build(Profile::fromArray($data), CarbonImmutable::parse('2025-12-10'));

        $this->assertSame(['data-diri', 'pengalaman', 'pertanyaan-umum', 'pengalaman-2', 'dokumen-lampiran'], array_column($bank, 'slug'));
        $keys = collect($bank)->flatMap(fn ($c) => collect($c['groups'])->flatMap(fn ($g) => array_column($g['items'], 'key')));
        $this->assertSame($keys->count(), $keys->unique()->count());
    }
}
