<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                          => $this->id,
            'material_type'               => $this->material_type,
            'media_type'                  => $this->media_type,
            'title'                       => $this->title,
            'subtitle'                    => $this->subtitle,
            'statement_of_responsibility' => $this->statement_of_responsibility,
            'author_main'                 => $this->author_main,
            'author_corporate'            => $this->author_corporate,
            'author_additional_person'    => $this->author_additional_person,
            'author_additional_corporate' => $this->author_additional_corporate,
            'edition'                     => $this->edition,
            'publish_city'                => $this->publish_city,
            'publisher'                   => $this->publisher,
            'publish_year'                => $this->publish_year,
            'pages'                       => $this->pages,
            'dimension'                   => $this->dimension,
            'isbn'                        => $this->isbn,
            'issn'                        => $this->issn,
            'ismn'                        => $this->ismn,
            'ddc_number'                  => $this->ddc_number,
            'catalog_call_number'         => $this->catalog_call_number,
            'subject_topic'               => $this->subject_topic,
            'language'                    => $this->language,
            'abstract'                    => $this->abstract,
            'cover_url'                   => $this->cover_url,
            'total_copies'                => (int) $this->total_copies,
            'available_copies'            => (int) $this->available_copies,
            'borrowed_copies'             => $this->relationLoaded('collections')
                                                ? $this->collections->where('availability_status', 'BORROWED')->count()
                                                : $this->collections()->where('availability_status', 'BORROWED')->count(),
            'quarantined_copies'          => $this->relationLoaded('collections')
                                                ? $this->collections->filter(fn($c) => $c->is_quarantine || $c->availability_status === 'QUARANTINED')->count()
                                                : $this->collections()->where(fn($q) => $q->where('is_quarantine', true)->orWhere('availability_status', 'QUARANTINED'))->count(),
            'damaged_copies'              => $this->relationLoaded('collections')
                                                ? $this->collections->filter(fn($c) => in_array($c->physical_condition, ['Rusak', 'Rusak Ringan', 'Rusak Berat']))->count()
                                                : $this->collections()->whereIn('physical_condition', ['Rusak', 'Rusak Ringan', 'Rusak Berat'])->count(),
            // Akses pinjam (kolom AKSES per eksemplar). 'borrowable' = ada eksemplar yang boleh dipinjam,
            // 'not_borrowable' = semua eksemplar hanya baca di tempat, 'none' = belum ada eksemplar.
            'borrowable_copies'           => $borrowable = $this->borrowableCopies(),
            'loan_access'                 => $borrowable > 0 ? 'borrowable' : ($this->activeCopies() > 0 ? 'not_borrowable' : 'none'),
            'is_quarantine'               => (bool) $this->is_quarantine,
            'quarantine_reason'           => $this->quarantine_reason,
            'collections'                 => CollectionResource::collection($this->whenLoaded('collections')),
            'created_at'                  => $this->created_at?->toDateTimeString(),
            'updated_at'                  => $this->updated_at?->toDateTimeString(),
        ];
    }

    /** Eksemplar di luar karantina yang aksesnya boleh dipinjam. Memakai hitungan withCount bila sudah dimuat. */
    private function borrowableCopies(): int
    {
        if (isset($this->borrowable_copies_count)) {
            return (int) $this->borrowable_copies_count;
        }
        if ($this->relationLoaded('collections')) {
            return $this->collections->filter(fn ($c) => ! $c->is_quarantine && $c->isBorrowable())->count();
        }

        return $this->collections()->where('is_quarantine', false)->borrowable()->count();
    }

    /** Eksemplar di luar karantina, apa pun aksesnya. */
    private function activeCopies(): int
    {
        if (isset($this->active_copies_count)) {
            return (int) $this->active_copies_count;
        }
        if ($this->relationLoaded('collections')) {
            return $this->collections->where('is_quarantine', false)->count();
        }

        return $this->collections()->where('is_quarantine', false)->count();
    }
}
