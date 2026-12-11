<?php

namespace Tests\Feature\Vacancies;

use App\Jobs\AnalyzeVacancies;
use App\Jobs\CheckWatchedPages;
use App\Jobs\SearchWithAi;
use App\Models\VacancyRun;
use App\Vacancies\RunStarter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RunStarterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_mulai_lalu_tidak_dobel(): void
    {
        $run = app(RunStarter::class)->start('pantauan');

        $this->assertNotNull($run);
        $this->assertSame('queued', $run->status);
        Queue::assertPushed(CheckWatchedPages::class, fn (CheckWatchedPages $job) => $job->runId === $run->id);

        $this->assertNull(app(RunStarter::class)->start('pantauan'));
        Queue::assertPushed(CheckWatchedPages::class, 1);
    }

    public function test_mode_ai_memakai_job_pencarian(): void
    {
        $run = app(RunStarter::class)->start('ai');

        Queue::assertPushed(SearchWithAi::class, fn (SearchWithAi $job) => $job->runId === $run->id);
        Queue::assertNotPushed(CheckWatchedPages::class);
    }

    public function test_analisis_memakai_job_analisis(): void
    {
        $bulk = app(RunStarter::class)->start('analisis');

        $this->assertNull($bulk->summary);
        Queue::assertPushed(AnalyzeVacancies::class, fn (AnalyzeVacancies $job) => $job->runId === $bulk->id);
        Queue::assertNotPushed(SearchWithAi::class);
    }

    public function test_analisis_satu_lowongan_menyimpan_id(): void
    {
        $run = app(RunStarter::class)->start('analisis', 7);

        $this->assertSame(['vacancy_id' => 7], $run->fresh()->summary);
        Queue::assertPushed(AnalyzeVacancies::class, fn (AnalyzeVacancies $job) => $job->runId === $run->id);
    }

    public function test_run_macet_lebih_dari_30_menit_tidak_menghalangi(): void
    {
        $stale = VacancyRun::create(['kind' => 'pantauan', 'status' => 'running']);
        $stale->forceFill(['created_at' => now()->subMinutes(31)])->save();

        $run = app(RunStarter::class)->start('pantauan');

        $this->assertNotNull($run);
        $this->assertNotSame($stale->id, $run->id);
        $stale->refresh();
        $this->assertSame('failed', $stale->status);
        $this->assertSame('Terhenti (lebih dari 30 menit tanpa selesai).', $stale->message);
    }
}
