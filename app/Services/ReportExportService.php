<?php

namespace App\Services;

use App\Models\Collection;
use App\Models\Guestbook;
use App\Models\Loan;
use App\Models\LockerLoan;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laporan tabel per baris untuk halaman Laporan & Statistik: koleksi eksemplar, anggota,
 * sirkulasi (reservasi/peminjaman/pengembalian), peminjaman loker, dan buku tamu.
 * Setiap laporan punya filter periode (tahun, bulan, rentang tanggal) ditambah filter khususnya.
 * Data identitas anggota (NIK/NIM/NISN, alamat) sengaja tidak diekspor (UU PDP).
 */
class ReportExportService
{
    public const TYPES = ['collections', 'members', 'circulation', 'lockers', 'guestbooks'];

    public const MAX_ROWS = 5000;

    public const PREVIEW_ROWS = 10;

    private const MONTHS = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    private const COLLECTION_STATUS = [
        'AVAILABLE'   => 'Tersedia',
        'BORROWED'    => 'Dipinjam',
        'QUARANTINED' => 'Karantina',
        'MISSING'     => 'Hilang',
    ];

    private const JOB_CATEGORIES = ['UMUM' => 'Umum', 'PELAJAR' => 'Pelajar', 'MAHASISWA' => 'Mahasiswa'];

    private const CIRCULATION_KINDS = [
        'reservations' => 'Reservasi',
        'loans'        => 'Peminjaman',
        'returns'      => 'Pengembalian',
    ];

    private const RESERVATION_STATUS = [
        Loan::STATUS_PENDING_CHECK    => 'Menunggu Cek Rak',
        Loan::STATUS_READY_FOR_PICKUP => 'Siap Diambil',
        Loan::STATUS_UNAVAILABLE      => 'Tidak Tersedia',
        Loan::STATUS_EXPIRED          => 'Kedaluwarsa',
        Loan::STATUS_CANCELLED        => 'Dibatalkan',
    ];

    private const LOCKER_STATUS = [
        'BORROWED'  => 'Sedang Dipakai',
        'RETURNED'  => 'Dikembalikan',
        'VIOLATION' => 'Pelanggaran',
    ];

    /** Pilihan filter untuk tiap laporan (dipakai halaman admin untuk mengisi dropdown). */
    public function options(): array
    {
        $distinct = fn (string $table, string $column) => DB::table($table)
            ->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->pluck($column)->values();

        return [
            'max_rows' => self::MAX_ROWS,
            'months'   => self::MONTHS,
            'reports'  => [
                'collections' => [
                    'status'    => self::COLLECTION_STATUS,
                    'locations' => $distinct('collections', 'room_location_code'),
                    'conditions' => $distinct('collections', 'physical_condition'),
                ],
                'members' => [
                    'job_categories' => self::JOB_CATEGORIES,
                    'statuses'       => $distinct('members', 'status'),
                ],
                'circulation' => [
                    'kinds'              => self::CIRCULATION_KINDS,
                    'reservation_status' => array_merge(self::RESERVATION_STATUS, ['PICKED_UP' => 'Sudah Diambil']),
                    'loan_status'        => ['active' => 'Sedang Dipinjam', 'overdue' => 'Terlambat', 'returned' => 'Dikembalikan', 'lost' => 'Hilang'],
                    'return_punctuality' => ['on_time' => 'Tepat Waktu', 'late' => 'Terlambat'],
                ],
                'lockers' => [
                    'status' => self::LOCKER_STATUS,
                ],
                'guestbooks' => [
                    'visit_types' => ['MEMBER' => 'Anggota', 'NON_MEMBER' => 'Non Anggota', 'GROUP' => 'Rombongan'],
                ],
            ],
        ];
    }

    /**
     * Bangun laporan. `$limit` null = semua baris (untuk PDF), angka = pratinjau.
     *
     * @return array{title: string, columns: array<string,string>, rows: array, total: int, filter_summary: string}
     */
    public function build(string $type, array $filters, ?int $limit = null): array
    {
        [$from, $to, $periodLabel] = $this->period($filters);

        $definition = match ($type) {
            'collections' => $this->collections($filters, $from, $to),
            'members'     => $this->members($filters, $from, $to),
            'circulation' => $this->circulation($filters, $from, $to),
            'lockers'     => $this->lockers($filters, $from, $to),
            'guestbooks'  => $this->guestbooks($filters, $from, $to),
        };

        /** @var Builder $query */
        $query = $definition['query'];
        $total = (clone $query)->count();

        $rows = [];
        if ($limit !== 0) {
            $fetch = $limit ?? self::MAX_ROWS;
            $mapper = $definition['row'];
            $number = 0;
            foreach ($query->limit($fetch)->get() as $model) {
                $rows[] = ['no' => ++$number] + $mapper($model);
            }
        }

        $summary = array_filter([$periodLabel, ...$definition['summary']]);

        return [
            'title'          => $definition['title'],
            'columns'        => ['no' => 'No'] + $definition['columns'],
            'rows'           => $rows,
            'total'          => $total,
            'filter_summary' => implode(' · ', $summary),
        ];
    }

