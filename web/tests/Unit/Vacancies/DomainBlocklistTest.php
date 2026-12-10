<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Fetch\DomainBlocklist;
use PHPUnit\Framework\TestCase;

class DomainBlocklistTest extends TestCase
{
    private const LIST = ['linkedin.com', 'indeed.com'];

    public function test_subdomain_dan_www_ikut_terblokir(): void
    {
        $this->assertTrue(DomainBlocklist::blocks('https://id.indeed.com/viewjob?jk=1', self::LIST));
        $this->assertTrue(DomainBlocklist::blocks('https://www.linkedin.com/jobs/1', self::LIST));
        $this->assertTrue(DomainBlocklist::blocks('https://LinkedIn.com/jobs/1', self::LIST));
    }

    public function test_domain_lain_tidak_terblokir(): void
    {
        $this->assertFalse(DomainBlocklist::blocks('https://notindeed.com/x', self::LIST));
        $this->assertFalse(DomainBlocklist::blocks('https://career.djarum.com/jobs', self::LIST));
    }
}
