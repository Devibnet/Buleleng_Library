<?php

namespace App\Services;

use App\Exceptions\BackgroundTaskRejected;
use App\Models\Admin;
use App\Models\LockedIdentityNumber;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Terima / tolak pendaftar yang menunggu verifikasi tatap muka (Entri Anggota).
 *
 * Pemeriksaan dijalankan dua kali: langsung saat petugas menekan tombol (agar kesalahan langsung tampil)
 * dan sekali lagi di worker (agar keputusan dua petugas pada pendaftar yang sama tidak bertabrakan).
 * Penolakan aturan dilempar sebagai BackgroundTaskRejected.
 */
class MemberVerificationService
{
    public function __construct(private readonly AdminActivityLogger $activityLogger)
    {
    }

    public function assertPending(Member $member): void
    {
        if ($member->status !== Member::STATUS_PENDING) {
            throw new BackgroundTaskRejected('Pendaftaran ini tidak sedang menunggu verifikasi. Mungkin sudah diputuskan petugas lain.');
        }
    }

    /**
     * Periksa nomor kartu yang diketik petugas. Mengembalikan nomor koreksi bila berbeda dari data pendaftaran,
     * atau null bila sama.
     */
    public function checkApproval(Member $member, ?string $typedNumber): ?string
    {
        $this->assertPending($member);

        $kind = Member::identityNumberKind($member->identity_document_type);
        $label = Member::IDENTITY_NUMBER_RULES[$kind]['label'];

        // Petugas tidak melihat nomor yang didaftarkan. Ia mengetik nomor dari kartu asli; bila berbeda dengan
        // data pendaftaran, nomor ketikan petugas yang dipakai (koreksi).
        if (trim((string) $typedNumber) === '') {
            throw new BackgroundTaskRejected("Ketik {$label} sesuai kartu asli pemohon untuk memverifikasi.");
        }

        $nik = Member::normalizeIdentityNumber($kind, $typedNumber);
        if ($error = Member::identityNumberError($kind, $nik)) {
            throw new BackgroundTaskRejected($error);
        }

        if (LockedIdentityNumber::isLocked($kind, $nik)) {
            throw new BackgroundTaskRejected(LockedIdentityNumber::lockedMessageForStaff($kind));
        }

        if ($member->identityNumberMatches($nik)) {
            return null;
        }

        // Akun lain yang juga masih menunggu verifikasi tidak dihitung (nomornya belum terbukti)
        $owner = Member::notPendingCounter()->withIdentityNumber($kind, $nik)->where('id', '!=', $member->id)->first();
        if ($owner) {
            throw new BackgroundTaskRejected("{$label} " . Member::maskIdentityNumber($nik) . " sudah dipakai anggota lain: {$owner->name} ({$owner->member_no}). Periksa kembali kartu asli pendaftar.");
        }

        return $nik;
    }

