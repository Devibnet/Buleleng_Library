<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Collection extends Model
{
    use HasFactory;

    protected $table = 'collections';

    /**
     * Eksemplar tidak ditemukan di rak saat verifikasi reservasi. Tidak dihitung tersedia dan
     * tidak bisa direservasi sampai petugas menandainya ditemukan di menu Reservasi.
     */
    public const STATUS_MISSING = 'MISSING';

    /**
     * Status eksemplar yang hanya boleh diberikan oleh transaksi sirkulasi, beserta status pinjaman
     * yang memegangnya.
     */
    public const CIRCULATION_HOLDERS = [
        'BORROWED'         => [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE],
        'PENDING_CHECK'    => [Loan::STATUS_PENDING_CHECK],
        'READY_FOR_PICKUP' => [Loan::STATUS_READY_FOR_PICKUP],
        'RESERVED'         => [Loan::STATUS_RESERVED],
    ];

    /** Status pinjaman yang berarti eksemplar sedang dipinjam atau direservasi */
    public const ACTIVE_LOAN_STATUSES = [
        Loan::STATUS_BORROWED,
        Loan::STATUS_OVERDUE,
        Loan::STATUS_PENDING_CHECK,
        Loan::STATUS_READY_FOR_PICKUP,
        Loan::STATUS_RESERVED,
    ];

    /**
     * Alasan eksemplar-eksemplar ini tidak boleh dihapus: masih ada pinjaman atau reservasi aktif.
     * Menghapus eksemplar ikut menghapus pinjamannya (foreign key cascade), jadi transaksi yang masih
     * berjalan harus diselesaikan dulu lewat Pengembalian atau Reservasi. Null bila boleh dihapus.
     */
    public static function deletionBlockReason(iterable $collectionIds): ?string
    {
        $ids = collect($collectionIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return null;
        }

        $active = Loan::with('collection:id,barcode_no')
            ->whereIn('collection_id', $ids)
            ->whereIn('status', self::ACTIVE_LOAN_STATUSES)
            ->get(['id', 'loan_number', 'reservation_code', 'collection_id', 'status']);

        if ($active->isEmpty()) {
            return null;
        }

        $examples = $active->take(3)->map(function (Loan $loan) {
            $kind = in_array($loan->status, [Loan::STATUS_BORROWED, Loan::STATUS_OVERDUE], true) ? 'dipinjam' : 'direservasi';

            return ($loan->collection?->barcode_no ?? "#{$loan->collection_id}") . " ({$kind}, " . ($loan->reservation_code ?: $loan->loan_number) . ')';
        })->implode(', ');
        $more = $active->count() > 3 ? ' dan ' . ($active->count() - 3) . ' lainnya' : '';

        return "Tidak bisa dihapus karena masih ada eksemplar yang dipinjam atau direservasi: {$examples}{$more}. "
            . 'Selesaikan lewat menu Pengembalian atau Reservasi terlebih dahulu.';
    }

    /**
     * Apakah status sirkulasi eksemplar ini memang dipegang pinjaman atau reservasi yang aktif.
     */
    public static function heldByCirculation(self $collection): bool
    {
        $loanStatuses = self::CIRCULATION_HOLDERS[$collection->availability_status] ?? null;

        return $loanStatuses !== null
            && Loan::where('collection_id', $collection->id)->whereIn('status', $loanStatuses)->exists();
    }

    protected $fillable = [
        'catalog_id',
        'item_number',
        'barcode_no',
        'rfid_no',
        'exemplar_call_number',
        'procurement_date',
        'source_type',
        'source_name',
        'currency',
        'price',
        'library_location_code',
        'room_location_code',
        'access_type',
        'category',
        'availability_status',
        'physical_condition',
        'is_quarantine',
        'quarantine_reason',
        'quarantine_notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'procurement_date' => 'date',
            'price' => 'decimal:2',
            'is_quarantine' => 'boolean',
        ];
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class, 'catalog_id');
    }

    public function onsiteReadings(): HasMany
    {
        return $this->hasMany(OnsiteReading::class, 'collection_id');
    }

    public function reservedCollections(): HasMany
    {
        return $this->hasMany(ReservedCollection::class, 'collection_id');
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class, 'collection_id');
    }
}
