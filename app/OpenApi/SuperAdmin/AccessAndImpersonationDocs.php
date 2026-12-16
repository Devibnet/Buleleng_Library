<?php

namespace App\OpenApi\SuperAdmin;

use OpenApi\Attributes as OA;

class AccessAndImpersonationDocs
{
    #[OA\Get(
        path: '/api/v1/admin/access/permissions-matrix',
        operationId: 'sa_access_permissions_matrix',
        summary: 'Ambil Matriks Hak Akses per Peran (RBAC)',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Matriks izin berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function permissionsMatrix(): void {}

    #[OA\Get(
        path: '/api/v1/admin/access/users',
        operationId: 'sa_access_users_index',
        summary: 'Daftar Semua Akun Staf (Super Admin, Admin, Operator)',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, description: 'Cari nama, username, atau email', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'role', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['super_admin', 'admin', 'operator'])),
            new OA\Parameter(name: 'status', in: 'query', required: false, description: 'active, inactive, atau all', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10, minimum: 1, maximum: 100)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Daftar akun staf dan ringkasan statistik', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 403, description: 'Akses ditolak', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function usersIndex(): void {}

    #[OA\Post(
        path: '/api/v1/admin/access/users',
        operationId: 'sa_access_users_store',
        summary: 'Buat Akun Staf Baru (Semua Role untuk Super Admin)',
        description: 'Super Admin dapat membuat akun dengan peran `super_admin`, `admin`, maupun `operator` serta tercatat ke audit log.',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ImpersonationSessionHeader')],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'username', 'email', 'password', 'password_confirmation', 'role'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', minLength: 3, maxLength: 255, example: 'Petugas Baru'),
                    new OA\Property(property: 'username', type: 'string', maxLength: 100, example: 'petugas_baru'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'petugas@instansi.example'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 6),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                    new OA\Property(property: 'role', type: 'string', enum: ['super_admin', 'admin', 'operator'], example: 'admin'),
                    new OA\Property(property: 'is_active', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Akun staf berhasil dibuat', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 403, description: 'Akses ditolak', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function usersStore(): void {}

    #[OA\Get(
        path: '/api/v1/admin/access/users/{id}',
        operationId: 'sa_access_users_show',
        summary: 'Detail Akun Staf',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Detail akun ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Akun tidak ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function usersShow(): void {}

    #[OA\Put(
        path: '/api/v1/admin/access/users/{id}',
        operationId: 'sa_access_users_update',
        summary: 'Perbarui Data & Peran Akun Staf',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(ref: '#/components/parameters/ImpersonationSessionHeader'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'username', 'email', 'role'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', minLength: 3, maxLength: 255),
                    new OA\Property(property: 'username', type: 'string', maxLength: 100),
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', nullable: true, description: 'Opsional: isi hanya jika mengganti password'),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', nullable: true),
                    new OA\Property(property: 'role', type: 'string', enum: ['super_admin', 'admin', 'operator']),
                    new OA\Property(property: 'is_active', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Akun staf diperbarui', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Akun tidak ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function usersUpdate(): void {}

    #[OA\Patch(
        path: '/api/v1/admin/access/users/{id}/toggle-status',
        operationId: 'sa_access_users_toggle_status',
        summary: '[Eksklusif Super Admin] Aktifkan atau Nonaktifkan Akun Staf',
        description: 'Menukar status `is_active` staf target dan mencabut seluruh token aktif bila dinonaktifkan. Tidak dapat menonaktifkan akun sendiri.',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Status akun berhasil diubah', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 403, description: 'Hanya untuk role super_admin', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Tidak boleh menonaktifkan akun sendiri / Super Admin terakhir', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function usersToggleStatus(): void {}

    #[OA\Delete(
        path: '/api/v1/admin/access/users/{id}',
        operationId: 'sa_access_users_destroy',
        summary: '[Eksklusif Super Admin] Hapus Akun Staf Permanen',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Akun staf berhasil dihapus', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 403, description: 'Hanya untuk role super_admin', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Tidak boleh menghapus akun sendiri atau Super Admin terakhir', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function usersDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/admin/access/users/{id}/reset-link',
        operationId: 'sa_access_reset_link_create',
        summary: '[Eksklusif Super Admin] Buat Tautan Reset Password Satu Kali Pakai',
        description: 'Membuat token reset password satu kali pakai yang berlaku selama 30 menit untuk akun Admin atau Operator yang aktif. Tautan lama yang belum terpakai otomatis dicabut.',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 201, description: 'Link reset password berhasil dibuat', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 403, description: 'Hanya untuk role super_admin', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Target nonaktif atau bukan Admin/Operator', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function createResetLink(): void {}

    #[OA\Get(
        path: '/api/v1/admin/access/users/{id}/reset-link',
        operationId: 'sa_access_reset_link_status',
        summary: '[Eksklusif Super Admin] Cek Status Link Reset Password Aktif Staf',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Status link reset aktif/nonaktif', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function resetLinkStatus(): void {}

    #[OA\Delete(
        path: '/api/v1/admin/access/users/{id}/reset-link',
        operationId: 'sa_access_reset_link_revoke',
        summary: '[Eksklusif Super Admin] Cabut/Batalkan Link Reset Password Aktif',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Link reset password dibatalkan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Tidak ada link aktif', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function revokeResetLink(): void {}

    #[OA\Post(
        path: '/api/v1/admin/access/users/{id}/impersonate',
        operationId: 'sa_access_impersonate',
        summary: '[Eksklusif Super Admin] Mulai Impersonation sebagai Admin / Operator',
        description: 'Menerbitkan token Sanctum sementara (berlaku 2 jam) sebagai akun Admin atau Operator yang aktif dengan alasan wajib (5-500 karakter). Tidak dapat mengimpersonasi diri sendiri, sesama Super Admin, akun nonaktif, atau impersonasi bertingkat.',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['reason'],
                properties: [
                    new OA\Property(property: 'reason', type: 'string', minLength: 5, maxLength: 500, example: 'Verifikasi kendala input loket sirkulasi operator.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Sesi impersonation dimulai, mengembalikan token & metadata sesi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 400, description: 'Sesi impersonation bertingkat ditolak', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Hanya untuk role super_admin', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal atau target tidak memenuhi syarat', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function impersonate(): void {}

    #[OA\Post(
        path: '/api/v1/admin/access/stop-impersonation',
        operationId: 'sa_access_stop_impersonation',
        summary: 'Akhiri Sesi Impersonation Aktif',
        description: 'Menandai sesi impersonation selesai, mencabut token sementara, dan mencatat ke audit log.',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ImpersonationSessionHeader')],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'session_id', type: 'string', nullable: true),
                    new OA\Property(property: 'end_reason', type: 'string', nullable: true, example: 'manual'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Sesi impersonation diakhiri', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Tidak ada sesi impersonation aktif', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function stopImpersonation(): void {}

    #[OA\Get(
        path: '/api/v1/admin/access/impersonation/current',
        operationId: 'sa_access_impersonation_current',
        summary: 'Cek Status Sesi Impersonation Saat Ini',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ImpersonationSessionHeader')],
        responses: [
            new OA\Response(response: 200, description: 'Status sesi impersonation aktif atau tidak ada', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function currentImpersonation(): void {}

    #[OA\Get(
        path: '/api/v1/admin/access/activity-logs',
        operationId: 'sa_access_activity_logs',
        summary: 'Riwayat Audit Log Aktivitas Staf & Impersonation',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'action', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'target_role', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['super_admin', 'admin', 'operator'])),
            new OA\Parameter(name: 'actor_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'date_from', in: 'query', required: false, description: 'YYYY-MM-DD', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'date_to', in: 'query', required: false, description: 'YYYY-MM-DD', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10, minimum: 1, maximum: 100)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Daftar audit log beserta meta paginasi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function activityLogs(): void {}

    #[OA\Get(
        path: '/api/v1/admin/super-admin/staff',
        operationId: 'sa_super_admin_staff',
        summary: '[Eksklusif Super Admin] Endpoint Group Staf Admin',
        tags: ['02. Akses Staf & Impersonation (Eksklusif Super Admin)'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 403, description: 'Hanya untuk role super_admin', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function superAdminStaffGroup(): void {}
}
