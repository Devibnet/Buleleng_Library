<?php

namespace App\Http\Requests;

use App\Models\Collection;
use App\Support\AuthorName;
use App\Support\ItemNumberRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    /**
     * Buang koma/titik koma sisa di awal dan akhir nama pengarang sebelum divalidasi.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(AuthorName::cleanFields($this->all()));
        if (is_string($this->input('item_number'))) {
            $this->merge(['item_number' => trim($this->input('item_number'))]);
        }
    }

    public function rules(): array
    {
        $hasCatalogId = $this->filled('catalog_id');

        return [
            // Target Catalog ID (Optional jika menambah stok eksemplar ke buku yang sudah ada)
            'catalog_id' => ['nullable', 'integer', 'exists:catalogs,id'],

            // Metadata Catalog (Wajib jika catalog_id tidak diisi)
            'title'                       => [$hasCatalogId ? 'nullable' : 'required', 'string', 'min:3', 'regex:/^[^\d]+$/', 'max:255'],
            'material_type'               => ['nullable', 'string', 'max:255'],
            'media_type'                  => ['nullable', 'string', 'max:255'],
            'subtitle'                    => ['nullable', 'string', 'min:3', 'max:255'],
            'statement_of_responsibility' => ['nullable', 'string', 'min:3', 'max:255'],
            'author_main'                 => [$hasCatalogId ? 'nullable' : 'required', 'string', 'min:3', 'regex:/^[^\d]+$/', 'max:255'],
            'author_corporate'            => ['nullable', 'string', 'max:255'],
            'author_additional_person'    => ['nullable', 'string', 'max:255'],
            'author_additional_corporate' => ['nullable', 'string', 'max:255'],
            'edition'                     => ['nullable', 'string', 'max:255'],
            'publish_city'                => ['nullable', 'string', 'regex:/^[^\d]+$/', 'max:255'],
            'publisher'                   => ['nullable', 'string', 'regex:/^[^\d]+$/', 'max:255'],
            'publish_year'                => ['nullable', 'string', 'regex:/^\d+$/', 'max:10'],
            'pages'                       => ['nullable', 'string', 'max:100'],
            'dimension'                   => ['nullable', 'string', 'max:100'],
            'isbn'                        => ['nullable', 'string', 'regex:/^[\d\-\s]+$/', 'max:50'],
            'issn'                        => ['nullable', 'string', 'regex:/^[\d\-\s]+$/', 'max:50'],
            'ismn'                        => ['nullable', 'string', 'max:50'],
            'ddc_number'                  => ['nullable', 'string', 'regex:/^[\d.]+$/', 'max:50'],
            'catalog_call_number'         => ['nullable', 'string', 'max:100'],
            'subject_topic'               => ['nullable', 'string', 'max:255'],
            'language'                    => ['nullable', 'string', 'max:50'],
            'abstract'                    => ['nullable', 'string'],
            'serial_edition'              => ['nullable', 'string', 'max:255'],
            'serial_publish_date'         => ['nullable', 'date'],
            'serial_accompanying_material'=> ['nullable', 'string', 'max:255'],
            'serial_notes'                => ['nullable', 'string'],
            'is_quarantine'               => ['nullable', 'boolean'],

            // Metadata Collection (Physical Exemplar)
            'barcode_no'            => ['nullable', 'string', 'max:100', 'unique:collections,barcode_no'],
            // No. Induk diisi manual oleh petugas dan wajib unik; berbeda dengan ID Buku (barcode_no) yang dibuat sistem
            // Lebih dari satu eksemplar: isi rentang, mis. 41.999-42.000/DAPD/2024 (dipecah & dicek unik di withValidator)
            'item_number'           => ['required', 'string', 'max:100'],
            'copies'                => ['nullable', 'integer', 'min:1', 'max:' . ItemNumberRange::MAX_COPIES],
            'rfid_no'               => ['nullable', 'string', 'max:100'],
            'exemplar_call_number'  => ['nullable', 'string', 'max:100'],
            'procurement_date'      => ['nullable', 'date'],
            'source_type'           => ['nullable', 'string', 'max:100'],
            'source_name'           => ['nullable', 'string', 'max:255'],
            'currency'              => ['nullable', 'string', 'max:10'],
            'price'                 => ['nullable', 'numeric', 'min:0'],
            'library_location_code' => ['nullable', 'string', 'max:100'],
            'room_location_code'    => ['nullable', 'string', 'max:100'],
            // Form hanya mengirim dua pilihan baku; nilai lama hasil impor (mis. "Hanya Baca di Tempat") tetap terbaca
            'access_type'           => ['nullable', 'string', Rule::in(\App\Models\Collection::ACCESS_OPTIONS)],
            'category'              => ['nullable', 'string', 'max:100'],
            // Eksemplar baru belum punya transaksi, jadi tidak boleh langsung berstatus dipinjam atau direservasi
            'availability_status'   => ['nullable', 'string', Rule::in(['AVAILABLE', 'MAINTENANCE', 'LOST', 'QUARANTINED', 'MISSING'])],
            'collection_is_quarantine' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Custom message for validation errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required'       => 'Judul Utama wajib diisi.',
            'access_type.in'       => 'Pilih akses pinjam eksemplar: Dapat Dipinjam atau Tidak Dapat Dipinjam.',
            'item_number.required' => 'No. Induk eksemplar wajib diisi.',
            'copies.integer'       => 'Jumlah eksemplar wajib berupa angka.',
            'copies.min'           => 'Jumlah eksemplar minimal 1.',
            'copies.max'           => 'Jumlah eksemplar maksimal ' . ItemNumberRange::MAX_COPIES . ' per entri.',
            'item_number.max'      => 'No. Induk maksimal 100 karakter.',
            'title.min'            => 'Judul Utama minimal harus terdiri dari 3 huruf.',
            'title.regex'          => 'Judul Utama wajib berupa huruf dan dilarang mengandung angka.',
            'subtitle.min'         => 'Anak Judul minimal harus terdiri dari 3 huruf.',
            'statement_of_responsibility.min' => 'Penanggung Jawab minimal harus terdiri dari 3 huruf.',
            'author_main.required' => 'Nama Pengarang Utama wajib diisi.',
            'author_main.min'      => 'Nama Pengarang Utama minimal harus terdiri dari 3 huruf.',
            'author_main.regex'    => 'Nama Pengarang Utama wajib berupa huruf dan dilarang mengandung angka.',
            'publish_city.regex'   => 'Tempat terbit wajib berupa huruf dan dilarang mengandung angka.',
            'publisher.regex'      => 'Nama Penerbit wajib berupa huruf dan dilarang mengandung angka.',
            'publish_year.regex'   => 'Tahun terbit wajib berupa angka.',
            'ddc_number.regex'     => 'No. Klas DDC wajib berupa angka.',
            'isbn.regex'           => 'ISBN / ISSN wajib berupa angka.',
            'issn.regex'           => 'ISBN / ISSN wajib berupa angka.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['item_number', 'copies'])) {
                return;
            }

            $numbers = $this->itemNumbers();
            if (is_string($numbers)) {
                $validator->errors()->add('item_number', $numbers);

                return;
            }

            $taken = Collection::whereIn('item_number', $numbers)->orderBy('item_number')->pluck('item_number');
            if ($taken->isNotEmpty()) {
                $shown = $taken->take(3)->implode(', ') . ($taken->count() > 3 ? ', …' : '');
                $validator->errors()->add('item_number', "No. Induk {$shown} sudah dipakai eksemplar lain.");
            }
        });
    }

    /**
     * Daftar No. Induk per eksemplar hasil pecahan isian, atau pesan galat.
     *
     * @return array<int, string>|string
     */
    public function itemNumbers(): array|string
    {
        return ItemNumberRange::forCopies((string) $this->input('item_number'), (int) ($this->input('copies') ?: 1));
    }
}
