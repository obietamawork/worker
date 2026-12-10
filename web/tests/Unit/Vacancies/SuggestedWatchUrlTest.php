<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Searching\SuggestedWatchUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SuggestedWatchUrlTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function urls(): array
    {
        return [
            'jobs di tengah' => ['https://career.djarum.com/jobs/139/show', 'https://career.djarum.com/jobs'],
            'jobs dengan slug' => ['https://careers.ukirama.com/jobs/8015239-junior', 'https://careers.ukirama.com/jobs'],
            'karir' => ['https://www.contoh.co.id/id/karir/programmer?ref=x', 'https://www.contoh.co.id/id/karir'],
            'tanpa segmen karier' => ['https://contoh.test/a/b', 'https://contoh.test'],
        ];
    }

    #[DataProvider('urls')]
    public function test_alamat_usulan_pantau(string $url, string $expected): void
    {
        $this->assertSame($expected, SuggestedWatchUrl::from($url));
    }
}
