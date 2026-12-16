<?php

namespace App\OpenApi\SuperAdmin;

use OpenApi\Attributes as OA;

class CirculationAndLockerDocs
{
    #[OA\Get(
        path: '/api/v1/admin/circulation/reservation-desk',
        operationId: 'sa_reservation_desk_index',
        summary: 'Daftar Desk Reservasi Buku (Pending, Ready, History)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'tab', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'ready', 'history'], default: 'pending')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10)),
        ],
        responses: [new OA\Response(response: 200, description: 'Daftar reservasi dan statistik', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function reservationDeskIndex(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/reservation-desk/lookup',
        operationId: 'sa_reservation_desk_lookup',
        summary: 'Cari Cepat Reservasi Berdasarkan Kode Reservasi',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'code', in: 'query', required: true, schema: new OA\Schema(type: 'string', example: 'RSV-20261201-0001'))],
        responses: [
            new OA\Response(response: 200, description: 'Reservasi ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Kode reservasi tidak ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function reservationDeskLookup(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/reservation-desk/{id}/confirm-ready',
        operationId: 'sa_reservation_desk_confirm_ready',
        summary: 'Konfirmasi Buku Reservasi Ada di Rak & Siap Diambil (READY_FOR_PICKUP)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Status menjadi READY_FOR_PICKUP dan email dikirim', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function reservationDeskConfirmReady(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/reservation-desk/{id}/mark-unavailable',
        operationId: 'sa_reservation_desk_mark_unavailable',
        summary: 'Tandai Buku Reservasi Tidak Ditemukan di Rak (UNAVAILABLE)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Status menjadi UNAVAILABLE dan kuota anggota dipulihkan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function reservationDeskMarkUnavailable(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/reservation-desk/{id}/pickup',
        operationId: 'sa_reservation_desk_pickup',
        summary: 'Konfirmasi Pengambilan Buku Reservasi di Loket (READY_FOR_PICKUP -> BORROWED)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['duration_days'],
                properties: [new OA\Property(property: 'duration_days', type: 'integer', minimum: 1, maximum: 30, example: 7)]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Buku diserahkan & status menjadi BORROWED', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function reservationDeskPickup(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/reservation-desk/{id}/mark-found',
        operationId: 'sa_reservation_desk_mark_found',
        summary: 'Tandai Eksemplar Reservasi yang Hilang Telah Ditemukan Kembali',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Eksemplar dikembalikan ke rak', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function reservationDeskMarkFound(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/borrow/config',
        operationId: 'sa_circulation_borrow_config',
        summary: 'Ambil Konfigurasi Durasi & Kuota Peminjaman Loket',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Konfigurasi peminjaman berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function borrowConfig(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/borrow/member',
        operationId: 'sa_circulation_borrow_member',
        summary: 'Cek Kelayakan Anggota Peminjam (No. Anggota / NIK / Email)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'code', in: 'query', required: true, schema: new OA\Schema(type: 'string', example: 'AGT-2026-00001'))],
        responses: [new OA\Response(response: 200, description: 'Data anggota & kuota tersisa', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function borrowMember(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/borrow/collection',
        operationId: 'sa_circulation_borrow_collection',
        summary: 'Lookup Eksemplar Buku Berdasarkan Barcode',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'barcode', in: 'query', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Detail eksemplar ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function borrowCollection(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/borrow/collections/search',
        operationId: 'sa_circulation_borrow_search_collections',
        summary: 'Cari Eksemplar Tersedia (AVAILABLE) untuk Peminjaman Loket',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'q', in: 'query', required: true, schema: new OA\Schema(type: 'string', minLength: 2))],
        responses: [new OA\Response(response: 200, description: 'Daftar eksemplar tersedia', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function borrowSearchCollections(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/borrow',
        operationId: 'sa_circulation_borrow_store',
        summary: 'Proses Peminjaman Buku Langsung di Loket (Multi-Barcode)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['member_no', 'barcodes', 'duration_days'],
                properties: [
                    new OA\Property(property: 'member_no', type: 'string', example: 'AGT-2026-00001'),
                    new OA\Property(property: 'barcodes', type: 'array', items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'duration_days', type: 'integer', minimum: 1, maximum: 30, example: 7),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Peminjaman berhasil dicatat', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal atau kuota habis', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function borrowStore(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/return/lookup',
        operationId: 'sa_circulation_return_lookup',
        summary: 'Lookup Transaksi Peminjaman Aktif untuk Pengembalian',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'code', in: 'query', required: true, description: 'Barcode eksemplar atau nomor anggota', schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Daftar pinjaman aktif yang bisa dikembalikan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function returnLookup(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/return',
        operationId: 'sa_circulation_return_store',
        summary: 'Proses Pengembalian Buku & Evaluasi Kondisi Fisik',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['member_no', 'items'],
                properties: [
                    new OA\Property(property: 'member_no', type: 'string', example: 'AGT-2026-00001'),
                    new OA\Property(
                        property: 'items',
                        type: 'array',
                        items: new OA\Items(
                            required: ['barcode'],
                            properties: [
                                new OA\Property(property: 'barcode', type: 'string'),
                                new OA\Property(property: 'condition', type: 'string', enum: ['Baik', 'Rusak Ringan', 'Rusak Berat'], nullable: true),
                            ]
                        )
                    ),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Pengembalian berhasil diproses', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function returnStore(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/active-loans',
        operationId: 'sa_circulation_active_loans_index',
        summary: 'Daftar Pinjaman Aktif & Riwayat Peminjaman Selesai',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'view', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'history'], default: 'active')),
            new OA\Parameter(name: 'tab', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'job_category', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'date_field', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['loan_date', 'due_date', 'return_date'])),
            new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['due_asc', 'due_desc', 'loan_desc', 'loan_asc', 'return_desc', 'return_asc'])),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10)),
        ],
        responses: [new OA\Response(response: 200, description: 'Daftar pinjaman beserta statistik', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function activeLoansIndex(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/active-loans/export',
        operationId: 'sa_circulation_active_loans_export',
        summary: 'Ekspor Daftar Pinjaman Aktif / Riwayat (CSV atau JSON)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'view', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'history'])),
            new OA\Parameter(name: 'format', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['csv', 'json'], default: 'csv')),
        ],
        responses: [new OA\Response(response: 200, description: 'Berkas CSV atau data JSON pinjaman')]
    )]
    public function activeLoansExport(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/active-loans/sync',
        operationId: 'sa_circulation_active_loans_sync',
        summary: 'Sinkronisasi Status Keterlambatan Pinjaman Aktif',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Status pinjaman disinkronkan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function activeLoansSync(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/loans',
        operationId: 'sa_legacy_circulation_loans',
        summary: 'Daftar Transaksi Sirkulasi (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Daftar transaksi sirkulasi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyCirculationLoans(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/renewals',
        operationId: 'sa_legacy_circulation_renewals',
        summary: 'Perpanjangan Peminjaman Buku via Barcode',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['book_barcode'],
                properties: [new OA\Property(property: 'book_barcode', type: 'string')]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Masa pinjam diperpanjang', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyCirculationRenewals(): void {}

    #[OA\Get(
        path: '/api/v1/admin/lockers/desk/member',
        operationId: 'sa_lockers_desk_member',
        summary: 'Identifikasi Anggota Peminjam Loker',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'code', in: 'query', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Data anggota ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskMember(): void {}

    #[OA\Get(
        path: '/api/v1/admin/lockers/desk/lockers',
        operationId: 'sa_lockers_desk_lockers',
        summary: 'Daftar Semua Unit Loker Beserta Ketersediaan & Jam Layanan',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Daftar loker dan status layanan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskLockers(): void {}

    #[OA\Get(
        path: '/api/v1/admin/lockers/desk/locker',
        operationId: 'sa_lockers_desk_locker',
        summary: 'Lookup Satu Unit Loker Berdasarkan Kode',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'code', in: 'query', required: true, schema: new OA\Schema(type: 'string', example: 'LKR-01'))],
        responses: [new OA\Response(response: 200, description: 'Detail unit loker', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskLocker(): void {}

    #[OA\Post(
        path: '/api/v1/admin/lockers/desk/borrow',
        operationId: 'sa_lockers_desk_borrow',
        summary: 'Proses Peminjaman Kunci Loker Penitipan',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['member_no', 'locker_code'],
                properties: [
                    new OA\Property(property: 'member_no', type: 'string', example: 'AGT-2026-00001'),
                    new OA\Property(property: 'locker_code', type: 'string', example: 'LKR-01'),
                    new OA\Property(property: 'deposit_type', type: 'string', nullable: true, example: 'KTP'),
                ]
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Kunci loker berhasil dipinjamkan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskBorrow(): void {}

    #[OA\Get(
        path: '/api/v1/admin/lockers/desk/active',
        operationId: 'sa_lockers_desk_active',
        summary: 'Daftar Peminjaman Loker Aktif Saat Ini',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Daftar peminjaman loker aktif', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskActive(): void {}

    #[OA\Get(
        path: '/api/v1/admin/lockers/desk/return-lookup',
        operationId: 'sa_lockers_desk_return_lookup',
        summary: 'Lookup Peminjaman Loker Aktif untuk Pengembalian Kunci',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'code', in: 'query', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Transaksi loker aktif ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskReturnLookup(): void {}

    #[OA\Post(
        path: '/api/v1/admin/lockers/desk/return',
        operationId: 'sa_lockers_desk_return',
        summary: 'Proses Pengembalian Kunci Loker (+ Catatan Pelanggaran Opsional)',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'locker_code', type: 'string', nullable: true, example: 'LKR-01'),
                    new OA\Property(property: 'code', type: 'string', nullable: true),
                    new OA\Property(property: 'violation_note', type: 'string', maxLength: 500, nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Kunci loker dikembalikan dan loker kembali AVAILABLE', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskReturn(): void {}

    #[OA\Get(
        path: '/api/v1/admin/lockers/desk/schedule',
        operationId: 'sa_lockers_desk_schedule_show',
        summary: 'Ambil Jadwal Operasional Loker Mingguan',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Jadwal operasional loker berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskScheduleShow(): void {}

    #[OA\Put(
        path: '/api/v1/admin/lockers/desk/schedule',
        operationId: 'sa_lockers_desk_schedule_update',
        summary: 'Perbarui Jadwal Operasional Loker Mingguan',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['schedule'],
                properties: [
                    new OA\Property(
                        property: 'schedule',
                        type: 'object',
                        description: 'Jadwal per hari (monday..sunday) dengan is_open, open_time, close_time'
                    ),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Jadwal loker diperbarui', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersDeskScheduleUpdate(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/reservations/search',
        operationId: 'sa_legacy_circulation_reservations_search',
        summary: 'Cari Reservasi (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'code', in: 'query', required: false, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Hasil pencarian reservasi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyReservationSearch(): void {}

    #[OA\Get(
        path: '/api/v1/admin/circulation/reservations/pending',
        operationId: 'sa_legacy_circulation_reservations_pending',
        summary: 'Daftar Reservasi Pending Check (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Daftar reservasi pending', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyReservationPending(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/reservations/{id}/confirm-ready',
        operationId: 'sa_legacy_circulation_reservations_ready',
        summary: 'Konfirmasi Reservasi Siap Diambil (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Reservasi siap diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyReservationReady(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/reservations/{id}/mark-unavailable',
        operationId: 'sa_legacy_circulation_reservations_unavailable',
        summary: 'Tandai Reservasi Tidak Tersedia (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Reservasi ditandai tidak tersedia', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyReservationUnavailable(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/confirm-reservation',
        operationId: 'sa_legacy_circulation_confirm_reservation',
        summary: 'Konfirmasi Pengambilan Reservasi via Kode (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(required: ['reservation_code'], properties: [new OA\Property(property: 'reservation_code', type: 'string')])
        ),
        responses: [new OA\Response(response: 200, description: 'Pengambilan dikonfirmasi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyConfirmReservation(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/direct-loan',
        operationId: 'sa_legacy_circulation_direct_loan',
        summary: 'Peminjaman Langsung via Member No & Barcode (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['member_no', 'book_barcode'],
                properties: [
                    new OA\Property(property: 'member_no', type: 'string'),
                    new OA\Property(property: 'book_barcode', type: 'string'),
                ]
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Pinjaman berhasil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyDirectLoan(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/returns',
        operationId: 'sa_legacy_circulation_returns',
        summary: 'Pengembalian Buku via Barcode (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(required: ['book_barcode'], properties: [new OA\Property(property: 'book_barcode', type: 'string')])
        ),
        responses: [new OA\Response(response: 200, description: 'Buku dikembalikan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyReturns(): void {}

    #[OA\Post(
        path: '/api/v1/admin/circulation/returns/{loan}',
        operationId: 'sa_legacy_circulation_returns_by_id',
        summary: 'Pengembalian Buku via ID Pinjaman (Legacy V1)',
        tags: ['10. Sirkulasi & Desk Reservasi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'loan', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Buku dikembalikan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyReturnsById(): void {}

    #[OA\Post(
        path: '/api/v1/admin/lockers/borrow',
        operationId: 'sa_legacy_lockers_borrow',
        summary: 'Pinjam Loker (Legacy V1)',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['member_no', 'locker_code'],
                properties: [
                    new OA\Property(property: 'member_no', type: 'string'),
                    new OA\Property(property: 'locker_code', type: 'string'),
                    new OA\Property(property: 'deposit_type', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Loker dipinjam', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyLockersBorrow(): void {}

    #[OA\Post(
        path: '/api/v1/admin/lockers/return',
        operationId: 'sa_legacy_lockers_return',
        summary: 'Kembalikan Loker (Legacy V1)',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['locker_code'],
                properties: [
                    new OA\Property(property: 'locker_code', type: 'string'),
                    new OA\Property(property: 'violation_note', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Loker dikembalikan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function legacyLockersReturn(): void {}

    #[OA\Get(
        path: '/api/v1/admin/lockers/loans',
        operationId: 'sa_lockers_loans_history',
        summary: 'Riwayat Peminjaman Loker (Legacy V1)',
        tags: ['11. Layanan Loker Penitipan'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Riwayat transaksi loker', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function lockersLoansHistory(): void {}
}
