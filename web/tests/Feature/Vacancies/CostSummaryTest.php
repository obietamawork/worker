<?php

namespace Tests\Feature\Vacancies;

use App\Models\AiCall;
use App\Vacancies\Searching\CostSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CostSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_analisis_ikut_biaya_tetapi_tidak_menghabiskan_batas_pencarian(): void
    {
        AiCall::create(['query' => 'kueri', 'engine' => 'parallel', 'model' => 'm/x', 'cost' => 0.001, 'status' => 'ok']);
        AiCall::create(['query' => '#1 PT Contoh · Programmer', 'engine' => AiCall::ANALYSIS_ENGINE, 'model' => 'm/x', 'cost' => 0.0003, 'status' => 'ok']);

        $costs = app(CostSummary::class);

        $this->assertSame(0.0013, $costs->today());
        $this->assertSame(0.0013, $costs->month());
        $this->assertSame(1, $costs->callsToday());
        $this->assertSame(1, $costs->analysesToday());
    }
}
