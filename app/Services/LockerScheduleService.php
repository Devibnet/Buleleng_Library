<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class LockerScheduleService
{
    public const SETTING_KEY = 'locker_operating_schedule';
    public const LOCAL_TIMEZONE = 'Asia/Makassar';

    public const DAY_LABELS = [
        'monday'    => 'Senin',
        'tuesday'   => 'Selasa',
        'wednesday' => 'Rabu',
        'thursday'  => 'Kamis',
        'friday'    => 'Jumat',
        'saturday'  => 'Sabtu',
        'sunday'    => 'Minggu',
    ];

    /**
     * Jadwal bawaan perpustakaan:
     * Senin-Kamis 08:00-15:00, Jumat 08:00-12:00, Sabtu-Minggu tutup.
     */
    public function defaultSchedule(): array
    {
        return [
            'monday'    => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '15:00'],
            'tuesday'   => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '15:00'],
            'wednesday' => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '15:00'],
            'thursday'  => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '15:00'],
            'friday'    => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '12:00'],
            'saturday'  => ['is_open' => false, 'open_time' => '08:00', 'close_time' => '12:00'],
            'sunday'    => ['is_open' => false, 'open_time' => '08:00', 'close_time' => '12:00'],
        ];
    }

    public function getSchedule(): array
    {
        $defaults = $this->defaultSchedule();
        $raw = get_setting(self::SETTING_KEY);

        if (! is_string($raw) || $raw === '') {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $defaults;
        }

        return $this->normalizeSchedule($decoded, $defaults);
    }

    public function saveSchedule(array $inputSchedule): array
    {
        $normalized = $this->normalizeSchedule($inputSchedule, $this->defaultSchedule());

        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'value' => json_encode($normalized),
                'group' => 'circulation',
                'label' => 'Jam Operasional Loker Penitipan',
            ]
        );

        Cache::forget('system_settings');

        return $normalized;
    }

    public function serviceTimes(?Carbon $referenceTime = null): array
    {
        $nowLocal = ($referenceTime ? $referenceTime->copy() : Carbon::now(self::LOCAL_TIMEZONE))
            ->setTimezone(self::LOCAL_TIMEZONE);

        $dayKey = strtolower($nowLocal->englishDayOfWeek);
        $schedule = $this->getSchedule();
        $today = $schedule[$dayKey] ?? ['is_open' => false, 'open_time' => '08:00', 'close_time' => '15:00'];

        $isOpen = (bool) ($today['is_open'] ?? false);
        $openTime = (string) ($today['open_time'] ?? '08:00');
        $closeTime = (string) ($today['close_time'] ?? '15:00');

        if (! $isOpen) {
            return [
                'timezone'        => self::LOCAL_TIMEZONE,
                'now'             => $nowLocal->toIso8601String(),
                'day_key'         => $dayKey,
                'day_label'       => self::DAY_LABELS[$dayKey] ?? $dayKey,
                'is_open_today'   => false,
                'open_time'       => $openTime,
                'close_time'      => $closeTime,
                'return_deadline' => null,
                'is_before_open'  => false,
                'is_after_hours'  => false,
            ];
        }

        $openAt = $nowLocal->copy()->setTimeFromTimeString($openTime);
        $closeAt = $nowLocal->copy()->setTimeFromTimeString($closeTime);

        return [
            'timezone'        => self::LOCAL_TIMEZONE,
            'now'             => $nowLocal->toIso8601String(),
            'day_key'         => $dayKey,
            'day_label'       => self::DAY_LABELS[$dayKey] ?? $dayKey,
            'is_open_today'   => true,
            'open_time'       => $openTime,
            'close_time'      => $closeTime,
            'return_deadline' => $closeAt->toIso8601String(),
            'is_before_open'  => $nowLocal->lessThan($openAt),
            'is_after_hours'  => $nowLocal->greaterThan($closeAt),
        ];
    }

    public function isLoanOverdue(Carbon $borrowDate, ?Carbon $referenceTime = null): bool
    {
        $nowLocal = ($referenceTime ? $referenceTime->copy() : Carbon::now(self::LOCAL_TIMEZONE))
            ->setTimezone(self::LOCAL_TIMEZONE);
        $borrowLocal = $borrowDate->copy()->setTimezone(self::LOCAL_TIMEZONE);

        if ($borrowLocal->toDateString() < $nowLocal->toDateString()) {
            return true;
        }

        $service = $this->serviceTimes($nowLocal);

        return $service['is_open_today'] && $service['is_after_hours'];
    }

    private function normalizeSchedule(array $input, array $defaults): array
    {
        $normalized = [];

        foreach ($defaults as $dayKey => $fallback) {
            $entry = is_array($input[$dayKey] ?? null) ? $input[$dayKey] : [];
            $isOpen = array_key_exists('is_open', $entry) ? (bool) $entry['is_open'] : $fallback['is_open'];
            $openTime = $this->isValidTime($entry['open_time'] ?? null) ? $entry['open_time'] : $fallback['open_time'];
            $closeTime = $this->isValidTime($entry['close_time'] ?? null) ? $entry['close_time'] : $fallback['close_time'];

            $normalized[$dayKey] = [
                'is_open'    => $isOpen,
                'open_time'  => $openTime,
                'close_time' => $closeTime,
            ];
        }

        return $normalized;
    }

    private function isValidTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }
}
