<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Catalog;
use App\Models\Collection;
use App\Models\Loan;
use App\Models\Member;
use App\Services\CirculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SiteSettingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createStaff(string $role): Admin
    {
        return Admin::create([
            'name' => ucfirst($role),
            'username' => "{$role}_" . uniqid(),
            'email' => "{$role}_" . uniqid() . '@example.test',
            'password' => Hash::make('Password123!'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_public_site_settings_returns_defaults_without_auth(): void
    {
        $response = $this->getJson('/api/v1/site-settings');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.institution.institution_short_name', 'DAPD Kabupaten Buleleng')
            ->assertJsonPath('data.policy.loan_duration_days', 7)
            ->assertJsonPath('data.policy.max_borrow_qty', 3)
            ->assertJsonPath('data.policy.max_renewals', 1)
            ->assertJsonPath('data.policy.reservation_pickup_days', 3)
            ->assertJsonPath('data.policy.pending_verification_days', 14);
    }

    public function test_operator_cannot_access_or_update_site_settings(): void
    {
        $operator = $this->createStaff('operator');

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/v1/admin/site-settings')
            ->assertStatus(403);

        $this->actingAs($operator, 'sanctum')
            ->putJson('/api/v1/admin/site-settings', [
                'institution' => ['institution_name' => 'Perpustakaan Uji'],
            ])
            ->assertStatus(403);
    }

    public function test_admin_can_update_site_settings_and_public_plus_circulation_reflect_changes(): void
    {
        $admin = $this->createStaff('admin');

        $payload = [
            'institution' => [
                'institution_name' => 'Dinas Perpustakaan Daerah Uji',
                'institution_short_name' => 'DAPD Uji',
                'app_title' => 'Portal Perpustakaan Uji',
                'app_tagline' => 'Portal Informasi & Sirkulasi',
                'hero_subtitle' => 'Deskripsi beranda baru dari pengaturan admin.',
                'footer_description' => 'Deskripsi footer baru.',
                'copyright_text' => '© 2026 Perpustakaan Uji',
            ],
            'contact' => [
                'address' => 'Jl. Merdeka No. 99, Singaraja',
                'address_short' => 'Jl. Merdeka No. 99',
                'phone' => '(0362) 99999',
                'email' => 'kontak@uji.go.id',
                'whatsapp' => '0812-0000-1111',
                'map_query' => 'Perpustakaan Merdeka Singaraja',
                'service_hours' => [
                    ['day' => 'Senin-Jumat', 'hours' => '07.30-16.00 WITA', 'closed' => false],
                    ['day' => 'Sabtu & Minggu', 'hours' => 'Tutup', 'closed' => true],
                ],
            ],
            'announcement' => [
                'enabled' => true,
                'tone' => 'warning',
                'title' => 'Pengumuman Libur',
                'message' => 'Layanan tutup sementara tanggal 15.',
            ],
            'policy' => [
                'loan_duration_days' => 10,
                'max_borrow_qty' => 5,
                'max_renewals' => 2,
                'reservation_pickup_days' => 4,
                'pending_verification_days' => 21,
                'terms_and_conditions' => 'Ketentuan peminjaman terbaru.',
            ],
            'content' => [
                'how_to_borrow' => [
                    ['title' => 'Langkah 1', 'text' => 'Daftar akun'],
                ],
                'faqs' => [
                    ['q' => 'Pertanyaan baru?', 'a' => 'Jawaban baru.'],
                ],
                'guides' => [
                    [
                        'id' => 'panduan-baru',
                        'title' => 'Panduan Baru',
                        'summary' => 'Ringkasan panduan baru',
                        'steps' => ['Langkah A', 'Langkah B'],
                    ],
                ],
            ],
        ];

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/site-settings', $payload)
            ->assertOk()
            ->assertJsonPath('data.institution.institution_name', 'Dinas Perpustakaan Daerah Uji')
            ->assertJsonPath('data.policy.max_borrow_qty', 5)
            ->assertJsonPath('data.announcement.enabled', true);

        $this->getJson('/api/v1/site-settings')
            ->assertOk()
            ->assertJsonPath('data.contact.phone', '(0362) 99999')
            ->assertJsonPath('data.announcement.title', 'Pengumuman Libur')
            ->assertJsonPath('data.policy.loan_duration_days', 10)
            ->assertJsonPath('data.policy.reservation_pickup_days', 4)
            ->assertJsonPath('data.content.faqs.0.q', 'Pertanyaan baru?');

        // Pastikan aturan sirkulasi di backend juga membaca kebijakan terbaru
        $member = Member::create([
            'member_no' => 'MEM-2026-9999',
            'name' => 'Pemustaka Uji',
            'email' => 'pemustaka@example.test',
            'password' => Hash::make('Password123!'),
            'status' => 'ACTIVE',
            'is_active' => true,
        ]);
        $catalog = Catalog::create([
            'title' => 'Buku Uji Kebijakan',
            'author' => 'Penulis Uji',
            'available_copies' => 1,
            'total_copies' => 1,
        ]);
        $collection = Collection::create([
            'catalog_id' => $catalog->id,
            'barcode_no' => 'BC-POLICY-001',
            'call_number' => '001 UJI',
            'availability_status' => 'BORROWED',
        ]);
        Loan::create([
            'loan_number' => 'LON-POLICY-001',
            'member_id' => $member->id,
            'collection_id' => $collection->id,
            'status' => Loan::STATUS_BORROWED,
            'borrow_date' => now()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'extension_count' => 1,
        ]);

        $renewed = app(CirculationService::class)->processRenewal('BC-POLICY-001', 10);
        $this->assertEquals(2, $renewed->extension_count);
    }
}