    // ---------------------------------------------------------------------
    // Periode
    // ---------------------------------------------------------------------

    /** @return array{0: ?Carbon, 1: ?Carbon, 2: ?string} */
    private function period(array $filters): array
    {
        $mode = $filters['period'] ?? 'all';

        if ($mode === 'year' || $mode === 'month') {
            $year = (int) ($filters['year'] ?? 0);
            if ($year < 2000 || $year > 2100) {
                throw ValidationException::withMessages(['year' => ['Pilih tahun laporan.']]);
            }
            if ($mode === 'year') {
                return [Carbon::create($year)->startOfYear(), Carbon::create($year)->endOfYear(), "Tahun {$year}"];
            }
            $month = (int) ($filters['month'] ?? 0);
            if ($month < 1 || $month > 12) {
                throw ValidationException::withMessages(['month' => ['Pilih bulan laporan.']]);
            }
            $start = Carbon::create($year, $month)->startOfMonth();

            return [$start, $start->copy()->endOfMonth(), 'Bulan ' . self::MONTHS[$month] . " {$year}"];
        }

        if ($mode === 'range') {
            try {
                $start = Carbon::createFromFormat('Y-m-d', (string) ($filters['start_date'] ?? ''))->startOfDay();
                $end = Carbon::createFromFormat('Y-m-d', (string) ($filters['end_date'] ?? ''))->endOfDay();
            } catch (\Throwable) {
                throw ValidationException::withMessages(['start_date' => ['Isi tanggal awal dan akhir dengan lengkap.']]);
            }
            if ($start->greaterThan($end)) {
                throw ValidationException::withMessages(['end_date' => ['Tanggal akhir tidak boleh sebelum tanggal awal.']]);
            }

            return [$start, $end, 'Periode ' . $this->dateLabel($start) . ' s.d. ' . $this->dateLabel($end)];
        }

        return [null, null, 'Semua periode'];
    }

    private function applyPeriod(Builder $query, string $column, ?Carbon $from, ?Carbon $to): Builder
    {
        if ($from && $to) {
            $query->whereBetween($column, [$from, $to]);
        }

        return $query;
    }

    private function pick(array $filters, string $key, array $allowed): ?string
    {
        $value = $filters[$key] ?? null;
        if ($value === null || $value === '' || $value === 'all') {
            return null;
        }
        if (! in_array($value, $allowed, true)) {
            throw ValidationException::withMessages([$key => ['Pilihan filter tidak dikenal.']]);
        }

        return $value;
    }

    // ---------------------------------------------------------------------
    // Definisi laporan
    // ---------------------------------------------------------------------

    private function collections(array $filters, ?Carbon $from, ?Carbon $to): array
    {
        $status = $this->pick($filters, 'status', array_keys(self::COLLECTION_STATUS));
        $location = $filters['location'] ?? null;
        $location = $location === 'all' || $location === '' ? null : $location;
        $condition = $filters['condition'] ?? null;
        $condition = $condition === 'all' || $condition === '' ? null : $condition;

        $query = Collection::with('catalog:id,title,author_main,author_corporate,catalog_call_number')
            ->when($status, fn ($q) => $q->where('availability_status', $status))
            ->when($location, fn ($q) => $q->where('room_location_code', $location))
            ->when($condition, fn ($q) => $q->where('physical_condition', $condition))
            ->orderBy('procurement_date')->orderBy('id');
        $this->applyPeriod($query, 'procurement_date', $from, $to);

        return [
            'title'   => 'Laporan Data Koleksi Eksemplar',
            'query'   => $query,
            'summary' => [
                $status ? 'Status: ' . self::COLLECTION_STATUS[$status] : null,
                $location ? "Lokasi: {$location}" : null,
                $condition ? "Kondisi: {$condition}" : null,
            ],
            'columns' => [
                'barcode'     => 'Barcode',
                'title'       => 'Judul',
                'author'      => 'Pengarang',
                'call_number' => 'No. Panggil',
                'location'    => 'Lokasi Rak',
                'condition'   => 'Kondisi',
                'status'      => 'Status',
                'procured'    => 'Tgl Pengadaan',
            ],
            'row' => fn (Collection $c) => [
                'barcode'     => $c->barcode_no,
                'title'       => $c->catalog?->title,
                'author'      => $c->catalog?->author_main ?: $c->catalog?->author_corporate,
                'call_number' => $c->exemplar_call_number ?: $c->catalog?->catalog_call_number,
                'location'    => $c->room_location_code,
                'condition'   => $c->physical_condition,
                'status'      => self::COLLECTION_STATUS[$c->availability_status] ?? $c->availability_status,
                'procured'    => $this->dateLabel($c->procurement_date),
            ],
        ];
    }

