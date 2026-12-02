<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\LockerScheduleService;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $scheduleService = app(LockerScheduleService::class);

        $defaultSettings = [
            [
                'key'   => 'loan_duration_days',
                'value' => '7',
                'group' => 'circulation',
                'label' => 'Durasi Peminjaman (Hari)',
            ],
            [
                'key'   => 'max_borrow_qty',
                'value' => '3',
                'group' => 'circulation',
                'label' => 'Maksimal Buku Dipinjam',
            ],
            [
                'key'   => 'fine_per_day',
                'value' => '0',
                'group' => 'circulation',
                'label' => 'Denda Keterlambatan Per Hari (Bebas Denda)',
            ],
            [
                'key'   => LockerScheduleService::SETTING_KEY,
                'value' => json_encode($scheduleService->defaultSchedule()),
                'group' => 'circulation',
                'label' => 'Jam Operasional Loker Penitipan',
            ],
            [
                'key'   => 'terms_and_conditions',
                'value' => 'Syarat & Ketentuan Peminjaman Perpustakaan Daerah Kabupaten Buleleng: 1. Peminjam wajib terdaftar sebagai anggota aktif. 2. Batas maksimal peminjaman adalah 3 buku dengan durasi 7 hari. 3. Layanan sirkulasi menerapkan kebijakan bebas denda uang untuk seluruh pemustaka.',
                'group' => 'general',
                'label' => 'Syarat & Ketentuan Peminjaman',
            ],
        ];

        foreach ($defaultSettings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }
    }
}
