<?php

namespace App\Support;

/**
 * No. Induk eksemplar dalam bentuk rentang, dipakai Entri Katalog dan Impor Excel.
 * "41.999-42.000/DAPD/2024" berarti eksemplar 41.999/DAPD/2024 sampai 42.000/DAPD/2024.
 * Format angka awal dipertahankan: titik ribuan ("41.999") dan nol di depan ("0098").
 * Aturan yang sama ada di atlas-frontend/src/utils/itemNumberRange.js; ubah keduanya bersamaan.
 */
class ItemNumberRange
{
    public const MAX_COPIES = 100;

    private const PATTERN = '/^(?<prefix>\D*?)(?<start>\d[\d.]*)\s*[-–]\s*(?<end>\d[\d.]*)(?<suffix>(?:[^\d.].*)?)$/u';

    /**
     * Pecah rentang menjadi daftar nomor. Mengembalikan null bila teks bukan rentang,
     * teks alasan bila tampak seperti rentang tetapi tidak masuk akal, atau daftar nomor.
     *
     * @return array<int, string>|string|null
     */
    public static function expand(string $value): array|string|null
    {
        if (! preg_match(self::PATTERN, trim($value), $m)) {
            return null;
        }

        $start = (int) str_replace('.', '', $m['start']);
        $end = (int) str_replace('.', '', $m['end']);

        if ($end < $start) {
            return 'tidak bisa dibaca sebagai rentang (nomor akhir lebih kecil)';
        }
        if ($end - $start + 1 > self::MAX_COPIES) {
            return 'berisi lebih dari ' . self::MAX_COPIES . ' nomor';
        }

        $dotted = str_contains($m['start'], '.');
        $width = strlen(str_replace('.', '', $m['start']));
        $numbers = [];
        for ($n = $start; $n <= $end; $n++) {
            $formatted = $dotted ? number_format($n, 0, ',', '.') : str_pad((string) $n, $width, '0', STR_PAD_LEFT);
            $numbers[] = $m['prefix'] . $formatted . $m['suffix'];
        }

        return $numbers;
    }

    /**
     * No. induk untuk `$copies` eksemplar dari isian Entri Katalog.
     * Satu eksemplar: satu nomor (atau rentang berisi satu nomor). Lebih dari satu: wajib rentang
     * yang jumlah nomornya sama dengan jumlah eksemplar.
     *
     * @return array<int, string>|string daftar nomor, atau pesan galat
     */
    public static function forCopies(string $value, int $copies): array|string
    {
        $value = trim($value);
        $range = self::expand($value);

        if (is_string($range)) {
            return "No. Induk \"{$value}\" {$range}.";
        }

        if ($range === null) {
            return $copies === 1
                ? [$value]
                : "Untuk {$copies} eksemplar, isi No. Induk sebagai rentang, mis. 41.999-42.000/DAPD/2024.";
        }

        if (count($range) !== $copies) {
            return 'Rentang No. Induk berisi ' . count($range) . " nomor, tetapi jumlah eksemplar {$copies}.";
        }

        return $range;
    }
}
