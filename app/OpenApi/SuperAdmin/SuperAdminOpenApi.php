<?php

namespace App\OpenApi\SuperAdmin;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'ATLAS API - Dokumentasi Khusus Super Admin',
    description: 'Dokumentasi RESTful API lengkap khusus peran Super Admin pada Sistem Informasi & Otomasi Perpustakaan Daerah Kabupaten Buleleng (ATLAS). Mencakup seluruh endpoint eksklusif Super Admin (kontrol staf, tautan reset password, impersonation, audit log) serta seluruh endpoint operasional perpustakaan yang dapat diakses Super Admin.'
)]
#[OA\Server(
    url: L5_SWAGGER_CONST_HOST,
    description: 'Server API ATLAS Perpustakaan Buleleng'
)]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'Sanctum Token',
    description: 'Login melalui POST /api/v1/auth/admin/login menggunakan akun super_admin lalu masukkan Bearer token di tombol Authorize.'
)]
#[OA\Tag(name: '01. Auth & Profil Super Admin', description: 'Login admin/super_admin, profil pribadi, dan ganti kata sandi.')]
#[OA\Tag(name: '02. Akses Staf & Impersonation (Eksklusif Super Admin)', description: 'Manajemen akun seluruh staf, aktivasi/nonaktif, tautan reset password satu kali pakai, impersonation, matrix hak akses, dan audit log.')]
#[OA\Tag(name: '03. Dashboard & Sinkronisasi', description: 'Ringkasan statistik operasional, pemindaian cepat, dan sinkronisasi sistem.')]
#[OA\Tag(name: '04. Pengaturan Website & Sistem', description: 'Konfigurasi informasi website dinamis (site-settings) dan parameter aturan sistem (settings).')]
#[OA\Tag(name: '05. Laporan Eksekutif', description: 'Laporan sirkulasi, anggota, katalog, buku tamu, dan baca di tempat (JSON, PDF, Excel).')]
#[OA\Tag(name: '06. Katalog, Eksemplar, Sampul & Impor', description: 'Manajemen master bibliografi, eksemplar barcode, unggah sampul WebP, dan impor Excel/CSV.')]
#[OA\Tag(name: '07. Karantina Koleksi', description: 'Pemindahan koleksi/katalog ke karantina, pemulihan massal, validasi tayang OPAC, dan penghapusan permanen.')]
#[OA\Tag(name: '08. Keanggotaan & Verifikasi Identitas', description: 'Pendaftaran loket, verifikasi/tolak KTP, aktivasi ulang email, ubah email, perpanjangan massal, dan ekspor anggota.')]
#[OA\Tag(name: '09. Keranjang Bermasalah & NIK Terkunci', description: 'Pengelolaan kasus pelanggaran anggota, tindak lanjut, penyelesaian, dan pembukaan kunci NIK/KIA.')]
#[OA\Tag(name: '10. Sirkulasi & Desk Reservasi', description: 'Verifikasi rak reservasi, pickup loket, peminjaman langsung, pengembalian, perpanjangan, dan daftar pinjaman aktif.')]
#[OA\Tag(name: '11. Layanan Loker Penitipan', description: 'Peminjaman, pengembalian, pelacakan loker aktif, pelanggaran, dan pengaturan jadwal operasional loker.')]
class SuperAdminOpenApi
{
    #[OA\Post(
        path: '/api/v1/auth/admin/login',
        operationId: 'sa_auth_admin_login',
        summary: 'Login Staf / Super Admin (Dapatkan Bearer Token)',
        description: 'Autentikasi akun staf (`super_admin`, `admin`, `operator`) menggunakan username atau email serta verifikasi Cloudflare Turnstile (`admin_login`). Mengembalikan token Sanctum untuk dipakai pada header `Authorization: Bearer <token>`.',
        tags: ['01. Auth & Profil Super Admin'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['username', 'password', 'cf-turnstile-response'],
                properties: [
                    new OA\Property(property: 'username', type: 'string', description: 'Username atau alamat email akun staf', example: 'superadmin'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: '<password-staf>'),
                    new OA\Property(property: 'cf-turnstile-response', type: 'string', description: 'Token hasil verifikasi Cloudflare Turnstile', example: '<turnstile-token>'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login berhasil, token Sanctum dikembalikan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Login admin berhasil.'),
                        new OA\Property(property: 'token', type: 'string', example: '1|sanctum_plain_text_token'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'token', type: 'string'),
                                new OA\Property(property: 'admin', ref: '#/components/schemas/AdminUser'),
                            ]
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Kredensial salah', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Akun nonaktif atau verifikasi Turnstile gagal', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function loginAdmin(): void {}

    #[OA\Get(
        path: '/api/v1/admin/profile',
        operationId: 'sa_profile_show',
        summary: 'Ambil Profil Super Admin yang Sedang Login',
        tags: ['01. Auth & Profil Super Admin'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Profil berhasil diambil',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/AdminUser'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function profileShow(): void {}

    #[OA\Put(
        path: '/api/v1/admin/profile',
        operationId: 'sa_profile_update',
        summary: 'Perbarui Profil Pribadi Super Admin',
        tags: ['01. Auth & Profil Super Admin'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'username', 'email'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Super Admin'),
                    new OA\Property(property: 'username', type: 'string', minLength: 3, maxLength: 50, pattern: '^[a-zA-Z0-9._-]+$', example: 'superadmin'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'petugas@perpustakaan.example'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Profil diperbarui', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function profileUpdate(): void {}

    #[OA\Put(
        path: '/api/v1/admin/profile/password',
        operationId: 'sa_profile_password',
        summary: 'Ganti Kata Sandi Super Admin',
        description: 'Password baru wajib minimal 8 karakter dan memuat minimal 1 huruf besar, 1 angka, serta 1 simbol.',
        tags: ['01. Auth & Profil Super Admin'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['current_password', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(property: 'current_password', type: 'string', format: 'password'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8),
                    new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Password berhasil diubah', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Password lama salah atau format tidak memenuhi syarat', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function profileUpdatePassword(): void {}
}

#[OA\Schema(
    schema: 'SuccessResponse',
    type: 'object',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'message', type: 'string', example: 'Operasi berhasil diproses.'),
    ]
)]
class SuccessResponseSchema {}

#[OA\Schema(
    schema: 'ErrorResponse',
    type: 'object',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: false),
        new OA\Property(property: 'message', type: 'string', example: 'Terjadi kesalahan atau akses ditolak.'),
    ]
)]
class ErrorResponseSchema {}