    private function members(array $filters, ?Carbon $from, ?Carbon $to): array
    {
        $job = $this->pick($filters, 'job_category', array_keys(self::JOB_CATEGORIES));
        $status = $filters['member_status'] ?? null;
        $status = $status === 'all' || $status === '' ? null : $status;

        $query = Member::query()
            ->when($job, fn ($q) => $q->where('job_category', $job))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('created_at')->orderBy('id');
        $this->applyPeriod($query, 'created_at', $from, $to);

        return [
            'title'   => 'Laporan Data Anggota',
            'query'   => $query,
            'summary' => [
                $job ? 'Kategori: ' . self::JOB_CATEGORIES[$job] : null,
                $status ? "Status: {$status}" : null,
            ],
            'columns' => [
                'member_no'   => 'No. Anggota',
                'name'        => 'Nama',
                'category'    => 'Kategori',
                'institution' => 'Instansi / Sekolah',
                'phone'       => 'No. HP',
                'registered'  => 'Tgl Daftar',
                'valid_until' => 'Berlaku s.d.',
                'status'      => 'Status',
            ],
            'row' => fn (Member $m) => [
                'member_no'   => $m->member_no,
                'name'        => $m->name,
                'category'    => self::JOB_CATEGORIES[strtoupper((string) $m->job_category)] ?? $m->job_category,
                'institution' => $m->institution_name,
                'phone'       => $m->phone_number,
                'registered'  => $this->dateLabel($m->created_at),
                'valid_until' => $this->dateLabel($m->valid_until),
                'status'      => $m->status,
            ],
        ];
    }

