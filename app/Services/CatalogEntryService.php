<?php

namespace App\Services;

use App\Exceptions\BackgroundTaskRejected;
use App\Models\Admin;
use App\Models\Catalog;
use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Simpan katalog baru beserta eksemplarnya (Entri Katalog). Dijalankan oleh worker antrean.
 */
class CatalogEntryService
{
    public function __construct(private readonly AdminActivityLogger $activityLogger)
    {
    }

    /**
     * @param  array  $validated  hasil StoreBookRequest::validated()
     * @param  array<int, string>  $itemNumbers  No. Induk per eksemplar (sudah dipecah dari rentang)
     * @return array{catalog: Catalog, collections: array<int, Collection>}
     */
    public function create(array $validated, array $itemNumbers, Admin $admin, Request $request): array
    {
        [$catalog, $createdCollections] = DB::transaction(function () use ($validated, $itemNumbers) {
            // Diperiksa ulang di worker: admin lain bisa memakai No. Induk yang sama sejak permintaan diterima
            $taken = Collection::whereIn('item_number', $itemNumbers)->orderBy('item_number')->lockForUpdate()->pluck('item_number');
            if ($taken->isNotEmpty()) {
                $shown = $taken->take(3)->implode(', ') . ($taken->count() > 3 ? ', …' : '');
                throw new BackgroundTaskRejected("No. Induk {$shown} baru saja dipakai eksemplar lain. Katalog tidak disimpan.");
            }

            if (! empty($validated['catalog_id'])) {
                // Opsi A: Tambahkan stok eksemplar baru ke catalog_id eksisting
                $catalog = Catalog::find($validated['catalog_id']);
                if (! $catalog) {
                    throw new BackgroundTaskRejected('Katalog tujuan sudah dihapus. Eksemplar tidak disimpan.');
                }
            } else {
                // Opsi B: Buat data master catalog baru
                $catalog = Catalog::create([
                    'material_type'               => $validated['material_type'] ?? 'Monograf',
                    'media_type'                  => $validated['media_type'] ?? 'Tercetak',
                    'title'                       => $validated['title'],
                    'subtitle'                    => $validated['subtitle'] ?? null,
                    'statement_of_responsibility' => $validated['statement_of_responsibility'] ?? null,
                    'author_main'                 => $validated['author_main'] ?? null,
                    'author_corporate'            => $validated['author_corporate'] ?? null,
                    'author_additional_person'    => $validated['author_additional_person'] ?? null,
                    'author_additional_corporate' => $validated['author_additional_corporate'] ?? null,
                    'edition'                     => $validated['edition'] ?? null,
                    'publish_city'                => $validated['publish_city'] ?? null,
                    'publisher'                   => $validated['publisher'] ?? null,
                    'publish_year'                => $validated['publish_year'] ?? null,
                    'pages'                       => $validated['pages'] ?? null,
                    'dimension'                   => $validated['dimension'] ?? null,
                    'isbn'                        => $validated['isbn'] ?? null,
                    'issn'                        => $validated['issn'] ?? null,
                    'ismn'                        => $validated['ismn'] ?? null,
                    'ddc_number'                  => $validated['ddc_number'] ?? null,
                    'catalog_call_number'         => $validated['catalog_call_number'] ?? null,
                    'subject_topic'               => $validated['subject_topic'] ?? null,
                    'language'                    => $validated['language'] ?? 'Indonesia',
                    'abstract'                    => $validated['abstract'] ?? null,
                    'serial_edition'              => $validated['serial_edition'] ?? null,
                    'serial_publish_date'         => $validated['serial_publish_date'] ?? null,
                    'serial_accompanying_material'=> $validated['serial_accompanying_material'] ?? null,
                    'serial_notes'                => $validated['serial_notes'] ?? null,
                    'is_quarantine'               => $validated['is_quarantine'] ?? false,
                ]);
            }

            // Satu eksemplar fisik per No. Induk
            $baseBarcode = $validated['barcode_no']
                ?? 'BC-' . date('Ymd') . '-' . str_pad((string) $catalog->id, 4, '0', STR_PAD_LEFT);
            $createdCollections = [];

            foreach ($itemNumbers as $i => $itemNumber) {
                // ID Buku isian petugas dipakai apa adanya untuk eksemplar pertama
                $barcode = ($i === 0 && ! empty($validated['barcode_no'])) ? $baseBarcode : null;
                $counter = $i;
                while ($barcode === null || Collection::where('barcode_no', $barcode)->exists()) {
                    $barcode = $counter === 0 ? $baseBarcode : $baseBarcode . '-' . $counter;
                    $counter++;
                }

                $createdCollections[] = Collection::create([
                    'catalog_id'            => $catalog->id,
                    'item_number'           => $itemNumber,
                    'barcode_no'            => $barcode,
                    'rfid_no'               => $i === 0 ? ($validated['rfid_no'] ?? null) : null,
                    'exemplar_call_number'  => $validated['exemplar_call_number'] ?? $catalog->catalog_call_number,
                    'procurement_date'      => $validated['procurement_date'] ?? now(),
                    'source_type'           => $validated['source_type'] ?? 'Pembelian',
                    'source_name'           => $validated['source_name'] ?? null,
                    'currency'              => $validated['currency'] ?? 'IDR',
                    'price'                 => $validated['price'] ?? 0,
                    'library_location_code' => $validated['library_location_code'] ?? 'PUSDA',
                    'room_location_code'    => $validated['room_location_code'] ?? 'Lantai 1',
                    'access_type'           => $validated['access_type'] ?? Collection::ACCESS_BORROWABLE,
                    'category'              => $validated['category'] ?? 'Koleksi Umum',
                    'availability_status'   => $validated['availability_status'] ?? 'AVAILABLE',
                    'is_quarantine'         => $validated['collection_is_quarantine'] ?? false,
                ]);
            }

            $this->syncCopyCounts($catalog->id);

            return [$catalog, $createdCollections];
        });

        $first = $createdCollections[0];
        $copyCount = count($createdCollections);

        $this->activityLogger->log(
            $request,
            $admin,
            'book_created',
            null,
            [
                'title'       => ['from' => null, 'to' => $catalog->title],
                'barcode_no'  => ['from' => null, 'to' => $first->barcode_no],
                'item_number' => ['from' => null, 'to' => $copyCount > 1
                    ? $itemNumbers[0] . ' s.d. ' . end($itemNumbers)
                    : $itemNumbers[0]],
            ],
            "Pendaftaran judul buku baru: {$catalog->title} ({$copyCount} eksemplar, Barcode: {$first->barcode_no}).",
            ['id' => $catalog->id, 'name' => $catalog->title, 'username' => $first->barcode_no, 'role' => 'Katalog Buku'],
            'Master Buku & Koleksi'
        );

        return ['catalog' => $catalog, 'collections' => $createdCollections];
    }

    private function syncCopyCounts(int $catalogId): void
    {
        $total = Collection::where('catalog_id', $catalogId)->count();
        $available = Collection::where('catalog_id', $catalogId)
            ->where('availability_status', 'AVAILABLE')
            ->where('is_quarantine', false)
            ->count();

        Catalog::where('id', $catalogId)->update([
            'total_copies'     => $total,
            'available_copies' => $available,
        ]);
    }
}
