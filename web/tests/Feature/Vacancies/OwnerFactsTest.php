<?php

namespace Tests\Feature\Vacancies;

use App\Profile\ProfileImporter;
use App\Vacancies\Checking\OwnerFacts;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class OwnerFactsTest extends TestCase
{
    use ReadsProfileFixtures;

    public function test_jawaban_dicari_menurut_label_tanpa_peduli_huruf_besar(): void
    {
        $profile = app(ProfileImporter::class)->read($this->fixtureDir());

        $this->assertSame('3,40', $profile->answer('ipk'));
        $this->assertNull($profile->answer('Tidak ada'));
    }

    public function test_fakta_pemilik_dari_profil(): void
    {
        $owner = OwnerFacts::fromProfile(app(ProfileImporter::class)->read($this->fixtureDir()));

        $this->assertSame(3.4, $owner->ipk);
        $this->assertSame(2025, $owner->graduationYear);
        $this->assertSame('Teknik Informatika', $owner->major);
    }
}
