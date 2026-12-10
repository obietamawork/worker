<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Fetch\PrivateNetwork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PrivateNetworkTest extends TestCase
{
    /** @return array<string, array{string, list<string>, bool}> */
    public static function hosts(): array
    {
        return [
            'loopback' => ['127.0.0.1', [], true],
            'privat 10' => ['10.1.2.3', [], true],
            'privat 192.168' => ['192.168.1.1', [], true],
            'metadata awan' => ['169.254.169.254', [], true],
            'ipv6 loopback' => ['[::1]', [], true],
            'ipv6 unik lokal' => ['[fd00::1]', [], true],
            'localhost' => ['localhost', [], true],
            'subdomain localhost' => ['app.localhost', [], true],
            'nama ke ip privat' => ['app', ['172.22.0.2'], true],
            'salah satu ip privat' => ['campur.contoh.test', ['93.184.216.34', '10.0.0.1'], true],
            'ip publik' => ['8.8.8.8', [], false],
            'nama ke ip publik' => ['career.contoh.test', ['93.184.216.34'], false],
            'nama tak terselesaikan' => ['tidak-ada.contoh.test', [], false],
        ];
    }

    /** @param list<string> $ips */
    #[DataProvider('hosts')]
    public function test_host_lokal_dikenali(string $host, array $ips, bool $expected): void
    {
        $this->assertSame($expected, PrivateNetwork::isLocal($host, fn (string $name) => $ips));
    }
}
