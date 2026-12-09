<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_beranda_merender_halaman_home(): void
    {
        $this->get('/')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Home'));
    }
}
