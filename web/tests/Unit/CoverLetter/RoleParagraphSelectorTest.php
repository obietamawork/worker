<?php

namespace Tests\Unit\CoverLetter;

use App\CoverLetter\RoleCode;
use App\CoverLetter\RoleParagraphSelector;
use PHPUnit\Framework\TestCase;

class RoleParagraphSelectorTest extends TestCase
{
    private RoleParagraphSelector $s;

    protected function setUp(): void
    {
        $this->s = new RoleParagraphSelector;
    }

    public function test_judul_posisi_menentukan_paragraf(): void
    {
        $this->assertSame(RoleCode::R1, $this->s->select('Backend Developer (Laravel)', null));
        $this->assertSame(RoleCode::R2, $this->s->select('AI Engineer', null));
        $this->assertSame(RoleCode::R3, $this->s->select('Business Development Engineer', null));
        $this->assertSame(RoleCode::R3, $this->s->select('Sales Engineer', null));
        $this->assertSame(RoleCode::R3, $this->s->select('Pre-sales Consultant', null));
        $this->assertSame(RoleCode::R3, $this->s->select('Technical Consultant', null));
        $this->assertSame(RoleCode::R4, $this->s->select('Management Trainee (MT) 2027', null));
        $this->assertSame(RoleCode::R4, $this->s->select('Account Executive', null));
    }

    public function test_rnd_memakai_r2(): void
    {
        $this->assertSame(RoleCode::R2, $this->s->select('R&D Engineer', null));
        $this->assertSame(RoleCode::R2, $this->s->select('Research and Development Staff', null));
        $this->assertSame(RoleCode::R2, $this->s->select('AI Research Engineer', null));
    }

    public function test_judul_developer_tidak_terpengaruh_kata_sambil_lalu_di_iklan(): void
    {
        $this->assertSame(RoleCode::R1, $this->s->select('Web Developer', 'Bekerja sama dengan tim sales; memakai tools AI'));
    }

    public function test_teks_iklan_dipakai_kalau_judul_tidak_cocok(): void
    {
        $this->assertSame(RoleCode::R2, $this->s->select('Staff IT', 'Membangun chatbot berbasis LLM'));
        $this->assertSame(RoleCode::R1, $this->s->select('Staff IT', null));
    }

    public function test_kata_riset_di_teks_iklan_tidak_memilih_r2(): void
    {
        $this->assertSame(RoleCode::R1, $this->s->select('Staff IT', 'Ikut riset teknologi baru untuk produk perusahaan.'));
        $this->assertSame(RoleCode::R4, $this->s->select('Staff Marketing', 'Melakukan riset pasar dan mendukung tim sales.'));
    }

    public function test_kata_kunci_di_dalam_kata_lain_tidak_dihitung(): void
    {
        $this->assertSame(RoleCode::R1, $this->s->select('Staff Email Marketing Detail', null));
    }

    public function test_deteksi_management_trainee(): void
    {
        $this->assertTrue($this->s->isManagementTrainee('Officer Development Program', 'program management trainee'));
        $this->assertTrue($this->s->isManagementTrainee('MT Batch 5', null));
        $this->assertFalse($this->s->isManagementTrainee('Smart Home Engineer', null));
        $this->assertFalse($this->s->isManagementTrainee('Staf mt lapangan', null)); // "mt" huruf kecil tidak dihitung
    }

    public function test_label_paragraf(): void
    {
        $this->assertSame('Developer / Software Engineer', RoleCode::R1->label());
        $this->assertSame('Business Development / Sales / MT', RoleCode::R4->label());
    }
}
