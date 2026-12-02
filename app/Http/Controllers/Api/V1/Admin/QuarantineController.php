<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogResource;
use App\Http\Resources\CollectionResource;
use App\Models\Admin;
use App\Models\Catalog;
use App\Models\Collection;
use App\Services\AdminActivityLogger;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QuarantineController extends Controller
{
    /**
     * Recalculate and update copy counts for a catalog.
     */
    protected function syncCatalogCopyCounts(int $catalogId): void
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

    /**
     * Menampilkan daftar koleksi/katalog yang sedang dikarantina dengan filter dan metrik.
     */
    public function index(Request $request): JsonResponse
    {
        // 1. Ambil koleksi eksemplar fisik yang dikarantina
        $collectionQuery = Collection::with('catalog')
            ->where(function ($q) {
                $q->where('is_quarantine', true)
                  ->orWhere('availability_status', 'QUARANTINED');
            });

        // 2. Ambil juga katalog yang dikarantina pada level judul
        $catalogQuery = Catalog::with('collections')
            ->where('is_quarantine', true);

        // Search query
        if ($request->filled('search')) {
            $search = $request->search;
            $collectionQuery->where(function ($q) use ($search) {
                $q->where('barcode_no', 'like', "%{$search}%")
                  ->orWhere('item_number', 'like', "%{$search}%")
                  ->orWhere('quarantine_reason', 'like', "%{$search}%")
                  ->orWhereHas('catalog', function ($cq) use ($search) {
                      $cq->where('title', 'like', "%{$search}%")
                         ->orWhere('author_main', 'like', "%{$search}%")
                         ->orWhere('publisher', 'like', "%{$search}%")
                         ->orWhere('isbn', 'like', "%{$search}%");
                  });
            });

            $catalogQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('author_main', 'like', "%{$search}%")
                  ->orWhere('publisher', 'like', "%{$search}%")
                  ->orWhere('isbn', 'like', "%{$search}%")
                  ->orWhere('quarantine_reason', 'like', "%{$search}%");
            });
        }

        $quarantinedCollections = $collectionQuery->orderBy('id', 'desc')->get();
        $quarantinedCatalogs = $catalogQuery->orderBy('id', 'desc')->get();

        // Gabungkan item karantina
        $allItems = collect();

        // Tambahkan koleksi yang dikarantina
        foreach ($quarantinedCollections as $col) {
            $cat = $col->catalog;
            $allItems->push([
                'id'                   => $col->id,
                'db_id'                => $col->id,
                'is_collection'        => true,
                'collection_id'        => $col->id,
                'catalog_id'           => $col->catalog_id,
                'barcode_no'           => $col->barcode_no,
                'item_number'          => $col->item_number,
                'rfid_no'              => $col->rfid_no,
                'physical_condition'   => $col->physical_condition ?? 'Rusak',
                'quarantine_reason'    => $col->quarantine_reason ?? 'Kerusakan fisik / Karantina',
                'quarantine_notes'     => $col->quarantine_notes,
                'availability_status'  => $col->availability_status,
                'title'                => $cat?->title ?? 'Judul Tidak Diketahui',
                'subtitle'             => $cat?->subtitle,
                'author_main'          => $cat?->author_main ?? 'Penulis Tidak Diketahui',
                'edition'              => $cat?->edition ?? 'Cet. 1',
                'publisher'            => $cat?->publisher ?? 'Perpustakaan',
                'publish_city'         => $cat?->publish_city ?? '',
                'publish_year'         => $cat?->publish_year ?? '2026',
                'pages'                => $cat?->pages ?? '-',
                'dimension'            => $cat?->dimension ?? '',
                'isbn'                 => $cat?->isbn ?? '-',
                'ddc_number'           => $cat?->ddc_number ?? '',
                'catalog_call_number'  => $col->exemplar_call_number ?: ($cat?->catalog_call_number ?? ''),
                'subject_topic'        => $cat?->subject_topic ?? 'Koleksi Umum',
                'abstract'             => $cat?->abstract ?? '',
                'is_rda'               => true,
                'total_copies'         => $cat?->total_copies ?? 1,
                'available_copies'     => $cat?->available_copies ?? 0,
                'collections'          => $cat ? CollectionResource::collection($cat->collections) : [],
            ]);
        }

        // Tambahkan katalog yang dikarantina langsung (jika seluruh judul dikarantina dan belum tercakup per eksemplar)
        foreach ($quarantinedCatalogs as $cat) {
            // Hindari duplikasi jika seluruh eksemplarnya sudah masuk list
            $hasCollectionListed = $quarantinedCollections->contains('catalog_id', $cat->id);
            if (!$hasCollectionListed) {
                $allItems->push([
                    'id'                   => $cat->id,
                    'db_id'                => $cat->id,
                    'is_collection'        => false,
                    'collection_id'        => null,
                    'catalog_id'           => $cat->id,
                    'barcode_no'           => null,
                    'item_number'          => null,
                    'rfid_no'              => null,
                    'physical_condition'   => 'Rusak',
                    'quarantine_reason'    => $cat->quarantine_reason ?? 'Data katalog dikarantina',
                    'quarantine_notes'     => null,
                    'availability_status'  => 'QUARANTINED',
                    'title'                => $cat->title,
                    'subtitle'             => $cat->subtitle,
                    'author_main'          => $cat->author_main ?? 'Penulis Tidak Diketahui',
                    'edition'              => $cat->edition ?? 'Cet. 1',
                    'publisher'            => $cat->publisher ?? 'Perpustakaan',
                    'publish_city'         => $cat->publish_city ?? '',
                    'publish_year'         => $cat->publish_year ?? '2026',
                    'pages'                => $cat->pages ?? '-',
                    'dimension'            => $cat->dimension ?? '',
                    'isbn'                 => $cat->isbn ?? '-',
                    'ddc_number'           => $cat->ddc_number ?? '',
                    'catalog_call_number'  => $cat->catalog_call_number ?? '',
                    'subject_topic'        => $cat->subject_topic ?? 'Koleksi Umum',
                    'abstract'             => $cat->abstract ?? '',
                    'is_rda'               => true,
                    'total_copies'         => $cat->total_copies,
                    'available_copies'     => $cat->available_copies,
                    'collections'          => CollectionResource::collection($cat->collections),
                ]);
            }
        }

        // Filter category jika ada
        if ($request->filled('category') && $request->category !== 'all') {
            $cat = $request->category;
            $allItems = $allItems->filter(function ($item) use ($cat) {
                $reason = strtolower($item['quarantine_reason'] ?? '');
                if ($cat === 'duplikasi') {
                    return str_contains($reason, 'duplikasi');
                } elseif ($cat === 'dihapus_sementara') {
                    return str_contains($reason, 'hapus') || str_contains($reason, 'write-off');
                } elseif ($cat === 'data_belum_lengkap') {
                    return empty($item['ddc_number']) || $item['ddc_number'] === '-' || str_contains($reason, 'belum') || str_contains($reason, 'rusak');
                }
                return true;
            })->values();
        }

        $perPage = (int) $request->input('per_page', 10);
        $page = (int) $request->input('page', 1);
        $paginated = $allItems->slice(($page - 1) * $perPage, $perPage)->values();

        // Calculate metrics
        // Total unik: eksemplar karantina + judul karantina yang belum terwakili eksemplarnya
        // (sama dengan jumlah baris di daftar & angka di Dashboard)
        $totalQuarantine = self::countUniqueQuarantine();

        $duplicates = Collection::where('quarantine_reason', 'like', '%duplikasi%')->count()
            + Catalog::where('quarantine_reason', 'like', '%duplikasi%')->count();

        $temporaryDeleted = Collection::where(function ($q) {
            $q->where('quarantine_reason', 'like', '%hapus%')
              ->orWhere('quarantine_reason', 'like', '%write-off%');
        })->count() + Catalog::where(function ($q) {
            $q->where('quarantine_reason', 'like', '%hapus%')
              ->orWhere('quarantine_reason', 'like', '%write-off%');
        })->count();

        $incompleteData = Collection::where(function ($q) {
            $q->where('quarantine_reason', 'like', '%belum%')
              ->orWhere('quarantine_reason', 'like', '%rusak%');
        })->count() + Catalog::where(function ($q) {
            $q->whereNull('ddc_number')
              ->orWhere('ddc_number', '')
              ->orWhere('ddc_number', '-')
              ->orWhere('quarantine_reason', 'like', '%belum%')
              ->orWhere('quarantine_reason', 'like', '%rusak%');
        })->count();

        return response()->json([
            'success' => true,
            'message' => 'Daftar katalog & eksemplar karantina berhasil diambil.',
            'data'    => [
                'data'         => $paginated,
                'total'        => $allItems->count(),
                'per_page'     => $perPage,
                'current_page' => $page,
                'last_page'    => (int) ceil($allItems->count() / max(1, $perPage)),
            ],
            'metrics' => [
                'total_quarantine'   => $totalQuarantine,
                'duplicates'         => $duplicates,
                'incomplete_data'    => $incompleteData,
                'temporary_deleted'  => $temporaryDeleted,
            ],
        ], 200);
    }

    /**
     * Jumlah item karantina tanpa duplikasi: setiap eksemplar karantina dihitung satu,
     * ditambah judul karantina yang tidak punya eksemplar karantina di daftar.
     */
    public static function countUniqueQuarantine(): int
    {
        $isQuarantinedCollection = function ($q) {
            $q->where('is_quarantine', true)
              ->orWhere('availability_status', 'QUARANTINED');
        };

        $collections = Collection::where($isQuarantinedCollection)->count();
        $catalogsOnly = Catalog::where('is_quarantine', true)
            ->whereDoesntHave('collections', $isQuarantinedCollection)
            ->count();

        return $collections + $catalogsOnly;
    }

    /**
     * Memindahkan koleksi atau katalog ke keranjang karantina.
     */
    public function moveToQuarantine(Request $request): JsonResponse
    {
        $request->validate([
            'collection_ids'     => ['nullable', 'array'],
            'catalog_ids'        => ['nullable', 'array'],
            'items'              => ['nullable', 'array'],
            'reason'             => ['required', 'string', 'max:255'],
            'physical_condition' => ['nullable', 'string'],
            'category'           => ['nullable', 'string'],
            'notes'              => ['nullable', 'string'],
        ]);

        $reason = $request->reason;
        if ($request->filled('notes')) {
            $reason .= '. ' . $request->notes;
        }

        $physicalCondition = $request->input('physical_condition', 'Rusak');

        DB::beginTransaction();
        try {
            $catalogIdsToSync = [];

            // 1. Tangani koleksi spesifik (HANYA eksemplar terpilih yang masuk karantina)
            $collectionIds = $request->collection_ids ?? [];
            if (!empty($request->items)) {
                foreach ($request->items as $it) {
                    if (is_array($it)) {
                        if (!empty($it['collection_id'])) $collectionIds[] = $it['collection_id'];
                        elseif (!empty($it['id'])) $collectionIds[] = $it['id'];
                    } elseif (is_numeric($it)) {
                        $collectionIds[] = $it;
                    }
                }
            }
            $collectionIds = array_unique(array_filter($collectionIds));

            if (!empty($collectionIds)) {
                $collections = Collection::whereIn('id', $collectionIds)->get();
                foreach ($collections as $col) {
                    $col->update([
                        'is_quarantine'       => true,
                        'availability_status' => 'QUARANTINED',
                        'physical_condition'  => $physicalCondition,
                        'quarantine_reason'   => $reason,
                        'quarantine_notes'    => $request->notes,
                    ]);

                    $catalogIdsToSync[] = $col->catalog_id;
                }
            }

            // 2. Tangani katalog langsung (hanya jika memang ditargetkan di level katalog secara eksplisit)
            $catalogIds = $request->catalog_ids ?? [];
            if (!empty($catalogIds) && empty($collectionIds)) {
                $catalogs = Catalog::whereIn('id', $catalogIds)->get();
                foreach ($catalogs as $cat) {
                    $cat->update([
                        'is_quarantine'     => true,
                        'quarantine_reason' => $reason,
                    ]);
                    // Karantina seluruh eksemplarnya juga
                    Collection::where('catalog_id', $cat->id)->update([
                        'is_quarantine'       => true,
                        'availability_status' => 'QUARANTINED',
                        'physical_condition'  => $physicalCondition,
                        'quarantine_reason'   => $reason,
                        'quarantine_notes'    => $request->notes,
                    ]);
                    $catalogIdsToSync[] = $cat->id;
                }
            }

            // Sync copy counts untuk semua katalog yang terdampak
            foreach (array_unique($catalogIdsToSync) as $catId) {
                $catalog = Catalog::find($catId);
                $catalog?->recalculateCopies();
            }

            DB::commit();

            $admin = $request->user();
            if ($admin instanceof Admin) {
                app(AdminActivityLogger::class)->log(
                    $request,
                    $admin,
                    'quarantine_moved',
                    null,
                    [
                        'action' => ['from' => null, 'to' => 'Pindah ke Karantina'],
                        'reason' => ['from' => null, 'to' => $reason],
                    ],
                    "Pemindahan koleksi buku ke karantina. Alasan: {$reason}.",
                    null,
                    'Karantina Koleksi'
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Koleksi berhasil dipindahkan ke keranjang karantina.',
            ], 200);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal memindahkan ke karantina: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Memulihkan / menerbitkan satu eksemplar atau satu katalog dari karantina ke OPAC publik.
     * Body: type (collection|catalog), lalu untuk katalog: ddc_number, catalog_call_number, abstract.
     *
     * Jenisnya wajib disebut. Dulu id dicari sebagai eksemplar dulu lalu sebagai katalog, padahal
     * id eksemplar dan id katalog bisa bernilai sama, sehingga item yang salah ikut terpulihkan.
     */
    public function restore(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'type'                => ['required', 'in:collection,catalog'],
            'physical_condition'  => ['nullable', 'string', 'max:50'],
            'ddc_number'          => ['nullable', 'string', 'max:50'],
            'catalog_call_number' => ['nullable', 'string', 'max:100'],
            'abstract'            => ['nullable', 'string'],
        ], [
            'type.required' => 'Sebutkan yang dipulihkan: eksemplar atau katalog.',
        ]);

        if ($validated['type'] === 'collection') {
            $collection = Collection::with('catalog')->find($id);
            if (! $collection || ! $this->isQuarantinedCollection($collection)) {
                return response()->json([
                    'success' => false,
                    'message' => "Eksemplar #{$id} tidak ditemukan di karantina.",
                ], 404);
            }

            DB::transaction(fn () => $this->restoreCollection($collection, $validated['physical_condition'] ?? 'Baik'));
            $this->logRestore($request, 'quarantine_restored', "Pemulihan eksemplar {$collection->barcode_no} ({$collection->catalog?->title}) dari karantina.");

            return response()->json([
                'success' => true,
                'message' => "Eksemplar {$collection->barcode_no} berhasil dipulihkan ke status Tersedia.",
                'data'    => new CollectionResource($collection->fresh('catalog')),
            ], 200);
        }

        $catalog = Catalog::find($id);
        if (! $catalog) {
            return response()->json([
                'success' => false,
                'message' => "Katalog #{$id} tidak ditemukan.",
            ], 404);
        }

        $metadata = array_filter([
            'ddc_number'          => $validated['ddc_number'] ?? null,
            'catalog_call_number' => $validated['catalog_call_number'] ?? null,
            'abstract'            => $validated['abstract'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        DB::transaction(fn () => $this->restoreCatalog($catalog, $metadata));
        $this->logRestore($request, 'quarantine_restored', "Penerbitan katalog \"{$catalog->title}\" dari karantina ke OPAC.");

        return response()->json([
            'success' => true,
            'message' => "Katalog \"{$catalog->title}\" berhasil diterbitkan ke OPAC publik.",
            'data'    => new CatalogResource($catalog->fresh('collections')),
        ], 200);
    }

    /**
     * Memulihkan massal eksemplar dan katalog terpilih ke OPAC publik.
     * Body: collection_ids[], catalog_ids[] (dikirim terpisah, lihat restore()).
     */
    public function bulkRestore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'collection_ids'   => ['nullable', 'array'],
            'collection_ids.*' => ['integer'],
            'catalog_ids'      => ['nullable', 'array'],
            'catalog_ids.*'    => ['integer'],
        ]);

        $collectionIds = collect($validated['collection_ids'] ?? [])->unique()->values();
        $catalogIds = collect($validated['catalog_ids'] ?? [])->unique()->values();

        if ($collectionIds->isEmpty() && $catalogIds->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih minimal satu eksemplar atau katalog untuk dipulihkan.',
            ], 422);
        }

        // Hanya eksemplar yang memang dikarantina; eksemplar yang sedang dipinjam tidak disentuh
        $collections = Collection::with('catalog')->whereIn('id', $collectionIds)->get()
            ->filter(fn (Collection $c) => $this->isQuarantinedCollection($c));
        $catalogs = Catalog::whereIn('id', $catalogIds)->get();

        DB::transaction(function () use ($collections, $catalogs) {
            foreach ($collections as $collection) {
                $this->restoreCollection($collection, 'Baik');
            }
            foreach ($catalogs as $catalog) {
                $this->restoreCatalog($catalog, []);
            }
        });

        $parts = array_filter([
            $collections->count() ? $collections->count() . ' eksemplar' : null,
            $catalogs->count() ? $catalogs->count() . ' katalog' : null,
        ]);
        $summary = $parts ? implode(' dan ', $parts) : 'Tidak ada item';
        $this->logRestore($request, 'quarantine_bulk_restored', "Pemulihan massal dari karantina: {$summary}.");

        return response()->json([
            'success' => true,
            'message' => "{$summary} berhasil dipulihkan ke status Tersedia / OPAC publik.",
            'data'    => [
                'restored_collections' => $collections->count(),
                'restored_catalogs'    => $catalogs->count(),
                'skipped_collections'  => $collectionIds->count() - $collections->count(),
            ],
        ], 200);
    }

    private function isQuarantinedCollection(Collection $collection): bool
    {
        return $collection->is_quarantine || $collection->availability_status === 'QUARANTINED';
    }

    private function restoreCollection(Collection $collection, string $condition): void
    {
        $collection->update([
            'is_quarantine'       => false,
            'availability_status' => 'AVAILABLE',
            'physical_condition'  => $condition,
            'quarantine_reason'   => null,
            'quarantine_notes'    => null,
        ]);

        $catalog = $collection->catalog;
        if ($catalog) {
            if ($catalog->is_quarantine) {
                $catalog->update(['is_quarantine' => false, 'quarantine_reason' => null]);
            }
            $catalog->recalculateCopies();
        }
    }

    /**
     * Terbitkan katalog dan kembalikan ke rak hanya eksemplarnya yang dikarantina.
     * Eksemplar yang sedang dipinjam, direservasi, atau dicari tetap pada statusnya.
     */
    private function restoreCatalog(Catalog $catalog, array $metadata): void
    {
        $catalog->update(array_merge(['is_quarantine' => false, 'quarantine_reason' => null], $metadata));

        Collection::where('catalog_id', $catalog->id)
            ->where(fn ($q) => $q->where('is_quarantine', true)->orWhere('availability_status', 'QUARANTINED'))
            ->update([
                'is_quarantine'       => false,
                'availability_status' => 'AVAILABLE',
                'physical_condition'  => 'Baik',
                'quarantine_reason'   => null,
                'quarantine_notes'    => null,
            ]);

        if (! empty($catalog->catalog_call_number)) {
            Collection::where('catalog_id', $catalog->id)
                ->where(fn ($q) => $q->whereNull('exemplar_call_number')->orWhere('exemplar_call_number', ''))
                ->update(['exemplar_call_number' => $catalog->catalog_call_number]);
        }

        $catalog->recalculateCopies();
    }

    private function logRestore(Request $request, string $action, string $description): void
    {
        $admin = $request->user();
        if ($admin instanceof Admin) {
            app(AdminActivityLogger::class)->log($request, $admin, $action, null, [], $description, null, 'Karantina Koleksi');
        }
    }

    /**
     * Menghapus massal katalog atau eksemplar karantina permanen.
     */
    public function bulkDestroy(Request $request): JsonResponse
    {
        // Id eksemplar dan id katalog dikirim terpisah. Dulu satu daftar "ids" dipakai untuk keduanya,
        // sehingga menghapus eksemplar #N ikut menghapus katalog lain yang kebetulan ber-id N.
        $validated = $request->validate([
            'collection_ids'   => ['nullable', 'array'],
            'collection_ids.*' => ['integer'],
            'catalog_ids'      => ['nullable', 'array'],
            'catalog_ids.*'    => ['integer'],
        ]);

        $collectionIds = collect($validated['collection_ids'] ?? [])->unique()->values();
        $catalogIds = collect($validated['catalog_ids'] ?? [])->unique()->values();

        if ($collectionIds->isEmpty() && $catalogIds->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih minimal satu eksemplar atau katalog untuk dihapus.',
            ], 422);
        }

        // Eksemplar yang ikut terhapus: yang dipilih langsung dan semua eksemplar milik katalog yang dipilih
        $affectedCollectionIds = $collectionIds->merge(Collection::whereIn('catalog_id', $catalogIds)->pluck('id'));
        if ($blocked = Collection::deletionBlockReason($affectedCollectionIds)) {
            return response()->json(['success' => false, 'message' => $blocked], 422);
        }

        DB::beginTransaction();
        try {
            $collections = Collection::whereIn('id', $collectionIds)->get();
            $catalogsToSync = $collections->pluck('catalog_id')->unique()->diff($catalogIds);

            foreach ($collections as $col) {
                $col->delete();
            }

            Collection::whereIn('catalog_id', $catalogIds)->delete();
            Catalog::whereIn('id', $catalogIds)->delete();

            foreach ($catalogsToSync as $catId) {
                Catalog::find($catId)?->recalculateCopies();
            }

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus massal: ' . $e->getMessage(),
            ], 500);
        }

        $summary = trim(
            ($collections->count() ? $collections->count() . ' eksemplar' : '')
            . ($collections->count() && $catalogIds->count() ? ' dan ' : '')
            . ($catalogIds->count() ? $catalogIds->count() . ' katalog' : '')
        );

        $admin = $request->user();
        if ($admin instanceof Admin) {
            app(AdminActivityLogger::class)->log(
                $request,
                $admin,
                'quarantine_bulk_deleted',
                null,
                [
                    'barcode_no'  => ['from' => $collections->pluck('barcode_no')->implode(', ') ?: null, 'to' => null],
                    'catalog_ids' => ['from' => $catalogIds->implode(', ') ?: null, 'to' => null],
                ],
                "Penghapusan permanen dari Karantina Koleksi: {$summary}.",
                null,
                'Karantina Koleksi'
            );
        }

        return response()->json([
            'success' => true,
            'message' => "{$summary} berhasil dihapus permanen.",
        ], 200);
    }

    /**
     * Validasi metadata katalog karantina & simpan call number/DDC lalu terbitkan ke OPAC.
     */
    public function validateCatalog(Request $request, int $id): JsonResponse
    {
        return $this->restore($request, $id);
    }
}
