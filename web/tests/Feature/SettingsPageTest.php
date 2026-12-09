<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class SettingsPageTest extends TestCase
{
    use ReadsProfileFixtures;
    use RefreshDatabase;

    public function test_halaman_pengaturan_menampilkan_status_impor(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);

        $this->get('/pengaturan')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Settings/Index')
            ->where('importedAt', null)
            ->where('profilePath', $this->fixtureDir()));
    }

    public function test_tombol_impor_berhasil(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);

        $this->post('/pengaturan/impor')
            ->assertRedirect('/pengaturan')
            ->assertSessionHas('flash.success');

        $this->get('/pengaturan')->assertInertia(fn (Assert $p) => $p
            ->where('importedAt', fn ($value) => is_string($value) && $value !== ''));
    }

    public function test_tombol_impor_gagal_menampilkan_daftar_masalah_bukan_error_500(): void
    {
        config(['lamaran.profile_path' => '/folder/yang/tidak/ada']);

        $this->post('/pengaturan/impor')
            ->assertRedirect('/pengaturan')
            ->assertSessionHas('flash.error', fn ($error) => str_contains($error, 'Folder dokumen profil tidak ditemukan'));
    }

    public function test_beranda_menampilkan_status_impor(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);

        $this->get('/')->assertInertia(fn (Assert $p) => $p->component('Home')->where('importedAt', null));

        $this->post('/pengaturan/impor');

        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('importedAt', fn ($value) => is_string($value) && $value !== ''));
    }
}
