<?php

namespace App\OpenApi\SuperAdmin;

use OpenApi\Attributes as OA;

class MemberAndProblemCartDocs
{
    #[OA\Get(
        path: '/api/v1/admin/members',
        operationId: 'sa_members_index',
        summary: 'Daftar Anggota Perpustakaan dengan Pencarian & Filter',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'job_category', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['all', 'UMUM', 'PELAJAR', 'MAHASISWA'])),
            new OA\Parameter(name: 'activation_status', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', default: 'aktif')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10)),
        ],
        responses: [new OA\Response(response: 200, description: 'Daftar anggota beserta meta paginasi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersIndex(): void {}

    #[OA\Get(
        path: '/api/v1/admin/members/pending-verifications',
        operationId: 'sa_members_pending_verifications',
        summary: 'Daftar Pendaftar Anggota yang Menunggu Verifikasi KTP/KIA',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Daftar anggota pending verifikasi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersPendingVerifications(): void {}

    #[OA\Get(
        path: '/api/v1/admin/members/next-number',
        operationId: 'sa_members_next_number',
        summary: 'Ambil Nomor Anggota Otomatis Berikutnya',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Nomor anggota berikutnya', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersNextNumber(): void {}

    #[OA\Get(
        path: '/api/v1/admin/members/export',
        operationId: 'sa_members_export',
        summary: 'Ekspor Data Anggota (Excel/CSV)',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Berkas ekspor anggota')]
    )]
    public function membersExport(): void {}

    #[OA\Post(
        path: '/api/v1/admin/members',
        operationId: 'sa_members_store',
        summary: 'Entri Anggota Baru di Loket (Mengirim Email Aktivasi 24 Jam)',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'place_of_birth', 'date_of_birth', 'job_category', 'institution_name', 'phone_number', 'ktp_address', 'residential_address', 'gender', 'nik', 'email'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'member_no', type: 'string', nullable: true),
                    new OA\Property(property: 'nik', type: 'string', description: '16 digit NIK/KIA', example: '5108010101000001'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'pemustaka@example.test'),
                    new OA\Property(property: 'gender', type: 'string', enum: ['L', 'P']),
                    new OA\Property(property: 'place_of_birth', type: 'string'),
                    new OA\Property(property: 'date_of_birth', type: 'string', format: 'date'),
                    new OA\Property(property: 'job_category', type: 'string', enum: ['UMUM', 'PELAJAR', 'MAHASISWA']),
                    new OA\Property(property: 'institution_name', type: 'string'),
                    new OA\Property(property: 'phone_number', type: 'string'),
                    new OA\Property(property: 'ktp_address', type: 'string'),
                    new OA\Property(property: 'residential_address', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Anggota berhasil didaftarkan & email aktivasi dikirim', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal atau NIK terkunci/duplikat', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function membersStore(): void {}

    #[OA\Get(
        path: '/api/v1/admin/members/{id}',
        operationId: 'sa_members_show',
        summary: 'Detail Data Anggota',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Detail anggota berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersShow(): void {}

    #[OA\Put(
        path: '/api/v1/admin/members/{id}',
        operationId: 'sa_members_update',
        summary: 'Perbarui Data Anggota',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')),
        responses: [new OA\Response(response: 200, description: 'Data anggota diperbarui', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersUpdate(): void {}

    #[OA\Post(
        path: '/api/v1/admin/members/bulk-extend',
        operationId: 'sa_members_bulk_extend',
        summary: 'Perpanjang Masa Berlaku Kartu Anggota Secara Massal (+5 Tahun)',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['ids'],
                properties: [new OA\Property(property: 'ids', type: 'array', items: new OA\Items(type: 'integer'))]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Masa berlaku anggota terpilih diperpanjang', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersBulkExtend(): void {}

    #[OA\Post(
        path: '/api/v1/admin/members/{id}/approve-ktp',
        operationId: 'sa_members_approve_ktp',
        summary: 'Setujui Verifikasi Dokumen KTP/KIA Pendaftar',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Pendaftaran disetujui dan akun aktif', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersApproveKtp(): void {}

    #[OA\Post(
        path: '/api/v1/admin/members/{id}/reject-ktp',
        operationId: 'sa_members_reject_ktp',
        summary: 'Tolak Verifikasi Dokumen KTP/KIA Pendaftar',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['reason'],
                properties: [new OA\Property(property: 'reason', type: 'string', maxLength: 500, example: 'Foto KTP buram dan tidak terbaca.')]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Pendaftaran ditolak dengan alasan tercatat', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersRejectKtp(): void {}

    #[OA\Post(
        path: '/api/v1/admin/members/{id}/check-identity',
        operationId: 'sa_members_check_identity',
        summary: 'Verifikasi Ulang Kecocokan Nomor Identitas Terenkripsi Anggota',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['nik'],
                properties: [new OA\Property(property: 'nik', type: 'string', example: '5108010101000001')]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Hasil pencocokan sidik nomor identitas', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersCheckIdentity(): void {}

    #[OA\Post(
        path: '/api/v1/admin/members/{id}/resend-activation',
        operationId: 'sa_members_resend_activation',
        summary: 'Kirim Ulang Email Tautan Aktivasi Akun Digital Anggota',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Email aktivasi dikirim ulang', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersResendActivation(): void {}

    #[OA\Put(
        path: '/api/v1/admin/members/{id}/change-email',
        operationId: 'sa_members_change_email',
        summary: 'Ubah Email Anggota dengan Konfirmasi Identitas Fisik & Kirim Aktivasi',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'identity_confirmed'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'identity_confirmed', type: 'boolean', example: true),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 500, nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Email anggota diubah & tautan aktivasi dikirim', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersChangeEmail(): void {}

    #[OA\Get(
        path: '/api/v1/admin/members/{id}/problem-history',
        operationId: 'sa_members_problem_history',
        summary: 'Riwayat Kasus Keranjang Bermasalah Milik Anggota Tertentu',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Riwayat masalah anggota', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function membersProblemHistory(): void {}

    #[OA\Get(
        path: '/api/v1/admin/master/members',
        operationId: 'sa_master_members',
        summary: 'Data Mentah Master Anggota',
        tags: ['08. Keanggotaan & Verifikasi Identitas'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Seluruh master anggota', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function masterMembers(): void {}

    #[OA\Get(
        path: '/api/v1/admin/problem-carts',
        operationId: 'sa_problem_carts_index',
        summary: 'Daftar Kasus Keranjang Anggota Bermasalah',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'problem_type', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'job_category', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10)),
        ],
        responses: [new OA\Response(response: 200, description: 'Daftar kasus & statistik', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsIndex(): void {}

    #[OA\Post(
        path: '/api/v1/admin/problem-carts',
        operationId: 'sa_problem_carts_store',
        summary: 'Catat Kasus Anggota Bermasalah Baru & Bekukan Akses',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['member_id', 'problem_type'],
                properties: [
                    new OA\Property(property: 'member_id', type: 'integer'),
                    new OA\Property(property: 'problem_type', type: 'string', example: 'TELAT'),
                    new OA\Property(property: 'loan_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'collection_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'action_status', type: 'string', nullable: true, example: 'AKSES_DIBEKUKAN'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'action_notes', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Kasus dicatat dan akses anggota dibekukan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsStore(): void {}

    #[OA\Post(
        path: '/api/v1/admin/problem-carts/sync-circulation',
        operationId: 'sa_problem_carts_sync',
        summary: 'Sinkronisasi Otomatis Peminjaman Terlambat ke Keranjang Bermasalah',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Sinkronisasi selesai', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsSync(): void {}

    #[OA\Post(
        path: '/api/v1/admin/problem-carts/bulk-action',
        operationId: 'sa_problem_carts_bulk_action',
        summary: 'Aksi Massal Kasus Keranjang Bermasalah',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['ids', 'action'],
                properties: [
                    new OA\Property(property: 'ids', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'action', type: 'string', example: 'RESOLVE'),
                    new OA\Property(property: 'notes', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Aksi massal berhasil dijalankan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsBulkAction(): void {}

    #[OA\Get(
        path: '/api/v1/admin/problem-carts/{id}',
        operationId: 'sa_problem_carts_show',
        summary: 'Detail Kasus Anggota Bermasalah',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Detail kasus ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsShow(): void {}

    #[OA\Put(
        path: '/api/v1/admin/problem-carts/{id}',
        operationId: 'sa_problem_carts_update',
        summary: 'Perbarui Data & Status Kasus Bermasalah',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')),
        responses: [new OA\Response(response: 200, description: 'Data kasus diperbarui', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsUpdate(): void {}

    #[OA\Post(
        path: '/api/v1/admin/problem-carts/{id}/followup',
        operationId: 'sa_problem_carts_followup',
        summary: 'Catat Riwayat Tindak Lanjut Kasus',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['action'],
                properties: [
                    new OA\Property(property: 'action', type: 'string', example: 'Hubungi via WhatsApp'),
                    new OA\Property(property: 'officer', type: 'string', nullable: true),
                    new OA\Property(property: 'notes', type: 'string', nullable: true),
                    new OA\Property(property: 'action_status', type: 'string', nullable: true),
                    new OA\Property(property: 'action_notes', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Tindak lanjut tercatat', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsFollowup(): void {}

    #[OA\Post(
        path: '/api/v1/admin/problem-carts/{id}/resolve',
        operationId: 'sa_problem_carts_resolve',
        summary: 'Selesaikan Kasus Bermasalah & Pulihkan Status Anggota',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'notes', type: 'string', nullable: true),
                    new OA\Property(property: 'officer', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Kasus selesai & akses dipulihkan bila tidak ada kasus lain', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsResolve(): void {}

    #[OA\Delete(
        path: '/api/v1/admin/problem-carts/{id}',
        operationId: 'sa_problem_carts_destroy',
        summary: 'Hapus Catatan Kasus Bermasalah',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Kasus dihapus', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function problemCartsDestroy(): void {}

    #[OA\Get(
        path: '/api/v1/admin/locked-identities',
        operationId: 'sa_locked_identities_index',
        summary: 'Daftar NIK/KIA Terkunci (Akun Bermasalah yang Dihapus Pemilik)',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'unlocked']))],
        responses: [new OA\Response(response: 200, description: 'Daftar identitas terkunci termasking beserta jumlah aktif', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockedIdentitiesIndex(): void {}

    #[OA\Post(
        path: '/api/v1/admin/locked-identities/{id}/unlock',
        operationId: 'sa_locked_identities_unlock',
        summary: 'Buka Kunci NIK/KIA Setelah Kasus Diselesaikan (Cocokkan Hash)',
        tags: ['09. Keranjang Bermasalah & NIK Terkunci'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['nik', 'note'],
                properties: [
                    new OA\Property(property: 'nik', type: 'string', maxLength: 32, description: 'Nomor NIK/KIA lengkap dari kartu fisik pemohon'),
                    new OA\Property(property: 'note', type: 'string', maxLength: 500, example: 'Buku pengganti sudah diserahkan di loket.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Kunci NIK/KIA berhasil dibuka', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Nomor identitas tidak cocok dengan sidik terkunci', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function lockedIdentitiesUnlock(): void {}
}
