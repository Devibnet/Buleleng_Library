<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Member;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class TurnstileVerificationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.turnstile.secret' => 'test-turnstile-secret',
            'services.turnstile.hostnames' => ['localhost', '127.0.0.1'],
        ]);
    }

    private function createActiveMember(): Member
    {
        $suffix = Str::random(8);

        return Member::create([
            'member_no' => 'MEM-TEST-' . strtoupper($suffix),
            'nik' => '5108' . str_pad((string) random_int(100000000000, 999999999999), 12, '0', STR_PAD_LEFT),
            'name' => 'Test Member ' . $suffix,
            'email' => "turnstile_{$suffix}@example.com",
            'password' => Hash::make('Secret123!'),
            'status' => 'Aktif Bebas Pustaka',
            'activation_status' => Member::ACTIVATION_STATUS_AKTIF,
            'max_loans' => 3,
        ]);
    }

    public function test_member_login_rejects_missing_turnstile_token(): void
    {
        $member = $this->createActiveMember();

        $response = $this->postJson('/api/auth/member/login', [
            'email' => $member->email,
            'password' => 'Secret123!',
        ]);

        $response->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_member_login_rejects_action_or_hostname_mismatch(): void
    {
        $member = $this->createActiveMember();

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::sequence()
                ->push([
                    'success' => true,
                    'action' => 'register',
                    'hostname' => 'localhost',
                ], 200)
                ->push([
                    'success' => true,
                    'action' => 'login',
                    'hostname' => 'evil.example.com',
                ], 200),
        ]);

        $wrongAction = $this->postJson('/api/auth/member/login', [
            'email' => $member->email,
            'password' => 'Secret123!',
            'cf-turnstile-response' => 'token-wrong-action',
        ]);
        $wrongAction->assertStatus(403);

        $wrongHost = $this->postJson('/api/auth/member/login', [
            'email' => $member->email,
            'password' => 'Secret123!',
            'cf-turnstile-response' => 'token-wrong-host',
        ]);
        $wrongHost->assertStatus(403);
    }

    public function test_member_login_succeeds_once_and_rejects_replayed_token(): void
    {
        $member = $this->createActiveMember();

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::sequence()
                ->push([
                    'success' => true,
                    'action' => 'login',
                    'hostname' => 'localhost',
                ], 200)
                ->push([
                    'success' => false,
                    'error-codes' => ['timeout-or-duplicate'],
                ], 200),
        ]);

        $first = $this->postJson('/api/auth/member/login', [
            'email' => $member->email,
            'password' => 'Secret123!',
            'cf-turnstile-response' => 'single-use-token',
        ]);
        $first->assertStatus(200)->assertJson(['success' => true]);

        $replay = $this->postJson('/api/auth/member/login', [
            'email' => $member->email,
            'password' => 'Secret123!',
            'cf-turnstile-response' => 'single-use-token',
        ]);
        $replay->assertStatus(403)->assertJson(['success' => false]);
    }

    public function test_admin_login_requires_valid_turnstile_for_admin_login_action(): void
    {
        $suffix = Str::random(8);
        $admin = Admin::create([
            'name' => 'Admin Turnstile ' . $suffix,
            'username' => 'admin_ts_' . $suffix,
            'email' => "admin_ts_{$suffix}@example.com",
            'password' => Hash::make('AdminPass123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $missing = $this->postJson('/api/auth/admin/login', [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ]);
        $missing->assertStatus(403);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'admin_login',
                'hostname' => '127.0.0.1',
            ], 200),
        ]);

        $ok = $this->postJson('/api/auth/admin/login', [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
            'cf-turnstile-response' => 'valid-admin-token',
        ]);
        $ok->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_member_register_rejects_missing_turnstile_and_accepts_valid_token(): void
    {
        $missing = $this->postJson('/api/auth/member/register', [
            'name' => 'Calon Anggota',
            'email' => 'new-member-' . Str::random(8) . '@example.com',
        ]);
        $missing->assertStatus(403)->assertJson(['success' => false]);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'action' => 'register',
                'hostname' => 'localhost',
            ], 200),
        ]);

        // Dengan token valid, handler melanjutkan ke validasi form pendaftaran (422 karena field lainnya belum lengkap)
        $validated = $this->postJson('/api/auth/member/register', [
            'name' => 'Calon Anggota',
            'email' => 'new-member-' . Str::random(8) . '@example.com',
            'cf-turnstile-response' => 'valid-register-token',
        ]);
        $validated->assertStatus(422);
    }

    public function test_web_complete_registration_rejects_missing_turnstile_token(): void
    {
        $response = $this->post('/member/register/complete', [
            'name' => 'Calon Anggota Blade',
        ]);

        $response->assertStatus(302)
            ->assertSessionHasErrors('cf-turnstile-response');
    }
}
