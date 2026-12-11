<?php

namespace Tests\Feature\Vacancies;

use App\Applications\ApplicationStatus;
use App\Models\Application;
use App\Models\SearchKeyword;
use App\Models\Vacancy;
use App\Models\VacancyAnalysis;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VacancySchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_kata_kunci_awal_terisi(): void
    {
        $this->assertSame(42, SearchKeyword::count());

        $keyword = SearchKeyword::where('query', 'lowongan management trainee fresh graduate Semarang')->first();
        $this->assertNotNull($keyword);
        $this->assertTrue($keyword->active);
        $this->assertNull($keyword->last_used_at);
    }

    public function test_lowongan_tersimpan_dengan_fakta_dan_tanggal(): void
    {
        $vacancy = Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/1',
            'domain' => 'career.contoh.test',
            'source' => 'pantauan',
            'facts' => ['ipk_min' => 3.0],
            'deadline' => '2026-12-31',
            'read_status' => 'ok',
        ]);

        $fresh = $vacancy->fresh();
        $this->assertSame(3.0, $fresh->facts['ipk_min']);
        $this->assertSame('2026-12-31', $fresh->deadline->toDateString());
    }

    public function test_lamaran_bisa_tertaut_ke_lowongan(): void
    {
        $vacancy = Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/2',
            'domain' => 'career.contoh.test',
            'source' => 'ai',
            'read_status' => 'ok',
        ]);

        $application = Application::open(
            ['company' => 'PT Contoh', 'position' => 'Programmer', 'vacancy_id' => $vacancy->id],
            ApplicationStatus::Prepared,
            CarbonImmutable::parse('2026-12-11'),
        );

        $this->assertTrue($application->fresh()->vacancy->is($vacancy));
    }

    public function test_analisis_satu_per_lowongan(): void
    {
        $vacancy = Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/3',
            'domain' => 'career.contoh.test',
            'source' => 'pantauan',
            'read_status' => 'ok',
        ]);

        VacancyAnalysis::create([
            'vacancy_id' => $vacancy->id,
            'status' => 'ok',
            'model' => 'google/gemini-2.5-flash-lite',
            'cost' => 0.0002,
            'result' => ['ipk_min' => 3.0],
        ]);

        $analysis = $vacancy->fresh()->analysis;
        $this->assertSame(3.0, $analysis->result['ipk_min']);
        $this->assertSame(0.0002, $analysis->cost);

        $this->expectException(QueryException::class);
        VacancyAnalysis::create(['vacancy_id' => $vacancy->id, 'status' => 'ok', 'model' => 'm/x']);
    }
}
