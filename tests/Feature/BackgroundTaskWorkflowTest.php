<?php

namespace Tests\Feature;

use App\Jobs\ApproveMemberVerificationJob;
use App\Jobs\CreateCatalogJob;
use App\Models\Admin;
use App\Models\BackgroundTask;
use App\Models\Catalog;
use App\Models\Collection;
use App\Models\Member;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Simpan katalog dan terima/tolak pendaftar dikerjakan queue worker. phpunit.xml memakai QUEUE_CONNECTION=sync,
 * jadi job langsung jalan di dalam request dan statusnya bisa diperiksa seketika.
 */
class BackgroundTaskWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(string $role = 'admin'): Admin
    {
        return Admin::create([
            'username'  => 'admin_' . Str::random(8),
            'password'  => Hash::make('password123'),
            'name'      => 'Petugas Antrean',
            'email'     => 'admin_' . Str::random(8) . '@buleleng.go.id',
            'role'      => $role,
            'is_active' => true,
        ]);
    }

    private function createPendingMember(string $nik): Member
    {
        return Member::create([
            'member_no'              => Member::generateAtlasMemberNo(),
            'name'                   => 'Pendaftar Antrean',
            'gender'                 => 'L',
            'place_of_birth'         => 'Singaraja',
            'date_of_birth'          => '1999-01-01',
            'job_category'           => 'UMUM',
            'institution_name'       => 'Umum',
            'phone_number'           => '081' . rand(10000000, 99999999),
            'email'                  => 'pendaftar_' . Str::random(8) . '@example.com',
            'password'               => Hash::make('Secret123!'),
            'ktp_address'            => 'Jl. Ngurah Rai No. 1',
            'residential_address'    => 'Jl. Ngurah Rai No. 1',
            'status'                 => Member::STATUS_PENDING,
            'identity_document_type' => 'KTP',
            'nik'                    => $nik,
        ]);
    }

    private function catalogPayload(string $itemNumber, int $copies = 1): array
    {
        return [
            'title'       => 'Buku Uji Antrean',
            'author_main' => 'Penulis Uji',
            'item_number' => $itemNumber,
            'copies'      => $copies,
        ];
    }

    public function test_catalog_store_returns_202_and_worker_saves_catalog(): void
    {
        $admin = $this->createAdmin();
        $itemNumber = 'Q' . rand(10000, 99999) . '/DAPD/2026';

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/books', $this->catalogPayload($itemNumber));

        $response->assertStatus(202)->assertJson(['success' => true, 'queued' => true]);
        $taskId = $response->json('data.id');

        $task = BackgroundTask::find($taskId);
        $this->assertSame(BackgroundTask::STATUS_SUCCEEDED, $task->status);
        $this->assertSame(1, $task->result['copies']);
        $this->assertTrue(Catalog::whereKey($task->result['catalog_id'])->exists());
        $this->assertTrue(Collection::where('item_number', $itemNumber)->exists());

        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/admin/background-tasks/{$taskId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded');
    }

    public function test_invalid_catalog_is_rejected_immediately_without_queueing(): void
    {
        Queue::fake();
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/books', ['title' => 'Tanpa No Induk'])
            ->assertStatus(422);

        Queue::assertNothingPushed();
    }

    public function test_item_number_taken_after_acceptance_marks_task_failed(): void
    {
        $admin = $this->createAdmin();
        $itemNumber = 'R' . rand(10000, 99999) . '/DAPD/2026';

        // Admin lain menyimpan No. Induk yang sama setelah permintaan pertama lolos validasi
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/books', $this->catalogPayload($itemNumber))->assertStatus(202);
        $task = BackgroundTask::create(['admin_id' => $admin->id, 'type' => 'catalog_create', 'label' => 'uji', 'status' => 'queued']);

        (new CreateCatalogJob($task->id, $admin->id, ['ip' => '127.0.0.1'], $this->catalogPayload($itemNumber), [$itemNumber]))->handle();

        $task->refresh();
        $this->assertSame(BackgroundTask::STATUS_FAILED, $task->status);
        $this->assertStringContainsString('baru saja dipakai', $task->message);
        $this->assertSame(1, Collection::where('item_number', $itemNumber)->count());
    }

    public function test_approve_and_reject_run_in_background(): void
    {
        $admin = $this->createAdmin();
        $nik = '5108' . rand(100000000000, 999999999999);
        $approved = $this->createPendingMember($nik);

        $response = $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/members/{$approved->id}/approve-ktp", ['nik' => $nik]);
        $response->assertStatus(202);
        $this->assertSame('succeeded', BackgroundTask::find($response->json('data.id'))->status);
        $this->assertSame('Aktif Bebas Pustaka', $approved->fresh()->status);

        $rejected = $this->createPendingMember('5108' . rand(100000000000, 999999999999));
        $response = $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/members/{$rejected->id}/reject-ktp", ['reason' => 'Kartu tidak sesuai']);
        $response->assertStatus(202);
        $this->assertSame('succeeded', BackgroundTask::find($response->json('data.id'))->status);
        $this->assertNull(Member::find($rejected->id));
    }

    public function test_approve_without_typed_number_fails_immediately(): void
    {
        Queue::fake();
        $admin = $this->createAdmin();
        $member = $this->createPendingMember('5108' . rand(100000000000, 999999999999));

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/members/{$member->id}/approve-ktp", [])
            ->assertStatus(422);

        Queue::assertNotPushed(ApproveMemberVerificationJob::class);
    }

    public function test_member_decided_by_other_admin_before_worker_runs_fails_task(): void
    {
        $admin = $this->createAdmin();
        $nik = '5108' . rand(100000000000, 999999999999);
        $member = $this->createPendingMember($nik);
        $member->update(['status' => 'Aktif Bebas Pustaka']);

        $task = BackgroundTask::create(['admin_id' => $admin->id, 'type' => 'member_approve', 'label' => 'uji', 'status' => 'queued']);
        (new ApproveMemberVerificationJob($task->id, $admin->id, [], $member->id, $nik))->handle();

        $this->assertSame(BackgroundTask::STATUS_FAILED, $task->fresh()->status);
        $this->assertStringContainsString('tidak sedang menunggu verifikasi', $task->fresh()->message);
    }

    public function test_admin_cannot_read_another_admins_task(): void
    {
        $owner = $this->createAdmin();
        $other = $this->createAdmin();
        $task = BackgroundTask::create(['admin_id' => $owner->id, 'type' => 'catalog_create', 'label' => 'uji', 'status' => 'queued']);

        $this->actingAs($other, 'sanctum')->getJson("/api/v1/admin/background-tasks/{$task->id}")->assertNotFound();
    }

    public function test_queued_job_payload_is_encrypted(): void
    {
        Queue::fake();
        $admin = $this->createAdmin();
        $nik = '5108' . rand(100000000000, 999999999999);
        $member = $this->createPendingMember($nik);

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/members/{$member->id}/approve-ktp", ['nik' => $nik])->assertStatus(202);

        Queue::assertPushed(ApproveMemberVerificationJob::class, fn ($job) => $job instanceof \Illuminate\Contracts\Queue\ShouldBeEncrypted);
    }
}