    /** @return string pesan hasil untuk petugas */
    public function approve(int $memberId, ?string $typedNumber, Admin $admin, Request $request): string
    {
        return DB::transaction(function () use ($memberId, $typedNumber, $admin, $request) {
            $member = Member::whereKey($memberId)->lockForUpdate()->first();
            if (! $member) {
                throw new BackgroundTaskRejected('Data pendaftar sudah tidak ada. Mungkin sudah ditolak petugas lain.');
            }

            $correctedNik = $this->checkApproval($member, $typedNumber);
            $label = Member::IDENTITY_NUMBER_RULES[Member::identityNumberKind($member->identity_document_type)]['label'];

            // Pendaftaran lama: hapus fisik foto KTP dari storage demi perlindungan privasi UU PDP
            $this->purgeKtpPhoto($member->ktp_photo_path);

            $before = $member->nik;
            $member->update([
                'nik'                           => $correctedNik ?? $member->nik,
                'status'                        => 'Aktif Bebas Pustaka',
                'ktp_photo_path'                => null,
                'identity_ocr_result'           => null,
                'ktp_verified_at'               => now(),
                'ktp_verified_by'               => $admin->id,
                'identity_verified_via'         => Member::VERIFIED_COUNTER,
                'verification_expires_at'       => null,
                'verification_rejection_reason' => null,
                'valid_until'                   => $member->valid_until ?: now()->addYears(5),
                'max_loans'                     => 3,
            ]);

            if ($correctedNik) {
                Log::info("Petugas mengoreksi {$label} anggota saat verifikasi tatap muka", [
                    'admin_id'  => $admin->id,
                    'member_id' => $member->id,
                    'nik_lama'  => Member::maskIdentityNumber($before),
                    'nik_baru'  => Member::maskIdentityNumber($correctedNik),
                ]);
            }

            $this->activityLogger->log(
                $request,
                $admin,
                'member_approved',
                $member,
                ['status' => ['from' => Member::STATUS_PENDING, 'to' => 'Aktif Bebas Pustaka']],
                "Verifikasi tatap muka disetujui untuk anggota {$member->name} ({$member->member_no}).",
                null,
                'Keanggotaan'
            );

            return $correctedNik
                ? "Keanggotaan {$member->name} diverifikasi. {$label} telah dikoreksi sesuai kartu asli."
                : "Keanggotaan {$member->name} berhasil diverifikasi dan akun kini aktif.";
        });
    }

    /** @return string pesan hasil untuk petugas */
    public function reject(int $memberId, string $reason, Admin $admin, Request $request): string
    {
        return DB::transaction(function () use ($memberId, $reason, $admin, $request) {
            $member = Member::whereKey($memberId)->lockForUpdate()->first();
            if (! $member) {
                throw new BackgroundTaskRejected('Data pendaftar sudah tidak ada. Mungkin sudah ditolak petugas lain.');
            }
            $this->assertPending($member);

            $name = $member->name;
            $memberNo = $member->member_no;

            // Pengaman: akun yang sudah punya riwayat peminjaman tidak dihapus (riwayat sirkulasi ikut terhapus
            // bila akunnya dihapus). Akun seperti ini hanya ditandai Ditolak.
            if ($member->loans()->exists()) {
                $this->purgeKtpPhoto($member->ktp_photo_path);
                $member->update([
                    'status'                        => 'Ditolak',
                    'ktp_photo_path'                => null,
                    'identity_ocr_result'           => null,
                    'identity_verified_via'         => null,
                    'verification_expires_at'       => null,
                    'verification_rejection_reason' => $reason,
                    'ktp_verified_at'               => now(),
                    'ktp_verified_by'               => $admin->id,
                ]);

                return "Pendaftaran {$name} ditolak. Akun tidak dihapus karena memiliki riwayat peminjaman.";
            }

            $member->deleteRegistration();

            Log::info('Pendaftaran anggota ditolak petugas dan akun dihapus', [
                'admin_id'      => $admin->id,
                'member_id'     => $member->id,
                'member_no'     => $memberNo,
                'document_type' => $member->identity_document_type,
                'reason'        => $reason,
            ]);

            $this->activityLogger->log(
                $request,
                $admin,
                'member_rejected',
                $member,
                ['status' => ['from' => Member::STATUS_PENDING, 'to' => 'Ditolak'], 'reason' => ['from' => null, 'to' => $reason]],
                "Verifikasi ditolak untuk pendaftar {$name}. Alasan: {$reason}",
                ['id' => $member->id, 'name' => $name, 'username' => $memberNo, 'role' => 'Anggota'],
                'Keanggotaan'
            );

            return "Pendaftaran {$name} ({$memberNo}) ditolak dan akunnya telah dihapus.";
        });
    }

    private function purgeKtpPhoto(?string $path): void
    {
        if (empty($path)) {
            return;
        }

        $relativePath = preg_replace('#^/?storage/#', '', $path);
        if (Storage::disk('public')->exists($relativePath)) {
            Storage::disk('public')->delete($relativePath);
        }
    }
}
