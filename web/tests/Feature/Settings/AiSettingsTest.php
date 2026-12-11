<?php

namespace Tests\Feature\Settings;

use App\Settings\AiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_nilai_bawaan(): void
    {
        $settings = AiSettings::load();

        $this->assertFalse($settings->enabled);
        $this->assertSame('mistralai/mistral-nemo', $settings->model);
        $this->assertSame('parallel', $settings->engine);
        $this->assertSame(10, $settings->perRun);
        $this->assertSame(30, $settings->perDay);
        $this->assertSame(AiSettings::DEFAULT_BLOCKED, $settings->blockedDomains);
        $this->assertCount(14, AiSettings::DEFAULT_BLOCKED);
        $this->assertSame('linkedin.com', AiSettings::DEFAULT_BLOCKED[0]);
        $this->assertSame('fast', $settings->engineMode());
        $this->assertSame('google/gemini-2.5-flash-lite', $settings->analysisModel);
        $this->assertSame(20, $settings->analysisPerRun);
        $this->assertSame(100, $settings->analysisPerDay);
    }

    public function test_simpan_lalu_baca(): void
    {
        AiSettings::save([
            'enabled' => true,
            'model' => 'openai/gpt-oss-20b',
            'engine' => 'perplexity',
            'per_run' => 5,
            'per_day' => 12,
            'blocked_domains' => ['linkedin.com'],
            'analysis_model' => 'openai/gpt-4.1-nano',
            'analysis_per_run' => 5,
            'analysis_per_day' => 40,
        ]);

        $settings = AiSettings::load();
        $this->assertTrue($settings->enabled);
        $this->assertSame('openai/gpt-oss-20b', $settings->model);
        $this->assertSame('perplexity', $settings->engine);
        $this->assertSame(5, $settings->perRun);
        $this->assertSame(12, $settings->perDay);
        $this->assertSame(['linkedin.com'], $settings->blockedDomains);
        $this->assertNull($settings->engineMode());
        $this->assertSame('openai/gpt-4.1-nano', $settings->analysisModel);
        $this->assertSame([5, 40], [$settings->analysisPerRun, $settings->analysisPerDay]);

        AiSettings::save(['enabled' => false]);
        $this->assertSame('openai/gpt-4.1-nano', AiSettings::load()->analysisModel);
    }

    public function test_pilihan_mesin_dan_harga(): void
    {
        $this->assertSame(
            [
                ['value' => 'parallel', 'label' => 'Parallel (fast)', 'price' => '±US$0,001'],
                ['value' => 'exa', 'label' => 'Exa (fast)', 'price' => '±US$0,007'],
                ['value' => 'perplexity', 'label' => 'Perplexity', 'price' => '±US$0,005'],
            ],
            AiSettings::engines(),
        );
    }

    public function test_kunci_api_tidak_ada(): void
    {
        config(['services.openrouter.key' => null]);
        $this->assertFalse(AiSettings::keyPresent());

        config(['services.openrouter.key' => 'x']);
        $this->assertTrue(AiSettings::keyPresent());
    }
}
