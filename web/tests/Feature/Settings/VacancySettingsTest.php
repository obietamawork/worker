<?php

namespace Tests\Feature\Settings;

use App\Models\SearchKeyword;
use App\Models\Vacancy;
use App\Models\WatchedPage;
use App\Settings\AiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VacancySettingsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function aiForm(array $overrides = []): array
    {
        return array_merge([
            'enabled' => true,
            'model' => 'mistralai/mistral-nemo',
            'engine' => 'exa',
            'per_run' => 5,
            'per_day' => 20,
            'blocked_domains' => "LinkedIn.com\nwww.Glints.com\n\n",
        ], $overrides);
    }

    public function test_simpan_mode_ai(): void
    {
        $this->put('/pengaturan/ai', $this->aiForm())->assertRedirect()->assertSessionHasNoErrors();

        $settings = AiSettings::load();
        $this->assertTrue($settings->enabled);
        $this->assertSame('mistralai/mistral-nemo', $settings->model);
        $this->assertSame('exa', $settings->engine);
        $this->assertSame([5, 20], [$settings->perRun, $settings->perDay]);
        $this->assertSame(['linkedin.com', 'glints.com'], $settings->blockedDomains);

        $this->get('/pengaturan')->assertInertia(fn (Assert $p) => $p
            ->where('ai.enabled', true)
            ->where('ai.engine', 'exa')
            ->where('ai.blocked_domains', "linkedin.com\nglints.com")
            ->has('ai.engines', 3)
            ->where('ai.cost', ['today' => 0, 'month' => 0]));
    }

    public function test_simpan_pengaturan_analisis(): void
    {
        $this->put('/pengaturan/ai', $this->aiForm([
            'analysis_model' => 'openai/gpt-4.1-nano',
            'analysis_per_run' => 7,
            'analysis_per_day' => 50,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $settings = AiSettings::load();
        $this->assertSame('openai/gpt-4.1-nano', $settings->analysisModel);
        $this->assertSame([7, 50], [$settings->analysisPerRun, $settings->analysisPerDay]);

        $this->get('/pengaturan')->assertInertia(fn (Assert $p) => $p
            ->where('ai.analysis_model', 'openai/gpt-4.1-nano')
            ->where('ai.analysis_per_run', 7)
            ->where('ai.analysis_per_day', 50));
    }

    public function test_batas_analisis_tidak_valid(): void
    {
        $this->put('/pengaturan/ai', $this->aiForm([
            'analysis_model' => 'bukan model',
            'analysis_per_run' => 0,
            'analysis_per_day' => 301,
        ]))->assertSessionHasErrors([
            'analysis_model' => 'Format model analisis tidak valid.',
            'analysis_per_run' => 'Batas analisis per proses harus antara 1 dan 50.',
            'analysis_per_day' => 'Batas analisis per hari harus antara 1 dan 300.',
        ]);
    }

    public function test_tanpa_isian_daftar_blokir_daftar_lama_tetap(): void
    {
        $form = $this->aiForm();
        unset($form['blocked_domains']);

        $this->put('/pengaturan/ai', $form)->assertSessionHasNoErrors();

        $this->assertSame(AiSettings::DEFAULT_BLOCKED, AiSettings::load()->blockedDomains);
    }

    public function test_domain_blokir_tidak_valid(): void
    {
        $this->put('/pengaturan/ai', $this->aiForm(['blocked_domains' => "linkedin.com\nbukan domain"]))
            ->assertSessionHasErrors(['blocked_domains' => 'Baris "bukan domain" bukan nama domain.']);
    }

    public function test_mesin_dan_batas_tidak_valid(): void
    {
        $this->put('/pengaturan/ai', $this->aiForm(['engine' => 'google']))->assertSessionHasErrors('engine');
        $this->put('/pengaturan/ai', $this->aiForm(['per_run' => 31, 'per_day' => 0]))->assertSessionHasErrors(['per_run', 'per_day']);
        $this->put('/pengaturan/ai', $this->aiForm(['model' => 'bukan model']))->assertSessionHasErrors('model');
    }

    public function test_kunci_api_tidak_pernah_dikirim(): void
    {
        config(['services.openrouter.key' => 'rahasia-123']);

        $response = $this->get('/pengaturan');

        $response->assertOk()->assertInertia(fn (Assert $p) => $p->where('ai.key_present', true));
        $this->assertStringNotContainsString('rahasia-123', $response->getContent());
    }

    public function test_kata_kunci_tambah_ubah_hapus(): void
    {
        $this->post('/pengaturan/kata-kunci', ['query' => 'lowongan data analyst fresh graduate Klaten'])->assertRedirect()->assertSessionHasNoErrors();
        $keyword = SearchKeyword::where('query', 'lowongan data analyst fresh graduate Klaten')->sole();
        $this->assertTrue($keyword->active);

        $this->post('/pengaturan/kata-kunci', ['query' => 'lowongan data analyst fresh graduate Klaten'])->assertSessionHasErrors('query');

        $this->put("/pengaturan/kata-kunci/{$keyword->id}", ['query' => 'lowongan data analyst Klaten', 'active' => false])->assertSessionHasNoErrors();
        $keyword->refresh();
        $this->assertSame('lowongan data analyst Klaten', $keyword->query);
        $this->assertFalse($keyword->active);

        $this->get('/pengaturan')->assertInertia(fn (Assert $p) => $p
            ->where('keywords', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $keyword->id && $row['active'] === false)));

        $this->delete("/pengaturan/kata-kunci/{$keyword->id}")->assertRedirect();
        $this->assertFalse(SearchKeyword::whereKey($keyword->id)->exists());
    }

    public function test_pantauan_tambah_ubah_hapus(): void
    {
        $this->post('/pengaturan/pantauan', ['url' => 'https://Career.Contoh.test/jobs/', 'company' => 'PT Contoh'])->assertSessionHasNoErrors();
        $page = WatchedPage::sole();
        $this->assertSame('https://career.contoh.test/jobs', $page->url);
        $this->assertTrue($page->active);

        $this->post('/pengaturan/pantauan', ['url' => 'https://career.contoh.test/jobs?utm_source=x'])
            ->assertSessionHasErrors(['url' => 'Halaman ini sudah dipantau.']);
        $this->post('/pengaturan/pantauan', ['url' => 'https://www.linkedin.com/company/x/jobs'])
            ->assertSessionHasErrors(['url' => 'Domain ini ada di daftar blokir.']);
        $this->post('/pengaturan/pantauan', ['url' => 'ftp://contoh.test/jobs'])->assertSessionHasErrors('url');

        $this->put("/pengaturan/pantauan/{$page->id}", ['url' => 'https://career.contoh.test/jobs', 'company' => 'PT Contoh Baru', 'active' => false])->assertSessionHasNoErrors();
        $this->assertSame(['PT Contoh Baru', false], [$page->fresh()->company, $page->fresh()->active]);

        $vacancy = Vacancy::create(['url' => 'https://career.contoh.test/jobs/1', 'domain' => 'career.contoh.test', 'source' => 'pantauan', 'watched_page_id' => $page->id, 'read_status' => 'ok']);
        $this->delete("/pengaturan/pantauan/{$page->id}")->assertRedirect();
        $this->assertSame(0, WatchedPage::count());
        $this->assertNull($vacancy->fresh()->watched_page_id);
    }

    public function test_usul_pantau_mengisi_form(): void
    {
        $this->get('/pengaturan?pantau=https://career.contoh.test/jobs')->assertInertia(fn (Assert $p) => $p
            ->where('prefillWatch', 'https://career.contoh.test/jobs'));
        $this->get('/pengaturan')->assertInertia(fn (Assert $p) => $p->where('prefillWatch', null));
    }
}
