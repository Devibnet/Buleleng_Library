<?php

namespace App\Services;

use App\Mail\LoanDueDateNotificationMail;
use App\Mail\ReservationReadyForPickupMail;
use App\Models\Catalog;
use App\Models\Collection;
use App\Models\Loan;
use App\Models\LoanExtension;
use App\Models\LoanRenewalRequest;
use App\Models\Member;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CirculationService
{
    /**
     * Hitung pickup_deadline H+N hari kerja (mengabaikan Sabtu dan Minggu)
     */
    public function calculatePickupDeadline(?Carbon $now = null): Carbon
    {
        $date = ($now ? $now->copy() : now());
        $pickupDays = min(max((int) get_setting('reservation_pickup_days', 3), 1), 14);
        $workingDaysAdded = 0;

        while ($workingDaysAdded < $pickupDays) {
            $date->addDay();
            if (! $date->isWeekend()) {
                $workingDaysAdded++;
            }
        }

        return $date->endOfDay();
    }

    /**
     * Kirim email pemberitahuan buku reservasi siap diambil di loket sirkulasi
     */
    public function sendReservationReadyEmail(Loan $loan): void
    {
        $loan->loadMissing(['member', 'collection.catalog']);
        $email = $loan->member?->email;

        if (empty($email)) {
            return;
        }

        try {
            Mail::to($email)->send(new ReservationReadyForPickupMail($loan));
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim email reservasi siap diambil ke {$email}: " . $e->getMessage());
        }
    }

    /**
     * Kirim email informasi peminjaman & tenggat pengembalian buku (due date)
     */
    public function sendLoanDueDateEmail(Loan $loan, string $type = LoanDueDateNotificationMail::TYPE_NEW_LOAN): void
    {
        $loan->loadMissing(['member', 'collection.catalog']);
        $email = $loan->member?->email;

        if (empty($email)) {
            return;
        }

        try {
            Mail::to($email)->send(new LoanDueDateNotificationMail($loan, $type));
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim email tenggat pinjam ({$type}) ke {$email}: " . $e->getMessage());
        }
    }

    /**
     * 1. FUNGSI MEMBER: Reservasi Buku Online (reserveBook)
     * - Status Awal: PENDING_CHECK
     * - Validasi kuota member & stok katalog
     * - Stok available_copies LANGSUNG berkurang (-1)
     * - pickup_deadline BELUM dihitung (dihitung setelah petugas konfirmasi READY_FOR_PICKUP)
     */
    public function reserveBook(int $memberId, int $bookId, ?int $operatorAdminId = null): Loan
    {
        return DB::transaction(function () use ($memberId, $bookId, $operatorAdminId) {
            $member = Member::where('id', $memberId)->lockForUpdate()->firstOrFail();

            // Validasi Kuota Member: Count('PENDING_CHECK' + 'READY_FOR_PICKUP' + 'RESERVED' + 'BORROWED') < max_borrow_qty
            $maxBorrowQty = (int) get_setting('max_borrow_qty', 3);
            $activeCount = Loan::where('member_id', $member->id)
                ->whereIn('status', [
                    Loan::STATUS_PENDING_CHECK,
                    Loan::STATUS_READY_FOR_PICKUP,
                    Loan::STATUS_RESERVED,
                    Loan::STATUS_BORROWED,
                    Loan::STATUS_OVERDUE
                ])
                ->count();

            if ($activeCount >= $maxBorrowQty) {
                throw new Exception("Batas maksimal peminjaman dan reservasi aktif adalah {$maxBorrowQty} buku. Saat ini Anda memiliki {$activeCount} transaksi aktif.");
            }

            // Validasi stok catalog
            $catalog = Catalog::where('id', $bookId)->lockForUpdate()->firstOrFail();

            // Koleksi yang semua eksemplarnya berakses "Tidak Dapat Dipinjam" / "Hanya Baca di Tempat"
            // tidak bisa direservasi sama sekali, berapa pun stok di rak
            $borrowableCopies = Collection::where('catalog_id', $catalog->id)
                ->where('is_quarantine', false)
                ->borrowable()
                ->count();
            if ($borrowableCopies === 0) {
                throw new Exception("Buku '{$catalog->title}' tidak dapat dipinjam maupun direservasi. Koleksi ini hanya dapat dibaca di tempat, di perpustakaan.");
            }

            if ($catalog->available_copies <= 0) {
                throw new Exception("Stok ketersediaan buku '{$catalog->title}' sedang kosong.");
            }

            // Cari eksemplar koleksi fisik AVAILABLE
            $collection = Collection::where('catalog_id', $catalog->id)
                ->where('availability_status', 'AVAILABLE')
                ->where('is_quarantine', false)
                ->borrowable()
                ->where(function ($q) {
                    $q->whereNull('physical_condition')
                      ->orWhereNotIn('physical_condition', ['Rusak', 'Rusak Ringan', 'Rusak Berat', 'Hilang']);
                })
                ->lockForUpdate()
                ->first();

            if (! $collection) {
                // Bisa karena eksemplar yang boleh dipinjam sedang keluar, rusak, atau yang tersisa hanya baca di tempat
                throw new Exception("Eksemplar '{$catalog->title}' yang dapat dipinjam sedang tidak tersedia untuk reservasi saat ini.");
            }

            // Set status ketersediaan koleksi menjadi PENDING_CHECK
            $collection->update(['availability_status' => 'PENDING_CHECK']);
            $catalog->recalculateCopies();

            // Buat record loans dengan status PENDING_CHECK (pickup_deadline = null)
            $loan = Loan::create([
                'loan_number'        => Loan::generateLoanNumber(),
                'reservation_code'   => Loan::generateReservationCode(),
                'member_id'          => $member->id,
                'collection_id'      => $collection->id,
                'status'             => Loan::STATUS_PENDING_CHECK,
                'pickup_deadline'    => null,
                'created_by_user_id' => $operatorAdminId,
            ]);

            return $loan;
        });
    }

    /**
     * 2. DASHBOARD OPERATOR: Get daftar reservasi pending yang perlu diambil di rak
     */
    public function getPendingReservations()
    {
        return Loan::with(['member', 'collection.catalog', 'createdByAdmin'])
            ->where('status', Loan::STATUS_PENDING_CHECK)
            ->latest()
            ->get();
    }

    /**
     * 3. DASHBOARD OPERATOR: Konfirmasi Fisik Buku Ada (confirmReady)
     * - Diubah ke status READY_FOR_PICKUP
     * - pickup_deadline (H+3 hari kerja) MULAI DIHITUNG dari titik ini
     */
    public function confirmReady($loanId, ?int $operatorAdminId = null): Loan
    {
        $loan = DB::transaction(function () use ($loanId, $operatorAdminId) {
            $loan = Loan::where(fn ($q) => $q->where('id', $loanId)->orWhere('reservation_code', $loanId))
                ->where('status', Loan::STATUS_PENDING_CHECK)
                ->lockForUpdate()
                ->first();

            if (! $loan) {
                throw new Exception("Transaksi reservasi pending dengan ID/Kode '{$loanId}' tidak ditemukan.");
            }

            $pickupDeadline = $this->calculatePickupDeadline(now());

            $loan->update([
                'status'             => Loan::STATUS_READY_FOR_PICKUP,
                'pickup_deadline'    => $pickupDeadline,
                'created_by_user_id' => $operatorAdminId ?? $loan->created_by_user_id,
            ]);

            if ($loan->collection) {
                $loan->collection->update(['availability_status' => 'READY_FOR_PICKUP']);
            }

            return $loan;
        });

        $this->sendReservationReadyEmail($loan);

        return $loan;
    }

    /**
     * 4. DASHBOARD OPERATOR: Tandai Buku Tidak Tersedia (markUnavailable)
     * - Reservasi diubah ke UNAVAILABLE, kuota anggota kembali
     * - Masih PENDING_CHECK (buku tidak ditemukan di rak): eksemplar menjadi MISSING ("perlu dicari"),
     *   tidak dihitung tersedia dan tidak bisa direservasi lagi sampai petugas menandainya ditemukan.
     * - Sudah READY_FOR_PICKUP (buku sudah di loket): eksemplar dikembalikan ke rak (AVAILABLE).
     */
    public function markUnavailable($loanId, ?string $reason = null, ?int $operatorAdminId = null): Loan
    {
        return DB::transaction(function () use ($loanId, $operatorAdminId) {
            $loan = Loan::where(fn ($q) => $q->where('id', $loanId)->orWhere('reservation_code', $loanId))
                ->whereIn('status', [Loan::STATUS_PENDING_CHECK, Loan::STATUS_READY_FOR_PICKUP])
                ->lockForUpdate()
                ->first();

            if (! $loan) {
                throw new Exception("Transaksi reservasi dengan ID/Kode '{$loanId}' tidak ditemukan.");
            }

            $notFoundOnShelf = $loan->status === Loan::STATUS_PENDING_CHECK;

            $loan->update([
                'status'             => Loan::STATUS_UNAVAILABLE,
                'created_by_user_id' => $operatorAdminId ?? $loan->created_by_user_id,
            ]);

            $collection = $loan->collection;
            if ($collection && in_array($collection->availability_status, ['PENDING_CHECK', 'READY_FOR_PICKUP', 'RESERVED'], true)) {
                $collection->update([
                    'availability_status' => $notFoundOnShelf ? Collection::STATUS_MISSING : 'AVAILABLE',
                ]);
            }
            $collection?->catalog?->recalculateCopies();

            return $loan;
        });
    }

    /**
     * Eksemplar berstatus MISSING ("perlu dicari") sudah ditemukan kembali: kembalikan ke rak.
     */
    public function markCollectionFound(int $loanId): Loan
    {
        return DB::transaction(function () use ($loanId) {
            $loan = Loan::whereNotNull('reservation_code')->with('collection.catalog')->find($loanId);
            $collection = $loan?->collection;

            if (! $collection) {
                throw new Exception('Eksemplar reservasi ini tidak ditemukan.');
            }

            $collection = Collection::where('id', $collection->id)->lockForUpdate()->first();

            if ($collection->availability_status !== Collection::STATUS_MISSING) {
                throw new Exception("Eksemplar {$collection->barcode_no} tidak sedang berstatus perlu dicari.");
            }

            $collection->update(['availability_status' => 'AVAILABLE']);
            $collection->catalog?->recalculateCopies();

            return $loan->fresh(['collection.catalog']);
        });
    }

    /**
     * 2a. FUNGSI OPERATOR: Peminjaman Langsung di Loket (processDirectBorrow)
     * - Validasi kuota & stok
     * - Buat record status = 'BORROWED', borrow_date = now, due_date = +7 hari
     * - Kurangi available_copies (-1)
     */
    public function processDirectBorrow(string $memberNo, string $bookBarcode, ?int $operatorAdminId = null, int $durationDays = 7): Loan
    {
        $loan = DB::transaction(function () use ($memberNo, $bookBarcode, $operatorAdminId, $durationDays) {
            $member = Member::where('member_no', $memberNo)
                ->orWhere('id', $memberNo)
                ->lockForUpdate()
                ->first();

            if (! $member) {
                throw new Exception("Anggota dengan nomor/ID '{$memberNo}' tidak ditemukan.");
            }

            // Validasi Kuota Member: reservasi aktif + pinjaman aktif < max_borrow_qty
            $maxBorrowQty = (int) get_setting('max_borrow_qty', 3);
            $activeCount = Loan::where('member_id', $member->id)
                ->whereIn('status', [
                    Loan::STATUS_PENDING_CHECK,
                    Loan::STATUS_READY_FOR_PICKUP,
                    Loan::STATUS_RESERVED,
                    Loan::STATUS_BORROWED,
                    Loan::STATUS_OVERDUE,
                ])
                ->count();

            if ($activeCount >= $maxBorrowQty) {
                throw new Exception("Batas maksimal peminjaman dan reservasi aktif adalah {$maxBorrowQty} buku. Anggota {$member->name} saat ini memiliki {$activeCount} transaksi aktif.");
            }

            // Cari koleksi fisik berdasarkan barcode
            $collection = Collection::where('barcode_no', $bookBarcode)
                ->lockForUpdate()
                ->first();

            if (! $collection) {
                throw new Exception("Buku dengan barcode '{$bookBarcode}' tidak ditemukan.");
            }

            if ($collection->is_quarantine) {
                throw new Exception("Buku ini sedang dalam masa karantina.");
            }

            if ($collection->availability_status !== 'AVAILABLE') {
                throw new Exception("Buku ini sedang tidak tersedia (Status: {$collection->availability_status}).");
            }

            if (in_array(strtolower($collection->physical_condition ?? 'baik'), ['rusak', 'rusak ringan', 'rusak berat', 'hilang'])) {
                throw new Exception("Eksemplar buku ini tidak dapat dipinjam karena kondisi fisik: {$collection->physical_condition}.");
            }

            $catalog = Catalog::where('id', $collection->catalog_id)->lockForUpdate()->firstOrFail();

            if ($catalog->available_copies <= 0) {
                throw new Exception("Stok ketersediaan katalog buku '{$catalog->title}' sudah habis.");
            }

            // Set status ketersediaan koleksi menjadi BORROWED
            $collection->update(['availability_status' => 'BORROWED']);
            $catalog->recalculateCopies();

            // Buat record status = BORROWED, borrow_date = now, due_date = +loan_duration_days
            $loanDays = $durationDays ?: (int) get_setting('loan_duration_days', 7);
            $loan = Loan::create([
                'loan_number'        => Loan::generateLoanNumber(),
                'member_id'          => $member->id,
                'collection_id'      => $collection->id,
                'borrow_date'        => now(),
                'loan_date'          => now()->toDateString(),
                'due_date'           => now()->addDays($loanDays)->toDateString(),
                'status'             => Loan::STATUS_BORROWED,
                'created_by_user_id' => $operatorAdminId,
            ]);

            return $loan;
        });

        $this->sendLoanDueDateEmail($loan, LoanDueDateNotificationMail::TYPE_NEW_LOAN);

        return $loan;
    }

    /**
     * 2b. FUNGSI OPERATOR: Konfirmasi Pengambilan Reservasi (confirmPickup)
     * - Cari transaksi status == 'RESERVED'
     * - Ubah status = 'BORROWED', borrow_date = now, due_date = +7 hari
     * - Stok TIDAK berkurang lagi (karena sudah berkurang saat reservasi)
     */
    public function confirmPickup(string $reservationCode, ?int $operatorAdminId = null, int $durationDays = 7): Loan
    {
        $loan = DB::transaction(function () use ($reservationCode, $operatorAdminId, $durationDays) {
            $loan = Loan::where('reservation_code', $reservationCode)
                ->whereIn('status', [Loan::STATUS_READY_FOR_PICKUP, Loan::STATUS_RESERVED, Loan::STATUS_PENDING_CHECK])
                ->lockForUpdate()
                ->first();

            if (! $loan) {
                throw new Exception("Kode reservasi '{$reservationCode}' tidak ditemukan atau statusnya tidak aktif.");
            }

            // Cek jika sudah melewati pickup_deadline
            if ($loan->pickup_deadline && now()->greaterThan($loan->pickup_deadline)) {
                $this->cancelExpiredLoan($loan);
                throw new Exception("Reservasi '{$reservationCode}' telah melewati batas waktu tenggat pengambilan (EXPIRED).");
            }

            $loanDays = $durationDays ?: (int) get_setting('loan_duration_days', 7);

            // Ubah status = BORROWED, borrow_date = now, due_date = +loan_duration_days
            $loan->update([
                'status'             => Loan::STATUS_BORROWED,
                'borrow_date'        => now(),
                'loan_date'          => now()->toDateString(),
                'due_date'           => now()->addDays($loanDays)->toDateString(),
                'created_by_user_id' => $operatorAdminId ?? $loan->created_by_user_id,
            ]);

            if ($loan->collection) {
                $loan->collection->update(['availability_status' => 'BORROWED']);
                if ($loan->collection->catalog) {
                    $loan->collection->catalog->recalculateCopies();
                }
            }

            return $loan;
        });

        $this->sendLoanDueDateEmail($loan, LoanDueDateNotificationMail::TYPE_NEW_LOAN);

        return $loan;
    }

    /**
     * 2c. FUNGSI OPERATOR: Pengembalian Buku (processReturn)
     * - Cari transaksi status == 'BORROWED' / 'OVERDUE'
     * - Hitung jumlah hari terlambat jika now() > due_date (DAPD Buleleng tidak memberlakukan denda)
     * - Ubah status = 'RETURNED', return_date = now
     * - Kelola kondisi fisik dan status ketersediaan eksemplar (jika rusak -> karantina)
     */
    public function processReturn(
        string $memberNo,
        string $bookBarcode,
        ?int $operatorAdminId = null,
        ?string $condition = 'Baik',
        ?string $quarantineReason = null,
        ?string $notes = null
    ): Loan {
        return DB::transaction(function () use ($memberNo, $bookBarcode, $operatorAdminId, $condition, $quarantineReason, $notes) {
            $member = Member::where('member_no', $memberNo)
                ->orWhere('id', $memberNo)
                ->first();

            if (! $member) {
                throw new Exception("Anggota dengan nomor/ID '{$memberNo}' tidak ditemukan.");
            }

            $collection = Collection::where('barcode_no', $bookBarcode)->first();

            if (! $collection) {
                throw new Exception("Buku dengan barcode '{$bookBarcode}' tidak ditemukan.");
            }

            $loan = Loan::where('member_id', $member->id)
                ->where('collection_id', $collection->id)
                ->whereIn('status', [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE])
                ->lockForUpdate()
                ->first();

            if (! $loan) {
                throw new Exception("Transaksi peminjaman aktif tidak ditemukan untuk anggota '{$member->name}' dan barcode '{$bookBarcode}'.");
            }

            $today = now()->startOfDay();
            $dueDate = $loan->due_date ? $loan->due_date->startOfDay() : $today;
            $lateDays = 0;

            if ($today->greaterThan($dueDate)) {
                $lateDays = (int) $dueDate->diffInDays($today);
            }

            // Ubah status loan = RETURNED, set return_date = now
            $loan->update([
                'status'              => Loan::STATUS_RETURNED,
                'return_date'         => now()->toDateString(),
                'late_days'           => $lateDays,
                'returned_by_user_id' => $operatorAdminId,
            ]);

            $cond = $condition ?: 'Baik';
            $isDamaged = in_array(strtolower($cond), ['rusak', 'rusak ringan', 'rusak berat', 'hilang', 'damaged']);

            if ($isDamaged) {
                // Buku rusak: hanya eksemplar ini yang masuk karantina!
                $collection->update([
                    'availability_status' => 'QUARANTINED',
                    'physical_condition'  => $cond,
                    'is_quarantine'       => true,
                    'quarantine_reason'   => $quarantineReason ?: 'Buku dikembalikan dalam kondisi ' . $cond,
                    'quarantine_notes'    => $notes,
                ]);
            } else {
                // Buku kondisi baik: status ketersediaan kembali AVAILABLE
                $collection->update([
                    'availability_status' => 'AVAILABLE',
                    'physical_condition'  => 'Baik',
                    'is_quarantine'       => false,
                    'quarantine_reason'   => null,
                    'quarantine_notes'    => null,
                ]);
            }

            // Hitung ulang ketersediaan stok fisik katalog
            if ($collection->catalog) {
                $collection->catalog->recalculateCopies();
            }

            return $loan;
        });
    }

    /** Lama satu kali perpanjangan, sama dengan lama pinjam di Pengaturan Website. */
    public function renewalDays(): int
    {
        return min(max((int) get_setting('loan_duration_days', 7), 1), 30);
    }

    /**
     * Alasan pinjaman tidak bisa diperpanjang, atau null bila boleh.
     * `$asOf`: tanggal yang dipakai untuk cek keterlambatan. Untuk pengajuan anggota dipakai tanggal
     * pengajuannya, supaya anggota yang mengajukan tepat waktu tidak dirugikan bila petugas baru
     * memutuskan setelah jatuh tempo.
     */
    public function renewalBlockReason(Loan $loan, ?Carbon $asOf = null): ?string
    {
        if (! in_array($loan->status, [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE], true)) {
            return 'Pinjaman ini sudah tidak aktif.';
        }

        $maxRenewals = min(max((int) get_setting('max_renewals', 1), 0), 5);
        if ($maxRenewals === 0) {
            return 'Perpanjangan pinjaman sedang tidak dibuka.';
        }
        if ($loan->extension_count >= $maxRenewals) {
            return "Batas maksimal perpanjangan adalah {$maxRenewals} kali.";
        }

        $checkDate = ($asOf ?? now())->copy()->startOfDay();
        if ($loan->due_date && $checkDate->greaterThan($loan->due_date->copy()->startOfDay())) {
            return 'Peminjaman yang sudah terlambat tidak dapat diperpanjang.';
        }

        return null;
    }

    /**
     * Geser jatuh tempo pinjaman yang sudah dikunci (lockForUpdate) di dalam transaksi.
     * Bila jatuh tempo lama sudah lewat (pengajuan disetujui terlambat), hitungan dimulai dari hari ini.
     */
    private function applyRenewal(Loan $loan, int $extensionDays, ?int $adminId): Loan
    {
        $today = now()->startOfDay();
        $previousDue = $loan->due_date ? $loan->due_date->copy()->startOfDay() : $today;
        $newDueDate = ($previousDue->lessThan($today) ? $today : $previousDue)->copy()->addDays($extensionDays);

        $loan->update([
            'due_date'        => $newDueDate->toDateString(),
            'extension_count' => $loan->extension_count + 1,
            'status'          => Loan::STATUS_BORROWED,
        ]);

        if ($adminId) {
            LoanExtension::create([
                'loan_id'              => $loan->id,
                'previous_due_date'    => $previousDue->toDateString(),
                'new_due_date'         => $newDueDate->toDateString(),
                'extension_date'       => $today->toDateString(),
                'processed_by_user_id' => $adminId,
            ]);
        }

        return $loan;
    }

    /**
     * 2d. FUNGSI OPERATOR: Perpanjangan Masa Pinjam di loket (processRenewal)
     * Pengajuan anggota yang masih menunggu untuk pinjaman ini ikut dianggap disetujui.
     */
    public function processRenewal(string $bookBarcode, int $extensionDays = 7, ?int $adminId = null): Loan
    {
        $loan = DB::transaction(function () use ($bookBarcode, $extensionDays, $adminId) {
            $collection = Collection::where('barcode_no', $bookBarcode)->first();

            if (! $collection) {
                throw new Exception("Buku dengan barcode '{$bookBarcode}' tidak ditemukan.");
            }

            $loan = Loan::where('collection_id', $collection->id)
                ->whereIn('status', [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE])
                ->lockForUpdate()
                ->first();

            if (! $loan) {
                throw new Exception("Transaksi peminjaman aktif tidak ditemukan untuk buku dengan barcode '{$bookBarcode}'.");
            }

            if ($reason = $this->renewalBlockReason($loan)) {
                throw new Exception($reason);
            }

            $this->applyRenewal($loan, $extensionDays, $adminId);

            $loan->renewalRequests()->pending()->update([
                'status'              => LoanRenewalRequest::STATUS_APPROVED,
                'new_due_date'        => $loan->due_date->toDateString(),
                'decided_by_admin_id' => $adminId,
                'decided_at'          => now(),
            ]);

            return $loan;
        });

        $this->sendLoanDueDateEmail($loan, LoanDueDateNotificationMail::TYPE_RENEWAL);

        return $loan;
    }

    /**
     * 2e. FUNGSI MEMBER: Ajukan perpanjangan dari halaman Pinjaman Saya.
     * `$days`: jumlah hari yang diminta anggota, 1 sampai renewalDays().
     * Jatuh tempo belum berubah sampai petugas menyetujui di Daftar Peminjaman.
     */
    public function requestRenewal(Member $member, int $loanId, int $days): LoanRenewalRequest
    {
        $maxDays = $this->renewalDays();
        if ($days < 1 || $days > $maxDays) {
            throw new Exception("Lama perpanjangan harus antara 1 sampai {$maxDays} hari.");
        }

        return DB::transaction(function () use ($member, $loanId, $days) {
            $loan = Loan::where('id', $loanId)
                ->where('member_id', $member->id)
                ->lockForUpdate()
                ->first();

            if (! $loan) {
                throw new Exception('Pinjaman tidak ditemukan di akun Anda.');
            }

            if ($loan->renewalRequests()->pending()->exists()) {
                throw new Exception('Pengajuan perpanjangan buku ini sedang menunggu persetujuan petugas.');
            }

            if ($reason = $member->circulationBlockReason() ?? $this->renewalBlockReason($loan)) {
                throw new Exception($reason);
            }

            return LoanRenewalRequest::create([
                'loan_id'             => $loan->id,
                'member_id'           => $member->id,
                'status'              => LoanRenewalRequest::STATUS_PENDING,
                'due_date_at_request' => $loan->due_date?->toDateString() ?? now()->toDateString(),
                'requested_days'      => $days,
            ]);
        });
    }

    /** 2f. FUNGSI OPERATOR: Setujui pengajuan perpanjangan anggota. */
    public function approveRenewalRequest(int $requestId, int $adminId): LoanRenewalRequest
    {
        $request = DB::transaction(function () use ($requestId, $adminId) {
            $request = $this->lockPendingRenewalRequest($requestId);
            $loan = Loan::where('id', $request->loan_id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->renewalBlockReason($loan, $request->created_at)) {
                throw new Exception($reason);
            }

            $this->applyRenewal($loan, $request->requested_days ?: $this->renewalDays(), $adminId);

            $request->update([
                'status'              => LoanRenewalRequest::STATUS_APPROVED,
                'new_due_date'        => $loan->due_date->toDateString(),
                'decided_by_admin_id' => $adminId,
                'decided_at'          => now(),
            ]);

            return $request->setRelation('loan', $loan);
        });

        $this->sendLoanDueDateEmail($request->loan, LoanDueDateNotificationMail::TYPE_RENEWAL);

        return $request;
    }

    /** 2g. FUNGSI OPERATOR: Tolak pengajuan perpanjangan; alasannya tampil di Pinjaman Saya. */
    public function rejectRenewalRequest(int $requestId, int $adminId, string $reason): LoanRenewalRequest
    {
        return DB::transaction(function () use ($requestId, $adminId, $reason) {
            $request = $this->lockPendingRenewalRequest($requestId);

            $request->update([
                'status'              => LoanRenewalRequest::STATUS_REJECTED,
                'decided_by_admin_id' => $adminId,
                'decided_at'          => now(),
                'rejection_reason'    => $reason,
            ]);

            return $request->load('loan');
        });
    }

    private function lockPendingRenewalRequest(int $requestId): LoanRenewalRequest
    {
        $request = LoanRenewalRequest::where('id', $requestId)->lockForUpdate()->first();

        if (! $request) {
            throw new Exception('Pengajuan perpanjangan tidak ditemukan.');
        }
        if ($request->status !== LoanRenewalRequest::STATUS_PENDING) {
            throw new Exception('Pengajuan ini sudah diputuskan atau dibatalkan.');
        }

        return $request;
    }

    /**
     * 3. AUTOMATION: Pembatalan Reservasi Expired (handleExpiredReservations)
     * - Cari transaksi RESERVED dengan pickup_deadline < now()
     * - Ubah status = 'EXPIRED'
     * - Tambahkan available_copies (+1)
     */
    public function handleExpiredReservations(): int
    {
        $expiredLoans = Loan::whereIn('status', [Loan::STATUS_RESERVED, Loan::STATUS_READY_FOR_PICKUP])
            ->whereNotNull('pickup_deadline')
            ->where('pickup_deadline', '<', now())
            ->get();

        $count = 0;
        foreach ($expiredLoans as $loan) {
            DB::transaction(function () use ($loan) {
                $this->cancelExpiredLoan($loan);
            });
            $count++;
        }

        return $count;
    }

    /**
     * FUNGSI MEMBER: Batalkan reservasi milik sendiri (PENDING_CHECK / READY_FOR_PICKUP)
     * - Status menjadi CANCELLED dan eksemplar dikembalikan ke rak (AVAILABLE)
     */
    public function cancelReservation(int $memberId, int $loanId): Loan
    {
        return DB::transaction(function () use ($memberId, $loanId) {
            $loan = Loan::where('id', $loanId)
                ->where('member_id', $memberId)
                ->whereNotNull('reservation_code')
                ->lockForUpdate()
                ->first();

            if (! $loan) {
                throw new Exception('Reservasi tidak ditemukan.');
            }

            if (! in_array($loan->status, [Loan::STATUS_PENDING_CHECK, Loan::STATUS_READY_FOR_PICKUP], true)) {
                throw new Exception("Reservasi {$loan->reservation_code} tidak dapat dibatalkan (Status: {$loan->status}).");
            }

            $loan->update(['status' => Loan::STATUS_CANCELLED]);
            $this->releaseReservedCollection($loan);

            return $loan;
        });
    }

    /**
     * Kembalikan eksemplar ke rak (AVAILABLE) hanya jika eksemplar masih "dipegang" oleh reservasi.
     * Eksemplar yang sudah dipinjam transaksi lain atau masuk karantina tidak boleh ikut berubah.
     */
    protected function releaseReservedCollection(Loan $loan): void
    {
        $collection = $loan->collection;
        if (! $collection) {
            return;
        }

        if (in_array($collection->availability_status, ['PENDING_CHECK', 'READY_FOR_PICKUP', 'RESERVED'], true)) {
            $collection->update(['availability_status' => 'AVAILABLE']);
        }

        $collection->catalog?->recalculateCopies();
    }

    /**
     * Helper internal untuk membatalkan reservasi expired dan merestorasi stok
     */
    protected function cancelExpiredLoan(Loan $loan): void
    {
        $loan->update(['status' => Loan::STATUS_EXPIRED]);
        $this->releaseReservedCollection($loan);
    }
}
