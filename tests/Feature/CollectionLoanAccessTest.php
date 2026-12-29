<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\Collection;
use App\Models\Loan;
use App\Models\Member;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kolom AKSES eksemplar: "Tidak Dapat Dipinjam" / "Hanya Baca di Tempat" tidak boleh direservasi. */
class CollectionLoanAccessTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function member(): Member
    {
        return Member::create([
            'member_no'           => Member::generateAtlasMemberNo(),
            'name'                => 'Pemustaka Uji Akses',
            'job_category'        => 'UMUM',
            'email'               => 'akses_' . Str::lower(Str::random(8)) . '@example.com',
            'password'            => Hash::make('Singaraja123!'),
            'status'              => 'Aktif Bebas Pustaka',
            'activation_status'   => 'AKTIF',
            'valid_until'         => now()->addYears(3)->format('Y-m-d'),
            'nik'                 => '510801' . random_int(1000000000, 9999999999),
        ]);
    }

    /** @param array<int, string|null> $accessTypes satu eksemplar AVAILABLE per nilai */
    private function catalogWith(array $accessTypes): Catalog
    {
        $catalog = Catalog::create([
            'title'            => 'Kamus Uji ' . Str::random(6),
            'total_copies'     => count($accessTypes),
            'available_copies' => count($accessTypes),
        ]);
        foreach ($accessTypes as $access) {
            Collection::create([
                'catalog_id'          => $catalog->id,
                'barcode_no'          => 'AKS-' . Str::upper(Str::random(8)),
                'access_type'         => $access,
                'availability_status' => 'AVAILABLE',
                'is_quarantine'       => false,
            ]);
        }

        return $catalog;
    }

    public function test_access_values_are_read_by_keyword(): void
    {
        $this->assertTrue(Collection::isBorrowableAccess('Dapat Dipinjam'));
        $this->assertTrue(Collection::isBorrowableAccess('Dapat Dipinjem'));
        $this->assertTrue(Collection::isBorrowableAccess(null));
        $this->assertFalse(Collection::isBorrowableAccess('Tidak Dapat dipinjam'));
        $this->assertFalse(Collection::isBorrowableAccess('Hanya Baca di Tempat'));
    }

    public function test_member_cannot_reserve_reference_only_book(): void
    {
        $member = $this->member();
        $catalog = $this->catalogWith(['Tidak Dapat dipinjam', 'Hanya Baca di Tempat']);

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/v1/member/reservations', ['catalog_id' => $catalog->id])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', "Buku '{$catalog->title}' tidak dapat dipinjam maupun direservasi. Koleksi ini hanya dapat dibaca di tempat, di perpustakaan.");

        $this->assertSame(0, Loan::where('member_id', $member->id)->count());
        $this->assertSame(2, Collection::where('catalog_id', $catalog->id)->where('availability_status', 'AVAILABLE')->count());
    }

    public function test_mixed_catalog_reserves_only_a_borrowable_copy(): void
    {
        $member = $this->member();
        $catalog = $this->catalogWith(['Tidak Dapat dipinjam', 'Dapat Dipinjam']);

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/v1/member/reservations', ['catalog_id' => $catalog->id])
            ->assertCreated();

        $loan = Loan::where('member_id', $member->id)->with('collection')->firstOrFail();
        $this->assertSame('Dapat Dipinjam', $loan->collection->access_type);
    }

    private function admin(): \App\Models\Admin
    {
        return \App\Models\Admin::create([
            'username'  => 'admin_' . Str::random(8),
            'password'  => Hash::make('password123'),
            'name'      => 'Petugas Akses',
            'email'     => 'admin_' . Str::random(8) . '@buleleng.go.id',
            'role'      => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_catalog_entry_saves_chosen_access_for_all_new_copies(): void
    {
        $first = 'AK' . random_int(10000, 99999) . '/DAPD/2026';

        $this->actingAs($this->admin(), 'sanctum')->postJson('/api/v1/admin/books', [
            'title'       => 'Kamus Uji Akses',
            'author_main' => 'Penulis Uji',
            'item_number' => $first,
            'copies'      => 1,
            'access_type' => Collection::ACCESS_NOT_BORROWABLE,
        ])->assertStatus(202);

        $this->assertSame(Collection::ACCESS_NOT_BORROWABLE, Collection::where('item_number', $first)->value('access_type'));
    }

    public function test_copy_edit_accepts_only_the_two_access_options(): void
    {
        $admin = $this->admin();
        $catalog = $this->catalogWith(['Dapat Dipinjem']);
        $copy = $catalog->collections()->first();

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/collections/{$copy->id}", ['access_type' => 'Boleh kadang-kadang'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('access_type');

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/admin/collections/{$copy->id}", ['access_type' => Collection::ACCESS_NOT_BORROWABLE])
            ->assertOk();

        $this->assertSame(Collection::ACCESS_NOT_BORROWABLE, $copy->fresh()->access_type);
        $this->assertFalse($copy->fresh()->isBorrowable());
    }

    public function test_opac_can_filter_borrowable_books(): void
    {
        $tag = 'Saring' . Str::random(8);
        $make = function (array $access) use ($tag) {
            $catalog = $this->catalogWith($access);
            $catalog->update(['title' => $tag . ' ' . $catalog->id]);

            return $catalog;
        };
        $reference = $make(['Tidak Dapat dipinjam', 'Hanya Baca di Tempat']);
        $empty = $make([]);
        $free = $make(['Dapat Dipinjam']);
        $default = $make([null]);
        // Eksemplar yang boleh dipinjam sedang keluar; yang tersisa di rak hanya baca di tempat
        $mixed = $make(['Tidak Dapat dipinjam', 'Dapat Dipinjam']);
        $mixed->collections()->where('access_type', 'Dapat Dipinjam')->update(['availability_status' => 'BORROWED']);
        $quarantined = $make(['Dapat Dipinjam']);
        $quarantined->collections()->update(['is_quarantine' => true]);

        $ids = fn (string $query) => collect($this->getJson("/api/v1/books?search={$tag}{$query}")->assertOk()->json('data.data'))
            ->pluck('id')->sort()->values()->all();

        $this->assertSame([$reference->id, $empty->id, $free->id, $default->id, $mixed->id, $quarantined->id], $ids(''));
        $this->assertSame([$free->id, $default->id, $mixed->id], $ids('&borrowable=1'));
        $this->assertSame([$free->id, $default->id], $ids('&borrowable=1&availability=available'));
    }

    public function test_opac_exposes_loan_access(): void
    {
        $reference = $this->catalogWith(['Tidak Dapat dipinjam']);
        $mixed = $this->catalogWith(['Tidak Dapat dipinjam', 'Dapat Dipinjem']);

        $this->getJson("/api/v1/books/{$reference->id}")
            ->assertOk()
            ->assertJsonPath('data.loan_access', 'not_borrowable')
            ->assertJsonPath('data.borrowable_copies', 0)
            ->assertJsonPath('data.collections.0.is_borrowable', false);

        $this->getJson("/api/v1/books/{$mixed->id}")
            ->assertOk()
            ->assertJsonPath('data.loan_access', 'borrowable')
            ->assertJsonPath('data.borrowable_copies', 1);

        $list = $this->getJson('/api/v1/books?search=' . urlencode($reference->title))->assertOk();
        $this->assertSame('not_borrowable', $list->json('data.data.0.loan_access'));
    }
}
