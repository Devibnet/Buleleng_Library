<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Services\TurnstileVerifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** API pendaftaran tidak boleh menimpa atau memberi token untuk akun milik orang lain. */
class RegisterExistingAccountTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(TurnstileVerifier::class, fn ($mock) => $mock->shouldReceive('verifyRequest')->andReturn(null));
    }

    private function googleMember(): Member
    {
        return Member::create([
            'member_no' => Member::generateMemberNo(),
            'name'      => 'Pemilik Akun',
            'email'     => 'pemilik_' . Str::lower(Str::random(8)) . '@example.com',
            'google_id' => (string) random_int(1000000000, 9999999999),
            'password'  => Hash::make(Str::random(24)),
        ]);
    }

    private function payload(string $email): array
    {
        return [
            'nik'                    => '510801' . random_int(1000000000, 9999999999),
            'name'                   => 'Nama Baru',
            'email'                  => $email,
            'password'               => 'Rahasia123!',
            'job_category'           => 'UMUM',
            'phone_number'           => '081234567890',
            'data_consent'           => '1',
            'verification_mode'      => 'online',
            'identity_document_type' => 'ktp',
            'identity_ocr_status'    => 'matched',
        ];
    }

    private function assertRejected(Member $victim, array $headers = [], ?string $email = null): void
    {
        $before = $victim->fresh()->getAttributes();

        $this->postJson('/api/v1/auth/member/register', $this->payload($email ?? $victim->email), $headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors('email')
            ->assertJsonMissingPath('token');

        $this->assertSame($before, $victim->fresh()->getAttributes());
        $this->assertSame(0, $victim->tokens()->count());
    }

    public function test_stranger_cannot_take_over_account_by_email(): void
    {
        $victim = $this->googleMember();

        $this->assertRejected($victim);
        $this->assertRejected($victim, [], strtoupper($victim->email));
    }

    public function test_another_member_cannot_take_over_account(): void
    {
        $token = $this->googleMember()->createToken('uji')->plainTextToken;

        $this->assertRejected($this->googleMember(), ['Authorization' => "Bearer {$token}"]);
    }

    public function test_owner_can_complete_own_data(): void
    {
        $owner = $this->googleMember();
        $token = $owner->createToken('uji')->plainTextToken;

        $this->postJson('/api/v1/auth/member/register', $this->payload($owner->email), ['Authorization' => "Bearer {$token}"])
            ->assertSuccessful()
            ->assertJsonPath('success', true);

        $this->assertTrue($owner->fresh()->hasCompletedRegistration());
        $this->assertSame('Nama Baru', $owner->fresh()->name);
        $this->assertSame('Aktif Bebas Pustaka', $owner->fresh()->status);
        $this->assertSame(Member::VERIFIED_ONLINE, $owner->fresh()->identity_verified_via);
    }

    private function submitAs(Member $owner, array $overrides)
    {
        $token = $owner->createToken('uji')->plainTextToken;

        return $this->postJson('/api/v1/auth/member/register', array_merge($this->payload($owner->email), $overrides), ['Authorization' => "Bearer {$token}"]);
    }

    public function test_google_account_choosing_counter_waits_for_staff(): void
    {
        $owner = $this->googleMember();

        $this->submitAs($owner, ['verification_mode' => 'counter', 'counter_agreement' => '1', 'identity_ocr_status' => 'unchecked'])
            ->assertSuccessful()
            ->assertJsonPath('data.member.status', Member::STATUS_PENDING);

        $owner->refresh();
        $this->assertSame(Member::STATUS_PENDING, $owner->status);
        $this->assertNotNull($owner->verification_expires_at);
        $this->assertNotNull($owner->circulationBlockReason());
    }

    public function test_google_account_cannot_skip_verification(): void
    {
        $owner = $this->googleMember();

        $this->submitAs($owner, ['verification_mode' => null])->assertStatus(422)->assertJsonValidationErrors('verification_mode');
        $this->submitAs($owner, ['identity_ocr_status' => 'unchecked'])->assertStatus(422)->assertJsonValidationErrors('verification_mode');
        $this->assertFalse($owner->fresh()->hasCompletedRegistration());
    }

    public function test_active_member_updating_data_is_not_verified_again(): void
    {
        $owner = $this->googleMember();
        $owner->update(['nik' => '510801' . random_int(1000000000, 9999999999)]);

        $this->submitAs($owner, ['verification_mode' => null])->assertSuccessful();
        $this->assertSame('Aktif Bebas Pustaka', $owner->fresh()->status);
    }
}
