<?php

namespace App\AnswerBank;

use App\Profile\Profile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Menyusun isi halaman Bank Jawaban: isian dari BankJawaban.md, ditambah data dari DataPribadi.md
 * (tempat/tanggal lahir, usia, alamat, NIK) dan status setiap dokumen lampiran.
 */
final class AnswerBankBuilder
{
    private const DATA_DIRI = 'Data diri';

    private const DOCUMENTS = 'Dokumen lampiran';

    /** Dokumen yang berakhir dalam sekian hari atau kurang diberi warna peringatan. */
    private const WARNING_DAYS = 30;

    /**
     * @return ?list<array{
     *     name: string,
     *     slug: string,
     *     groups: list<array{
     *         name: ?string,
     *         items: list<array{
     *             key: string, label: string, id: ?string, en: ?string, long: bool, limit: ?int, pending: bool,
     *             note: ?string, tone: 'normal'|'muted'|'warning'|'danger',
     *         }>,
     *     }>,
     * }>
     */
    public function build(Profile $profile, CarbonImmutable $today): ?array
    {
        $bank = $profile->answerBank();

        if ($bank === null) {
            return null;
        }

        $today = $today->startOfDay();

        $categories = array_map(fn (array $category) => [
            'name' => $category['name'],
            'groups' => array_map(fn (array $group) => [
                'name' => $group['name'],
                'items' => array_map(fn (array $item) => $item + ['note' => null, 'tone' => 'normal'], $group['items']),
            ], $category['groups']),
        ], $bank);

        $categories = $this->withPersonalData($categories, $profile, $today);

        $categories[] = [
            'name' => self::DOCUMENTS,
            'groups' => [['name' => null, 'items' => $this->documentItems($profile, $today)]],
        ];

        return $this->withKeys($categories);
    }

    /**
     * Isian dari DataPribadi.md masuk ke akhir entri pertama kategori "Data diri".
     * Kalau kategori itu tidak ada, kategori baru dibuat di urutan pertama.
     */
    private function withPersonalData(array $categories, Profile $profile, CarbonImmutable $today): array
    {
        $index = null;
        foreach ($categories as $i => $category) {
            if (mb_strtolower($category['name']) === mb_strtolower(self::DATA_DIRI)) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            array_unshift($categories, ['name' => self::DATA_DIRI, 'groups' => []]);
            $index = 0;
        }

        if ($categories[$index]['groups'] === []) {
            $categories[$index]['groups'][] = ['name' => null, 'items' => []];
        }

        array_push($categories[$index]['groups'][0]['items'], ...$this->personalItems($profile, $today));

        return $categories;
    }

    private function personalItems(Profile $profile, CarbonImmutable $today): array
    {
        $birthPlaceDate = $profile->birthPlaceDate();
        $birth = $profile->birthDate();
        $items = [];

        $comma = strrpos($birthPlaceDate, ',');
        $place = $comma === false ? '' : trim(substr($birthPlaceDate, 0, $comma));
        if ($place !== '') {
            $items[] = $this->item('Tempat lahir', $place);
        }

        $items[] = $this->item(
            'Tanggal lahir',
            $birth->locale('id')->translatedFormat('j F Y'),
            $birth->locale('en')->translatedFormat('j F Y'),
        );
        $items[] = $this->item('Tanggal lahir (DD/MM/YYYY)', $birth->format('d/m/Y'));
        $items[] = $this->item('Usia (tahun)', (string) $this->age($birth, $today));
        $items[] = $this->item('Tempat, tanggal lahir', $birthPlaceDate);
        $items[] = $this->item('Alamat lengkap', $profile->address());

        if ($profile->nik() !== null) {
            $items[] = $this->item('NIK', $profile->nik());
        }

        return $items;
    }

    private function documentItems(Profile $profile, CarbonImmutable $today): array
    {
        $items = [];

        foreach ($profile->attachments() as $attachment) {
            [$note, $tone] = $this->documentStatus($attachment, $today);
            $items[] = ['note' => $note, 'tone' => $tone] + $this->item($attachment['name'], $attachment['name']);
        }

        return $items;
    }

    /**
     * @param  array{name: string, available: bool, expires_on: ?string}  $attachment
     * @return array{0: string, 1: 'normal'|'muted'|'warning'|'danger'}
     */
    private function documentStatus(array $attachment, CarbonImmutable $today): array
    {
        if (! $attachment['available']) {
            return ['Belum ada', 'muted'];
        }

        if ($attachment['expires_on'] === null) {
            return ['Ada', 'normal'];
        }

        // Dibaca di zona waktu yang sama dengan "hari ini", supaya selisihnya tepat dalam hari.
        $expiry = CarbonImmutable::parse($attachment['expires_on'], $today->getTimezone())->startOfDay();
        $label = $expiry->locale('id')->translatedFormat('j F Y');

        if ($expiry->lessThan($today)) {
            return ["Kedaluwarsa sejak {$label}", 'danger'];
        }

        $days = (int) round($today->diffInDays($expiry));

        if ($days === 0) {
            return ['Berlaku sampai hari ini', 'warning'];
        }

        return ["Berlaku sampai {$label} · sisa {$days} hari", $days <= self::WARNING_DAYS ? 'warning' : 'normal'];
    }

    private function age(CarbonImmutable $birth, CarbonImmutable $today): int
    {
        $age = $today->year - $birth->year;

        if ([$today->month, $today->day] < [$birth->month, $birth->day]) {
            $age--;
        }

        return $age;
    }

    private function item(string $label, string $id, ?string $en = null): array
    {
        return [
            'label' => $label,
            'id' => $id,
            'en' => $en,
            'long' => false,
            'limit' => null,
            'pending' => false,
            'note' => null,
            'tone' => 'normal',
        ];
    }

    /** Memberi slug unik per kategori dan key unik per isian (untuk anchor dan React key). */
    private function withKeys(array $categories): array
    {
        $used = [];
        $result = [];

        foreach ($categories as $ci => $category) {
            $base = Str::slug($category['name']) ?: 'kategori-'.($ci + 1);
            $slug = $base;
            for ($n = 2; isset($used[$slug]); $n++) {
                $slug = "{$base}-{$n}";
            }
            $used[$slug] = true;

            $groups = [];
            foreach ($category['groups'] as $gi => $group) {
                $items = [];
                foreach ($group['items'] as $ii => $item) {
                    $items[] = ['key' => "{$slug}.{$gi}.{$ii}"] + $item;
                }
                $groups[] = ['name' => $group['name'], 'items' => $items];
            }

            $result[] = ['name' => $category['name'], 'slug' => $slug, 'groups' => $groups];
        }

        return $result;
    }
}
