<?php

namespace Tests\Feature\Applications;

use App\Applications\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_punya_urutan_dan_label_tetap(): void
    {
        $this->assertSame(['disiapkan', 'dilamar', 'tes', 'wawancara', 'ditolak', 'diterima'], array_column(ApplicationStatus::cases(), 'value'));
        $this->assertSame(['Disiapkan', 'Dilamar', 'Tes', 'Wawancara', 'Ditolak', 'Diterima'], array_map(fn ($s) => $s->label(), ApplicationStatus::cases()));
        $this->assertTrue(ApplicationStatus::Rejected->isFinal());
        $this->assertFalse(ApplicationStatus::Interview->isFinal());
    }

    public function test_lamaran_baru_mencatat_status_awal(): void
    {
        $app = Application::open(['company' => 'PT Maju Jaya', 'position' => 'Backend Developer'], ApplicationStatus::Prepared, CarbonImmutable::parse('2026-12-01'));

        $this->assertSame(ApplicationStatus::Prepared, $app->fresh()->status);
        $this->assertSame('pt maju jaya|backend developer', $app->match_key);
        $this->assertCount(1, $app->events);
        $this->assertSame('2026-12-01', $app->events[0]->happened_on->toDateString());
        $this->assertNull($app->applied_on);
    }

    public function test_ubah_status_mencatat_riwayat_dan_tanggal_dilamar(): void
    {
        $app = Application::open(['company' => 'PT A', 'position' => 'B'], ApplicationStatus::Prepared, CarbonImmutable::parse('2026-12-01'));
        $app->changeStatus(ApplicationStatus::Applied, CarbonImmutable::parse('2026-12-03'), 'Lewat situs karier');
        $app->changeStatus(ApplicationStatus::Interview, CarbonImmutable::parse('2026-12-20'));
        $app->changeStatus(ApplicationStatus::Applied, CarbonImmutable::parse('2026-12-05'));

        $app->refresh();
        $this->assertSame(ApplicationStatus::Applied, $app->status);
        $this->assertSame('2026-12-03', $app->applied_on->toDateString());
        $this->assertSame(['2026-12-01', '2026-12-03', '2026-12-05', '2026-12-20'], $app->events->map(fn ($e) => $e->happened_on->toDateString())->all());
        $this->assertSame('Lewat situs karier', $app->events[1]->note);
    }

    public function test_kunci_pencocokan_mengabaikan_huruf_besar_dan_spasi(): void
    {
        $this->assertSame('pt maju jaya|backend developer', Application::matchKey("  PT  Maju\tJaya ", 'Backend   DEVELOPER'));
    }

    public function test_hapus_lamaran_menghapus_riwayat(): void
    {
        $app = Application::open(['company' => 'PT A', 'position' => 'B'], ApplicationStatus::Applied, CarbonImmutable::parse('2026-12-01'));
        $app->delete();

        $this->assertSame(0, ApplicationEvent::count());
    }
}