    private function circulation(array $filters, ?Carbon $from, ?Carbon $to): array
    {
        $kind = $this->pick($filters, 'kind', array_keys(self::CIRCULATION_KINDS)) ?? 'loans';
        $book = fn (Loan $l) => trim(($l->collection?->catalog?->title ?? '-') . ' (' . ($l->collection?->barcode_no ?? '-') . ')');
        $borrower = fn (Loan $l) => trim(($l->member?->name ?? '-') . ' / ' . ($l->member?->member_no ?? '-'));
        $base = Loan::with(['collection:id,catalog_id,barcode_no', 'collection.catalog:id,title', 'member:id,name,member_no']);

        if ($kind === 'reservations') {
            $statuses = array_merge(array_keys(self::RESERVATION_STATUS), ['PICKED_UP']);
            $status = $this->pick($filters, 'reservation_status', $statuses);
            $query = $base->whereNotNull('reservation_code')
                ->when($status === 'PICKED_UP', fn ($q) => $q->whereIn('status', [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE, Loan::STATUS_RETURNED, Loan::STATUS_LOST]))
                ->when($status && $status !== 'PICKED_UP', fn ($q) => $q->where('status', $status))
                ->orderBy('created_at')->orderBy('id');
            $this->applyPeriod($query, 'created_at', $from, $to);

            return [
                'title'   => 'Laporan Reservasi Buku',
                'query'   => $query,
                'summary' => [$status ? 'Status: ' . (self::RESERVATION_STATUS[$status] ?? 'Sudah Diambil') : null],
                'columns' => [
                    'code'     => 'Kode Reservasi',
                    'book'     => 'Judul (Barcode)',
                    'member'   => 'Anggota',
                    'reserved' => 'Tgl Reservasi',
                    'deadline' => 'Batas Ambil',
                    'status'   => 'Status',
                ],
                'row' => fn (Loan $l) => [
                    'code'     => $l->reservation_code,
                    'book'     => $book($l),
                    'member'   => $borrower($l),
                    'reserved' => $this->dateLabel($l->created_at),
                    'deadline' => $this->dateLabel($l->pickup_deadline),
                    'status'   => self::RESERVATION_STATUS[$l->status] ?? 'Sudah Diambil',
                ],
            ];
        }

        if ($kind === 'returns') {
            $punctuality = $this->pick($filters, 'punctuality', ['on_time', 'late']);
            $query = $base->with('returnedByAdmin:id,name')
                ->where('status', Loan::STATUS_RETURNED)
                ->when($punctuality === 'late', fn ($q) => $q->whereColumn('return_date', '>', 'due_date'))
                ->when($punctuality === 'on_time', fn ($q) => $q->where(fn ($w) => $w->whereNull('due_date')->orWhereColumn('return_date', '<=', 'due_date')))
                ->orderBy('return_date')->orderBy('id');
            $this->applyPeriod($query, 'return_date', $from, $to);

            return [
                'title'   => 'Laporan Pengembalian Buku',
                'query'   => $query,
                'summary' => [$punctuality ? 'Ketepatan: ' . ($punctuality === 'late' ? 'Terlambat' : 'Tepat Waktu') : null],
                'columns' => [
                    'loan_number' => 'No. Transaksi',
                    'book'        => 'Judul (Barcode)',
                    'member'      => 'Peminjam',
                    'loan_date'   => 'Tgl Pinjam',
                    'due_date'    => 'Jatuh Tempo',
                    'return_date' => 'Tgl Kembali',
                    'punctuality' => 'Ketepatan',
                    'officer'     => 'Petugas',
                ],
                'row' => function (Loan $l) use ($book, $borrower) {
                    $late = $l->due_date && $l->return_date
                        ? max(0, (int) $l->due_date->copy()->startOfDay()->diffInDays($l->return_date->copy()->startOfDay(), false))
                        : 0;

                    return [
                        'loan_number' => $l->loan_number,
                        'book'        => $book($l),
                        'member'      => $borrower($l),
                        'loan_date'   => $this->dateLabel($l->loan_date),
                        'due_date'    => $this->dateLabel($l->due_date),
                        'return_date' => $this->dateLabel($l->return_date),
                        'punctuality' => $late > 0 ? "Terlambat {$late} hari" : 'Tepat waktu',
                        'officer'     => $l->returnedByAdmin?->name,
                    ];
                },
            ];
        }

        $loanStatus = $this->pick($filters, 'loan_status', ['active', 'overdue', 'returned', 'lost']);
        $today = now()->toDateString();
        $query = $base->with('createdByAdmin:id,name')
            ->whereNotNull('loan_date')
            ->whereIn('status', [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE, Loan::STATUS_RETURNED, Loan::STATUS_LOST])
            ->when($loanStatus === 'active', fn ($q) => $q->whereIn('status', [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE])->where('due_date', '>=', $today))
            ->when($loanStatus === 'overdue', fn ($q) => $q->whereIn('status', [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE])->where('due_date', '<', $today))
            ->when($loanStatus === 'returned', fn ($q) => $q->where('status', Loan::STATUS_RETURNED))
            ->when($loanStatus === 'lost', fn ($q) => $q->where('status', Loan::STATUS_LOST))
            ->orderBy('loan_date')->orderBy('id');
        $this->applyPeriod($query, 'loan_date', $from, $to);

        $labels = ['active' => 'Sedang Dipinjam', 'overdue' => 'Terlambat', 'returned' => 'Dikembalikan', 'lost' => 'Hilang'];

        return [
            'title'   => 'Laporan Peminjaman Buku',
            'query'   => $query,
            'summary' => [$loanStatus ? 'Status: ' . $labels[$loanStatus] : null],
            'columns' => [
                'loan_number' => 'No. Transaksi',
                'book'        => 'Judul (Barcode)',
                'member'      => 'Peminjam',
                'loan_date'   => 'Tgl Pinjam',
                'due_date'    => 'Jatuh Tempo',
                'status'      => 'Status',
                'extensions'  => 'Perpanjangan',
                'officer'     => 'Petugas',
            ],
            'row' => function (Loan $l) use ($book, $borrower, $today) {
                $status = match (true) {
                    $l->status === Loan::STATUS_RETURNED => 'Dikembalikan ' . $this->dateLabel($l->return_date),
                    $l->status === Loan::STATUS_LOST     => 'Hilang',
                    $l->due_date && $l->due_date->toDateString() < $today => 'Terlambat',
                    default                              => 'Sedang Dipinjam',
                };

                return [
                    'loan_number' => $l->loan_number,
                    'book'        => $book($l),
                    'member'      => $borrower($l),
                    'loan_date'   => $this->dateLabel($l->loan_date),
                    'due_date'    => $this->dateLabel($l->due_date),
                    'status'      => $status,
                    'extensions'  => $l->extension_count > 0 ? "{$l->extension_count}x" : '-',
                    'officer'     => $l->createdByAdmin?->name,
                ];
            },
        ];
    }

