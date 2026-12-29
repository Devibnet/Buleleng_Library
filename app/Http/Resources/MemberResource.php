<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $photo = $this->photo_url;

        // Cek kasus aktif di Keranjang Bermasalah
        $activeProblemsCount = $this->relationLoaded('memberCarts')
            ? $this->memberCarts->where('is_resolved', false)->count()
            : $this->memberCarts()->where('is_resolved', false)->count();

        $isProblematic = $activeProblemsCount > 0
            || str_contains(strtolower($this->status ?? ''), 'dibekukan')
            || str_contains(strtolower($this->status ?? ''), 'bermasalah');

        $status = $this->status ?: 'Aktif Bebas Pustaka';
        if ($activeProblemsCount > 0 && str_starts_with(strtolower($status), 'aktif')) {
            $status = 'Akses Dibekukan';
        }

        // Nomor identitas lengkap HANYA dikirim kepada anggota itu sendiri; petugas menerima versi tersamar
        $viewer = $request->user();
        $isSelf = $viewer instanceof \App\Models\Member && (int) $viewer->getKey() === (int) $this->id;

        return [
            'id'                    => $this->id,
            'member_no'             => $this->member_no,
            'nik'                   => $isSelf ? $this->nik : null,
            'nik_masked'            => $this->masked_identity_number,
            'has_identity_number'   => filled($this->nik_hash),
            'has_completed_data'    => $this->hasCompletedRegistration(),
            'name'                  => $this->name,
            'gender'                => $this->gender ?: 'L',
            'email'                 => $this->email,
            'phone_number'          => $this->phone_number,
            'job_category'          => $this->job_category,
            'institution'           => $this->institution_name,
            'institution_name'      => $this->institution_name,
            'max_loans'             => $this->max_loans ?: 3,
            'status'                => $status,
            'is_problematic'        => $isProblematic,
            'active_problems_count' => $activeProblemsCount,
            'valid_until'           => $this->valid_until ? (is_string($this->valid_until) ? $this->valid_until : $this->valid_until->format('Y-m-d')) : null,
            'photo_path'                    => $photo,
            'photo_url'                     => $photo,
            'ktp_photo_url'                 => $this->ktp_photo_url,
            'avatar'                        => $this->avatar,
            'place_of_birth'                => $this->place_of_birth,
            'date_of_birth'                 => $this->date_of_birth ? (is_string($this->date_of_birth) ? $this->date_of_birth : $this->date_of_birth->format('Y-m-d')) : null,
            'ktp_address'                   => $this->ktp_address,
            'residential_address'           => $this->residential_address,
            'ktp_verified_at'               => $this->ktp_verified_at ? $this->ktp_verified_at->toIso8601String() : null,
            'ktp_verified_by'               => $this->ktp_verified_by,
            'verification_rejection_reason' => $this->verification_rejection_reason,
            'must_change_password'          => (bool) $this->must_change_password,
            'activation_status'             => $this->activation_status ?? 'AKTIF',
            'activation_status_label'       => $this->activation_status_label ?? 'Aktif',
            'activation_sent_at'            => $this->activation_sent_at?->toIso8601String(),
            'activation_expires_at'         => $this->activation_expires_at?->toIso8601String(),
            'activation_verified_at'        => $this->activation_verified_at?->toIso8601String(),
            'activation_failed_reason'      => $this->activation_failed_reason,
            'identity_document_type'        => $this->identity_document_type,
            'identity_ocr_status'           => $this->identity_ocr_status,
            'identity_ocr_result'           => $this->identity_ocr_result,
            'identity_verified_via'         => $this->identity_verified_via,
            'verification_expires_at'       => $this->verification_expires_at?->toIso8601String(),
            'created_at'                    => $this->created_at ? $this->created_at->toIso8601String() : null,
        ];
    }
}
