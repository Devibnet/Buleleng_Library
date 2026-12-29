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
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Layanan Mandiri tertutup sampai pendaftar Google mengisi Form Data Diri. */
class MemberDataRequiredTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Sama dengan akun yang dibuat GoogleAuthController: tanpa status, jadi memakai bawaan "Aktif". */
    private function googleMember(array $attributes = []): Member
    {
        return Member::create(array_merge([
            'member_no' => Member::generateMemberNo(),
            'name'      => 'Pendaftar Google',
            'email'     => 'google_' . Str::lower(Str::random(8)) . '@example.com',
            'google_id' => (string) random_int(1000000000, 9999999999),
            'password'  => Hash::make(Str::random(24)),
        ], $attributes))->fresh();
    }

    private function catalog(): Catalog
    {
        $catalog = Catalog::create(['title' => 'Buku Uji ' . Str::random(6), 'total_copies' => 1, 'available_copies' => 1]);
        Collection::create([
            'catalog_id'          => $catalog->id,
            'barcode_no'          => 'DTA-' . Str::upper(Str::random(8)),
            'availability_status' => 'AVAILABLE',
            'is_quarantine'       => false,
        ]);

        return $catalog;
    }

    public function test_all_self_services_are_rejected_before_data_is_filled(): void
    {
        $member = $this->googleMember();
        $catalog = $this->catalog();
        Sanctum::actingAs($member);

        foreach ([
            ['GET', '/api/v1/member/reservations'],
            ['POST', '/api/v1/member/reservations', ['catalog_id' => $catalog->id]],
            ['POST', '/api/v1/member/reservations/1/cancel'],
            ['GET', '/api/v1/member/loans'],
            ['POST', '/api/v1/member/loans/1/renewal-request', ['days' => 1]],
            ['GET', '/api/v1/member/favorites'],
            ['POST', "/api/v1/member/favorites/{$catalog->id}/toggle"],
            ['GET', '/api/books?favorites=1'],
        ] as $call) {
            $this->json($call[0], $call[1], $call[2] ?? [])
                ->assertStatus(403)
                ->assertJsonPath('code', 'REGISTRATION_INCOMPLETE');
        }

        $this->assertSame(0, Loan::where('member_id', $member->id)->count());
        $this->assertSame(0, $member->favoriteCatalogs()->count());
    }

    public function test_session_reservation_route_is_rejected_too(): void
    {
        $this->actingAs($this->googleMember(), 'member')
            ->postJson("/api/books/{$this->catalog()->id}/reserve")
            ->assertStatus(403)
            ->assertJsonPath('code', 'REGISTRATION_INCOMPLETE');
    }

    public function test_editing_the_profile_does_not_unlock_services(): void
    {
        $member = $this->googleMember();
        Sanctum::actingAs($member);

        $this->putJson('/api/v1/profile', [
            'name'         => $member->name,
            'email'        => $member->email,
            'phone_number' => '081234567890',
            'ktp_address'  => 'Jl. Veteran No. 1',
            'job_category' => 'UMUM',
        ])->assertOk()->assertJsonPath('data.has_completed_data', false);

        $this->getJson('/api/v1/member/favorites')->assertStatus(403);
    }

    public function test_services_open_after_data_is_filled(): void
    {
        $member = $this->googleMember(['nik' => '510801' . random_int(1000000000, 9999999999)]);
        $catalog = $this->catalog();
        Sanctum::actingAs($member);

        $this->getJson('/api/v1/profile')->assertJsonPath('data.has_completed_data', true);
        $this->getJson('/api/v1/member/loans')->assertOk();
        $this->postJson("/api/v1/member/favorites/{$catalog->id}/toggle")->assertOk();
        $this->postJson('/api/v1/member/reservations', ['catalog_id' => $catalog->id])->assertCreated();
    }

    public function test_non_google_members_without_identity_number_keep_access(): void
    {
        Sanctum::actingAs($this->googleMember(['google_id' => null]));

        $this->getJson('/api/v1/member/loans')->assertOk();
    }
}
