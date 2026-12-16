<?php

namespace App\OpenApi\SuperAdmin;

use OpenApi\Attributes as OA;

class DashboardAndSettingsDocs
{
    #[OA\Get(
        path: '/api/v1/admin/dashboard',
        operationId: 'sa_dashboard_index',
        summary: 'Ambil Statistik Dashboard Utama & Operasional',
        tags: ['03. Dashboard & Sinkronisasi'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Statistik koleksi, anggota, sirkulasi, loker, kunjungan, dan kasus bermasalah', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function dashboardIndex(): void {}

    #[OA\Post(
        path: '/api/v1/admin/dashboard/scan',
        operationId: 'sa_dashboard_scan',
        summary: 'Pemindaian Cepat Kode Anggota, Barcode Eksemplar, atau Kode Reservasi',
        tags: ['03. Dashboard & Sinkronisasi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['code'],
                properties: [
                    new OA\Property(property: 'code', type: 'string', example: 'AGT-2026-00001'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Hasil pencarian cepat dari kode yang dipindai', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function dashboardScan(): void {}

    #[OA\Post(
        path: '/api/v1/admin/dashboard/sync',
        operationId: 'sa_dashboard_sync',
        summary: 'Sinkronisasi Status Keterlambatan, Reservasi Kedaluwarsa & Stok',
        tags: ['03. Dashboard & Sinkronisasi'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Sinkronisasi selesai', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function dashboardSync(): void {}

    #[OA\Get(
        path: '/api/v1/admin/site-settings',
        operationId: 'sa_site_settings_show',
        summary: 'Ambil Seluruh Konfigurasi Konten Website & Layanan',
        tags: ['04. Pengaturan Website & Sistem'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Data pengaturan website (institution, contact, announcement, policy, content)', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function siteSettingsShow(): void {}

    #[OA\Put(
        path: '/api/v1/admin/site-settings',
        operationId: 'sa_site_settings_update',
        summary: 'Perbarui Informasi Website, Kontak, Jam Layanan, Pengumuman, Aturan & Panduan',
        description: 'Menyimpan perubahan ke tabel `settings`, membersihkan cache `system_settings`, mencatat audit log, dan otomatis menyinkronkan ke seluruh halaman publik & sirkulasi.',
        tags: ['04. Pengaturan Website & Sistem'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ImpersonationSessionHeader')],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(
                        property: 'institution',
                        type: 'object',
                        properties: [
                            new OA\Property(property: 'institution_name', type: 'string'),
                            new OA\Property(property: 'institution_short_name', type: 'string'),
                            new OA\Property(property: 'app_title', type: 'string'),
                            new OA\Property(property: 'app_tagline', type: 'string'),
                            new OA\Property(property: 'hero_subtitle', type: 'string'),
                            new OA\Property(property: 'footer_description', type: 'string'),
                            new OA\Property(property: 'copyright_text', type: 'string'),
                        ]
                    ),
                    new OA\Property(
                        property: 'contact',
                        type: 'object',
                        properties: [
                            new OA\Property(property: 'address', type: 'string'),
                            new OA\Property(property: 'address_short', type: 'string'),
                            new OA\Property(property: 'phone', type: 'string'),
                            new OA\Property(property: 'email', type: 'string', format: 'email'),
                            new OA\Property(property: 'whatsapp', type: 'string'),
                            new OA\Property(property: 'map_query', type: 'string'),
                            new OA\Property(property: 'service_hours', type: 'array', items: new OA\Items(type: 'object')),
                        ]
                    ),
                    new OA\Property(
                        property: 'announcement',
                        type: 'object',
                        properties: [
                            new OA\Property(property: 'enabled', type: 'boolean'),
                            new OA\Property(property: 'tone', type: 'string', enum: ['info', 'warning']),
                            new OA\Property(property: 'title', type: 'string'),
                            new OA\Property(property: 'message', type: 'string'),
                        ]
                    ),
                    new OA\Property(
                        property: 'policy',
                        type: 'object',
                        properties: [
                            new OA\Property(property: 'loan_duration_days', type: 'integer', minimum: 1, maximum: 30),
                            new OA\Property(property: 'max_borrow_qty', type: 'integer', minimum: 1, maximum: 20),
                            new OA\Property(property: 'max_renewals', type: 'integer', minimum: 0, maximum: 5),
                            new OA\Property(property: 'reservation_pickup_days', type: 'integer', minimum: 1, maximum: 14),
                            new OA\Property(property: 'pending_verification_days', type: 'integer', minimum: 1, maximum: 60),
                            new OA\Property(property: 'terms_and_conditions', type: 'string'),
                        ]
                    ),
                    new OA\Property(
                        property: 'content',
                        type: 'object',
                        properties: [
                            new OA\Property(property: 'how_to_borrow', type: 'array', items: new OA\Items(type: 'object')),
                            new OA\Property(property: 'faqs', type: 'array', items: new OA\Items(type: 'object')),
                            new OA\Property(property: 'guides', type: 'array', items: new OA\Items(type: 'object')),
                        ]
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Informasi website diperbarui', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function siteSettingsUpdate(): void {}

    #[OA\Get(
        path: '/api/v1/admin/settings',
        operationId: 'sa_system_settings_index',
        summary: 'Daftar Pengaturan Umum Sistem (Grouped)',
        tags: ['04. Pengaturan Website & Sistem'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Daftar pengaturan sistem berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function systemSettingsIndex(): void {}

    #[OA\Put(
        path: '/api/v1/admin/settings',
        operationId: 'sa_system_settings_update',
        summary: 'Perbarui Pengaturan Umum Sistem (PUT/POST)',
        tags: ['04. Pengaturan Website & Sistem'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['settings'],
                properties: [
                    new OA\Property(
                        property: 'settings',
                        type: 'object',
                        description: 'Pasangan key => value pengaturan (mis. library_name, loan_duration_days, max_borrow_qty)',
                        example: ['loan_duration_days' => '7', 'max_borrow_qty' => '3']
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Pengaturan diperbarui dan cache dibersihkan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function systemSettingsUpdate(): void {}

    #[OA\Post(
        path: '/api/v1/admin/settings',
        operationId: 'sa_system_settings_update_post',
        summary: 'Perbarui Pengaturan Umum Sistem (Alias POST)',
        tags: ['04. Pengaturan Website & Sistem'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['settings'],
                properties: [new OA\Property(property: 'settings', type: 'object')]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Pengaturan diperbarui dan cache dibersihkan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function systemSettingsUpdatePost(): void {}

    #[OA\Get(
        path: '/api/v1/admin/reports/circulation',
        operationId: 'sa_reports_circulation',
        summary: 'Laporan Sirkulasi Buku',
        tags: ['05. Laporan Eksekutif'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'export_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['view', 'pdf', 'excel'], default: 'view')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Laporan JSON atau unduhan PDF/Excel'),
        ]
    )]
    public function reportCirculation(): void {}

    #[OA\Get(
        path: '/api/v1/admin/reports/members',
        operationId: 'sa_reports_members',
        summary: 'Laporan Keanggotaan',
        tags: ['05. Laporan Eksekutif'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'export_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['view', 'pdf', 'excel'], default: 'view')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Laporan JSON atau unduhan PDF/Excel'),
        ]
    )]
    public function reportMembers(): void {}

    #[OA\Get(
        path: '/api/v1/admin/reports/catalogs',
        operationId: 'sa_reports_catalogs',
        summary: 'Laporan Katalog & Koleksi',
        tags: ['05. Laporan Eksekutif'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'export_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['view', 'pdf', 'excel'], default: 'view')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Laporan JSON atau unduhan PDF/Excel'),
        ]
    )]
    public function reportCatalogs(): void {}

    #[OA\Get(
        path: '/api/v1/admin/reports/onsite-readings',
        operationId: 'sa_reports_onsite_readings',
        summary: 'Laporan Baca di Tempat (Report Engine)',
        tags: ['05. Laporan Eksekutif'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'export_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['view', 'pdf', 'excel'], default: 'view')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Laporan JSON atau unduhan PDF/Excel'),
        ]
    )]
    public function reportOnsiteReadings(): void {}

    #[OA\Get(
        path: '/api/v1/admin/reports/guestbooks',
        operationId: 'sa_reports_guestbooks',
        summary: 'Laporan Buku Tamu (Report Engine)',
        tags: ['05. Laporan Eksekutif'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'visit_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['MEMBER', 'NON_MEMBER', 'GROUP', 'INDIVIDUAL'])),
            new OA\Parameter(name: 'export_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['view', 'pdf', 'excel'], default: 'view')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Laporan JSON atau unduhan PDF/Excel'),
        ]
    )]
    public function reportGuestbooks(): void {}

    #[OA\Get(
        path: '/api/v1/admin/guestbooks/reports',
        operationId: 'sa_guestbooks_reports',
        summary: 'Rekapitulasi & Statistik Log Buku Tamu',
        tags: ['05. Laporan Eksekutif'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'visit_type', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Rekap buku tamu berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function guestbookReports(): void {}

    #[OA\Get(
        path: '/api/v1/admin/onsite-readings/reports',
        operationId: 'sa_onsite_readings_reports',
        summary: 'Rekapitulasi & Statistik Baca di Tempat',
        tags: ['05. Laporan Eksekutif'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Rekap baca di tempat berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ]
    )]
    public function onsiteReadingReports(): void {}
}
