<?php

namespace App\Settings;

use App\Models\AppSetting;

/**
 * Pengaturan mode AI dan daftar blokir domain (rancangan Plan 4 5.10). Disimpan di tabel app_settings, kecuali API key.
 */
final readonly class AiSettings
{
    /** Situs yang tidak pernah dibuka otomatis dan dikecualikan dari pencarian (rancangan Plan 4 5.2). */
    public const DEFAULT_BLOCKED = [
        'linkedin.com', 'jobstreet.co.id', 'jobstreet.com', 'instagram.com', 'facebook.com', 'indeed.com',
        'glints.com', 'kalibrr.com', 'kalibrr.id', 'jooble.org', 'jobleads.com', 'kitalulus.com',
        'prosple.com', 'dealls.com',
    ];

    /** Perkiraan biaya satu analisis lowongan dalam US$ (spike Plan 5: ±0,0001-0,0003). */
    public const ANALYSIS_USD = 0.0003;

    private const KEY = 'ai';

    private const ENGINES = [
        'parallel' => ['label' => 'Parallel (fast)', 'price' => '±US$0,001', 'mode' => 'fast', 'usd' => 0.001],
        'exa' => ['label' => 'Exa (fast)', 'price' => '±US$0,007', 'mode' => 'fast', 'usd' => 0.007],
        'perplexity' => ['label' => 'Perplexity', 'price' => '±US$0,005', 'mode' => null, 'usd' => 0.005],
    ];

    /** @param list<string> $blockedDomains */
    public function __construct(
        public bool $enabled,
        public string $model,
        public string $engine,
        public int $perRun,
        public int $perDay,
        public array $blockedDomains,
        public string $analysisModel = 'google/gemini-2.5-flash-lite',
        public int $analysisPerRun = 20,
        public int $analysisPerDay = 100,
    ) {}

    public static function load(): self
    {
        $stored = AppSetting::where('key', self::KEY)->value('value');
        $stored = is_string($stored) ? json_decode($stored, true) : $stored;
        $values = [...self::defaults(), ...(is_array($stored) ? $stored : [])];

        return new self(
            (bool) $values['enabled'],
            (string) $values['model'],
            array_key_exists($values['engine'], self::ENGINES) ? $values['engine'] : 'parallel',
            (int) $values['per_run'],
            (int) $values['per_day'],
            array_values(array_map('strval', (array) $values['blocked_domains'])),
            (string) $values['analysis_model'],
            (int) $values['analysis_per_run'],
            (int) $values['analysis_per_day'],
        );
    }

    /** @param array{enabled?: bool, model?: string, engine?: string, per_run?: int, per_day?: int, blocked_domains?: list<string>, analysis_model?: string, analysis_per_run?: int, analysis_per_day?: int} $values */
    public static function save(array $values): void
    {
        $current = self::load();

        AppSetting::updateOrCreate(['key' => self::KEY], ['value' => [
            'enabled' => (bool) ($values['enabled'] ?? $current->enabled),
            'model' => (string) ($values['model'] ?? $current->model),
            'engine' => (string) ($values['engine'] ?? $current->engine),
            'per_run' => (int) ($values['per_run'] ?? $current->perRun),
            'per_day' => (int) ($values['per_day'] ?? $current->perDay),
            'blocked_domains' => array_values($values['blocked_domains'] ?? $current->blockedDomains),
            'analysis_model' => (string) ($values['analysis_model'] ?? $current->analysisModel),
            'analysis_per_run' => (int) ($values['analysis_per_run'] ?? $current->analysisPerRun),
            'analysis_per_day' => (int) ($values['analysis_per_day'] ?? $current->analysisPerDay),
        ]]);
    }

    /** @return list<array{value: string, label: string, price: string}> */
    public static function engines(): array
    {
        $engines = [];
        foreach (self::ENGINES as $value => $engine) {
            $engines[] = ['value' => $value, 'label' => $engine['label'], 'price' => $engine['price']];
        }

        return $engines;
    }

    public static function keyPresent(): bool
    {
        $key = config('services.openrouter.key');

        return is_string($key) && trim($key) !== '';
    }

    /** Mode mesin pencari yang dikirim ke OpenRouter; Perplexity tidak punya mode. */
    public function engineMode(): ?string
    {
        return self::ENGINES[$this->engine]['mode'];
    }

    /** Perkiraan harga satu pencarian dalam US$, untuk label tombol "Cari dengan AI". */
    public function pricePerSearch(): float
    {
        return self::ENGINES[$this->engine]['usd'];
    }

    /** @return array{enabled: bool, model: string, engine: string, per_run: int, per_day: int, blocked_domains: list<string>, analysis_model: string, analysis_per_run: int, analysis_per_day: int} */
    private static function defaults(): array
    {
        return [
            'enabled' => false,
            'model' => 'mistralai/mistral-nemo',
            'engine' => 'parallel',
            'per_run' => 10,
            'per_day' => 30,
            'blocked_domains' => self::DEFAULT_BLOCKED,
            'analysis_model' => 'google/gemini-2.5-flash-lite',
            'analysis_per_run' => 20,
            'analysis_per_day' => 100,
        ];
    }
}
