<?php

namespace App\OpenApi\SuperAdmin;

use OpenApi\Attributes as OA;

class CatalogAndQuarantineDocs
{
    #[OA\Get(
        path: '/api/v1/admin/books',
        operationId: 'sa_books_index',
        summary: 'Daftar Master Katalog Buku (Admin)',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [new OA\Response(response: 200, description: 'Daftar katalog beserta paginasi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksIndex(): void {}

    #[OA\Post(
        path: '/api/v1/admin/books',
        operationId: 'sa_books_store',
        summary: 'Tambah Katalog Buku dan/atau Eksemplar Baru',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'catalog_id', type: 'integer', nullable: true, description: 'Isi jika menambahkan eksemplar ke katalog yang sudah ada'),
                    new OA\Property(property: 'title', type: 'string', maxLength: 255, example: 'Pengantar Ilmu Perpustakaan'),
                    new OA\Property(property: 'subtitle', type: 'string', nullable: true),
                    new OA\Property(property: 'author_main', type: 'string', nullable: true),
                    new OA\Property(property: 'publisher', type: 'string', nullable: true),
                    new OA\Property(property: 'publish_city', type: 'string', nullable: true),
                    new OA\Property(property: 'publish_year', type: 'string', nullable: true, example: '2025'),
                    new OA\Property(property: 'isbn', type: 'string', nullable: true),
                    new OA\Property(property: 'ddc_number', type: 'string', nullable: true, example: '025.3'),
                    new OA\Property(property: 'catalog_call_number', type: 'string', nullable: true, example: '025.3 PEN p'),
                    new OA\Property(property: 'subject_topic', type: 'string', nullable: true),
                    new OA\Property(property: 'material_type', type: 'string', nullable: true, example: 'Monograf'),
                    new OA\Property(property: 'media_type', type: 'string', nullable: true),
                    new OA\Property(property: 'language', type: 'string', nullable: true, example: 'ind'),
                    new OA\Property(property: 'is_quarantine', type: 'boolean', example: false),
                    new OA\Property(property: 'barcode_no', type: 'string', nullable: true, example: 'ATLAS-000101'),
                    new OA\Property(property: 'item_number', type: 'string', nullable: true),
                    new OA\Property(property: 'rfid_no', type: 'string', nullable: true),
                    new OA\Property(property: 'exemplar_call_number', type: 'string', nullable: true),
                    new OA\Property(property: 'price', type: 'number', format: 'float', nullable: true),
                    new OA\Property(property: 'library_location_code', type: 'string', nullable: true),
                    new OA\Property(property: 'room_location_code', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Katalog / eksemplar berhasil disimpan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Validasi gagal', content: new OA\JsonContent(ref: '#/components/schemas/ValidationErrorResponse')),
        ]
    )]
    public function booksStore(): void {}

    #[OA\Get(
        path: '/api/v1/admin/books/{id}',
        operationId: 'sa_books_show',
        summary: 'Detail Katalog Beserta Daftar Eksemplar',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Detail katalog berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Katalog tidak ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function booksShow(): void {}

    #[OA\Put(
        path: '/api/v1/admin/books/{id}',
        operationId: 'sa_books_update',
        summary: 'Perbarui Metadata Katalog Buku',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')),
        responses: [new OA\Response(response: 200, description: 'Metadata katalog diperbarui', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksUpdate(): void {}

    #[OA\Delete(
        path: '/api/v1/admin/books/{id}',
        operationId: 'sa_books_destroy',
        summary: 'Hapus Katalog Beserta Eksemplarnya',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Katalog berhasil dihapus', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/admin/books/{id}/cover',
        operationId: 'sa_books_cover_store',
        summary: 'Unggah & Optimasi Sampul Buku (WebP)',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['cover'],
                    properties: [
                        new OA\Property(property: 'cover', type: 'string', format: 'binary', description: 'Gambar JPG/PNG/WebP maksimal 2 MB'),
                    ]
                )
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Sampul berhasil diunggah dan dikonversi ke WebP', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksCoverStore(): void {}

    #[OA\Delete(
        path: '/api/v1/admin/books/{id}/cover',
        operationId: 'sa_books_cover_destroy',
        summary: 'Hapus Sampul Buku',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Sampul berhasil dihapus', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksCoverDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/admin/books/import',
        operationId: 'sa_books_import_direct',
        summary: 'Impor Langsung Katalog & Stok Opname dari Excel/CSV',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['file'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary', description: 'File xlsx, xls, atau csv maksimal 10 MB'),
                    ]
                )
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Impor selesai', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksImportDirect(): void {}

    #[OA\Post(
        path: '/api/v1/admin/books/import/prepare',
        operationId: 'sa_books_import_prepare',
        summary: 'Tahap 1 Impor Massal: Unggah & Pecah File Excel/CSV menjadi Chunk',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['file'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary', description: 'File xlsx, xls, atau csv maksimal 20 MB'),
                    ]
                )
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Mengembalikan token impor dan total chunk', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksImportPrepare(): void {}

    #[OA\Post(
        path: '/api/v1/admin/books/import/{token}/process',
        operationId: 'sa_books_import_process',
        summary: 'Tahap 2 Impor Massal: Proses Eksekusi per Chunk',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['chunk'],
                properties: [new OA\Property(property: 'chunk', type: 'integer', minimum: 0, example: 0)]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Chunk berhasil diproses', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksImportProcess(): void {}

    #[OA\Delete(
        path: '/api/v1/admin/books/import/{token}',
        operationId: 'sa_books_import_cancel',
        summary: 'Batalkan & Bersihkan Sesi Impor Massal',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'))],
        responses: [new OA\Response(response: 200, description: 'Sesi impor dibatalkan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function booksImportCancel(): void {}

    #[OA\Get(
        path: '/api/v1/admin/collections',
        operationId: 'sa_collections_index',
        summary: 'Daftar Eksemplar Koleksi Fisik dengan Pencarian Spesifik',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'search_column', in: 'query', required: false, schema: new OA\Schema(type: 'string', default: 'all')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [new OA\Response(response: 200, description: 'Daftar eksemplar berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function collectionsIndex(): void {}

    #[OA\Get(
        path: '/api/v1/admin/collections/locations',
        operationId: 'sa_collections_locations',
        summary: 'Daftar Kode Lokasi Perpustakaan & Ruang Eksemplar',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Daftar lokasi koleksi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function collectionsLocations(): void {}

    #[OA\Put(
        path: '/api/v1/admin/collections/{collection_id}',
        operationId: 'sa_collections_update',
        summary: 'Perbarui Data Eksemplar Koleksi',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'collection_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(type: 'object')),
        responses: [new OA\Response(response: 200, description: 'Eksemplar diperbarui', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function collectionsUpdate(): void {}

    #[OA\Delete(
        path: '/api/v1/admin/collections/{collection_id}',
        operationId: 'sa_collections_destroy',
        summary: 'Hapus Eksemplar Koleksi',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'collection_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Eksemplar dihapus', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function collectionsDestroy(): void {}

    #[OA\Get(
        path: '/api/v1/admin/master/catalogs',
        operationId: 'sa_master_catalogs',
        summary: 'Data Mentah Master Katalog',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Seluruh master katalog', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function masterCatalogs(): void {}

    #[OA\Get(
        path: '/api/v1/admin/master/collections',
        operationId: 'sa_master_collections',
        summary: 'Data Mentah Master Eksemplar Koleksi',
        tags: ['06. Katalog, Eksemplar, Sampul & Impor'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Seluruh master koleksi', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function masterCollections(): void {}

    #[OA\Get(
        path: '/api/v1/admin/quarantine',
        operationId: 'sa_quarantine_index',
        summary: 'Daftar Koleksi & Katalog dalam Karantina',
        tags: ['07. Karantina Koleksi'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10)),
        ],
        responses: [new OA\Response(response: 200, description: 'Daftar item karantina & ringkasan metrik', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function quarantineIndex(): void {}

    #[OA\Post(
        path: '/api/v1/admin/quarantine/move',
        operationId: 'sa_quarantine_move',
        summary: 'Pindahkan Koleksi atau Katalog ke Karantina',
        tags: ['07. Karantina Koleksi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['reason'],
                properties: [
                    new OA\Property(property: 'collection_ids', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'catalog_ids', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'reason', type: 'string', maxLength: 255, example: 'Halaman rusak / perlu perbaikan'),
                    new OA\Property(property: 'physical_condition', type: 'string', nullable: true, example: 'Rusak Ringan'),
                    new OA\Property(property: 'notes', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Item dipindahkan ke karantina', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function quarantineMove(): void {}

    #[OA\Post(
        path: '/api/v1/admin/quarantine/{id}/restore',
        operationId: 'sa_quarantine_restore',
        summary: 'Pulihkan Satu Koleksi atau Katalog dari Karantina ke OPAC',
        tags: ['07. Karantina Koleksi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['type'],
                properties: [
                    new OA\Property(property: 'type', type: 'string', enum: ['collection', 'catalog']),
                    new OA\Property(property: 'physical_condition', type: 'string', nullable: true, example: 'Baik'),
                    new OA\Property(property: 'ddc_number', type: 'string', nullable: true),
                    new OA\Property(property: 'catalog_call_number', type: 'string', nullable: true),
                    new OA\Property(property: 'abstract', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Item dipulihkan ke OPAC', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function quarantineRestore(): void {}

    #[OA\Post(
        path: '/api/v1/admin/quarantine/{id}/validate',
        operationId: 'sa_quarantine_validate',
        summary: 'Validasi Metadata Katalog Karantina & Terbitkan ke OPAC',
        tags: ['07. Karantina Koleksi'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['type'],
                properties: [
                    new OA\Property(property: 'type', type: 'string', enum: ['collection', 'catalog'], example: 'catalog'),
                    new OA\Property(property: 'ddc_number', type: 'string', nullable: true),
                    new OA\Property(property: 'catalog_call_number', type: 'string', nullable: true),
                    new OA\Property(property: 'abstract', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Katalog tervalidasi & tayang di OPAC', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function quarantineValidate(): void {}

    #[OA\Post(
        path: '/api/v1/admin/quarantine/bulk-restore',
        operationId: 'sa_quarantine_bulk_restore',
        summary: 'Pulihkan Massal Koleksi/Katalog dari Karantina',
        tags: ['07. Karantina Koleksi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'collection_ids', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'catalog_ids', type: 'array', items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Item terpilih berhasil dipulihkan', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function quarantineBulkRestore(): void {}

    #[OA\Post(
        path: '/api/v1/admin/quarantine/bulk-delete',
        operationId: 'sa_quarantine_bulk_delete',
        summary: 'Hapus Permanen Massal Koleksi/Katalog dari Karantina',
        tags: ['07. Karantina Koleksi'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'collection_ids', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'catalog_ids', type: 'array', items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Item terpilih dihapus permanen', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))]
    )]
    public function quarantineBulkDelete(): void {}
}