#[OA\Schema(
    schema: 'ValidationErrorResponse',
    type: 'object',
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: false),
        new OA\Property(property: 'message', type: 'string', example: 'Data yang dikirim tidak valid.'),
        new OA\Property(property: 'errors', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string'))),
    ]
)]
class ValidationErrorResponseSchema {}

#[OA\Schema(
    schema: 'PaginationMeta',
    type: 'object',
    properties: [
        new OA\Property(property: 'current_page', type: 'integer', example: 1),
        new OA\Property(property: 'last_page', type: 'integer', example: 5),
        new OA\Property(property: 'per_page', type: 'integer', example: 10),
        new OA\Property(property: 'total', type: 'integer', example: 42),
    ]
)]
class PaginationMetaSchema {}

#[OA\Schema(
    schema: 'AdminUser',
    type: 'object',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'username', type: 'string', example: 'superadmin'),
        new OA\Property(property: 'name', type: 'string', example: 'Super Admin'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'petugas@perpustakaan.example'),
        new OA\Property(property: 'role', type: 'string', enum: ['super_admin', 'admin', 'operator'], example: 'super_admin'),
        new OA\Property(property: 'is_active', type: 'boolean', example: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ]
)]
class AdminUserSchema {}

#[OA\Parameter(
    parameter: 'ImpersonationSessionHeader',
    name: 'X-Impersonation-Session',
    in: 'header',
    required: false,
    description: 'Opsional: ID sesi impersonation aktif bila endpoint dipanggil saat Super Admin sedang mengimpersonasi staf lain.',
    schema: new OA\Schema(type: 'string', example: 'imp_01HZX...')
)]
class ImpersonationSessionHeaderParam {}