    private function lockers(array $filters, ?Carbon $from, ?Carbon $to): array
    {
        $status = $this->pick($filters, 'locker_status', array_keys(self::LOCKER_STATUS));

        $query = LockerLoan::with(['member:id,name,member_no', 'locker:id,locker_code', 'processedByAdmin:id,name'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('borrow_date')->orderBy('id');
        $this->applyPeriod($query, 'borrow_date', $from, $to);

        return [
            'title'   => 'Laporan Peminjaman Loker',
            'query'   => $query,
            'summary' => [$status ? 'Status: ' . self::LOCKER_STATUS[$status] : null],
            'columns' => [
                'loan_number' => 'No. Transaksi',
                'locker'      => 'No. Loker',
                'member'      => 'Peminjam',
                'deposit'     => 'Jaminan',
                'borrowed'    => 'Waktu Pinjam',
                'returned'    => 'Waktu Kembali',
                'status'      => 'Status',
                'officer'     => 'Petugas',
            ],
            'row' => fn (LockerLoan $l) => [
                'loan_number' => $l->loan_number,
                'locker'      => $l->locker?->locker_code,
                'member'      => trim(($l->member?->name ?? '-') . ' / ' . ($l->member?->member_no ?? '-')),
                'deposit'     => $l->deposit_type,
                'borrowed'    => $this->dateTimeLabel($l->borrow_date),
                'returned'    => $this->dateTimeLabel($l->return_date),
                'status'      => (self::LOCKER_STATUS[$l->status] ?? $l->status) . ($l->violation_note ? ": {$l->violation_note}" : ''),
                'officer'     => $l->processedByAdmin?->name,
            ],
        ];
    }

    private function guestbooks(array $filters, ?Carbon $from, ?Carbon $to): array
    {
        $visitType = $this->pick($filters, 'visit_type', ['MEMBER', 'NON_MEMBER', 'GROUP']);

        $query = Guestbook::query()
            // Data lama memakai INDIVIDUAL untuk pengunjung non-anggota
            ->when($visitType === 'NON_MEMBER', fn ($q) => $q->whereIn('visit_type', ['NON_MEMBER', 'INDIVIDUAL']))
            ->when($visitType && $visitType !== 'NON_MEMBER', fn ($q) => $q->where('visit_type', $visitType))
            ->orderBy('visit_date')->orderBy('id');
        $this->applyPeriod($query, 'visit_date', $from, $to);

        return [
            'title'   => 'Laporan Buku Tamu',
            'query'   => $query,
            'summary' => [$visitType ? 'Jenis kunjungan: ' . Guestbook::VISIT_TYPE_LABELS[$visitType] : null],
            'columns' => [
                'visited'     => 'Tanggal / Jam',
                'name'        => 'Nama',
                'institution' => 'Instansi',
                'type'        => 'Jenis Kunjungan',
                'people'      => 'Jumlah Orang',
                'purpose'     => 'Keperluan',
            ],
            'row' => fn (Guestbook $g) => [
                'visited'     => $this->dateTimeLabel($g->visit_date),
                'name'        => $g->visitor_name,
                'institution' => $g->institution_name,
                'type'        => Guestbook::VISIT_TYPE_LABELS[$g->visit_type] ?? $g->visit_type,
                'people'      => $g->visit_type === 'GROUP' ? (int) $g->total_personnel : 1,
                'purpose'     => $g->visit_purpose,
            ],
        ];
    }

    // ---------------------------------------------------------------------

    private function dateLabel($value): ?string
    {
        if (! $value) {
            return null;
        }
        $date = $value instanceof Carbon ? $value : Carbon::parse($value);

        return $date->day . ' ' . mb_substr(self::MONTHS[$date->month], 0, 3) . ' ' . $date->year;
    }

    private function dateTimeLabel($value): ?string
    {
        if (! $value) {
            return null;
        }
        $date = $value instanceof Carbon ? $value : Carbon::parse($value);

        return $this->dateLabel($date) . ' ' . $date->format('H:i');
    }
}
