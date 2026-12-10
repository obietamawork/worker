<?php

namespace App\Vacancies\Fetch;

use Closure;

/**
 * Menolak alamat yang menuju jaringan lokal atau privat (localhost, 10.x, 192.168.x, 169.254.x, ::1, fc00::/7, ...),
 * supaya tautan dari halaman orang lain atau pengalihan tidak bisa menyuruh aplikasi membuka layanan di jaringan pemilik.
 */
final class PrivateNetwork
{
    /** @param  Closure(string): list<string>  $resolve  nama host → daftar IP; daftar kosong berarti tidak terselesaikan */
    public static function isLocal(string $host, Closure $resolve): bool
    {
        $host = strtolower(trim($host, '[]'));

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return ! self::isPublicIp($host);
        }

        foreach ($resolve($host) as $ip) {
            if (! self::isPublicIp($ip)) {
                return true;
            }
        }

        // Nama yang tidak terselesaikan dibiarkan: permintaannya akan gagal sendiri.
        return false;
    }

    /** @return list<string> */
    public static function resolve(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        $aaaa = @dns_get_record($host, DNS_AAAA) ?: [];

        return [...$ips, ...array_values(array_filter(array_column($aaaa, 'ipv6')))];
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
