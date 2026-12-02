<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Locker;
use App\Models\LockerLoan;
use App\Models\Member;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class LockerDeskWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createStaff(string $role = 'admin'): Admin
    {
        $suffix = Str::random(8);

        return Admin::create([
            'username'  => "locker_admin_{$suffix}",
            'password'  => Hash::make('Secret123!'),
            'name'      => 'Petugas Loker ' . $suffix,
            'email'     => "locker_admin_{$suffix}@buleleng.go.id",
            'role'      => $role,
            'is_active' => true,
        ]);
    }

    private function createMember(): Member
    {
        $suffix = Str::random(8);

        return Member::create([
            'member_no'         => 'MEM-LCK-' . strtoupper($suffix),
            'nik'               => '5108' . str_pad((string) random_int(100000000000, 999999999999), 12, '0', STR_PAD_LEFT),
            'name'              => 'Anggota Loker ' . $suffix,
            'email'             => "member_lck_{$suffix}@example.com",
            'password'          => Hash::make('Secret123!'),
            'status'            => 'Aktif Bebas Pustaka',
            'activation_status' => Member::ACTIVATION_STATUS_AKTIF,
            'max_loans'         => 3,
        ]);
    }

    private function createAvailableLocker(): Locker
    {
        $code = 'LCK-T' . strtoupper(Str::random(4));

        return Locker::create([
            'locker_code' => $code,
            'status'      => 'AVAILABLE',
        ]);
    }

    public function test_admin_can_borrow_lookup_and_return_locker_normally(): void
    {
        $admin = $this->createStaff('admin');
        $member = $this->createMember();
        $locker = $this->createAvailableLocker();

        $borrowRes = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/lockers/desk/borrow', [
            'member_no'   => $member->member_no,
            'locker_code' => $locker->locker_code,
        ]);

        $borrowRes->assertStatus(201)->assertJson([
            'success' => true,
            'data'    => [
                'locker' => ['locker_code' => $locker->locker_code],
                'member' => ['member_no' => $member->member_no],
            ],
        ]);

        $activeRes = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/lockers/desk/active');
        $activeRes->assertStatus(200)->assertJsonFragment([
            'locker_code' => $locker->locker_code,
            'member_no'   => $member->member_no,
        ]);

        $lookupByMember = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/lockers/desk/return-lookup?code=' . urlencode($member->member_no));
        $lookupByMember->assertStatus(200)->assertJson([
            'success' => true,
            'data'    => [
                'loan' => [
                    'locker' => ['locker_code' => $locker->locker_code],
                    'member' => ['member_no' => $member->member_no],
                ],
            ],
        ]);

        $returnRes = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/lockers/desk/return', [
            'locker_code' => $locker->locker_code,
        ]);

        $returnRes->assertStatus(200)->assertJson([
            'success' => true,
            'data'    => [
                'status' => 'RETURNED',
                'locker' => ['locker_code' => $locker->locker_code, 'status' => 'AVAILABLE'],
            ],
        ]);

        $this->assertEquals('AVAILABLE', $locker->fresh()->status);
    }

    public function test_return_with_violation_note_marks_loan_as_violation_and_frees_locker(): void
    {
        $admin = $this->createStaff('super_admin');
        $member = $this->createMember();
        $locker = $this->createAvailableLocker();

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/lockers/desk/borrow', [
            'member_no'   => $member->member_no,
            'locker_code' => $locker->locker_code,
        ])->assertStatus(201);

        $returnRes = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/lockers/desk/return', [
            'locker_code'    => $locker->locker_code,
            'violation_note' => 'Gantungan kunci patah',
        ]);

        $returnRes->assertStatus(200)->assertJson([
            'success' => true,
            'data'    => [
                'status'         => 'VIOLATION',
                'violation_note' => 'Gantungan kunci patah',
            ],
        ]);

        $loan = LockerLoan::where('locker_id', $locker->id)->latest('id')->first();
        $this->assertEquals('VIOLATION', $loan->status);
        $this->assertEquals('Gantungan kunci patah', $loan->violation_note);
        $this->assertEquals('AVAILABLE', $locker->fresh()->status);
    }

    public function test_return_lookup_returns_404_when_no_active_loan_matches(): void
    {
        $admin = $this->createStaff('admin');

        $res = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/lockers/desk/return-lookup?code=LCK-TIDAK-ADA');

        $res->assertStatus(404)->assertJson(['success' => false]);
    }

    public function test_admin_can_view_and_update_dynamic_locker_schedule(): void
    {
        $admin = $this->createStaff('admin');

        $getRes = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/lockers/desk/schedule');
        $getRes->assertStatus(200)->assertJson([
            'success' => true,
            'data'    => [
                'schedule' => [
                    'monday' => ['is_open' => true, 'open_time' => '08:00', 'close_time' => '15:00'],
                    'friday' => ['is_open' => true, 'open_time' => '08:00', 'close_time' => '12:00'],
                ],
            ],
        ]);

        $customSchedule = [
            'monday'    => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '16:00'],
            'tuesday'   => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '16:00'],
            'wednesday' => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '16:00'],
            'thursday'  => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '16:00'],
            'friday'    => ['is_open' => true,  'open_time' => '08:00', 'close_time' => '11:30'],
            'saturday'  => ['is_open' => true,  'open_time' => '09:00', 'close_time' => '13:00'],
            'sunday'    => ['is_open' => false, 'open_time' => '08:00', 'close_time' => '12:00'],
        ];

        $putRes = $this->actingAs($admin, 'sanctum')->putJson('/api/v1/admin/lockers/desk/schedule', [
            'schedule' => $customSchedule,
        ]);

        $putRes->assertStatus(200)->assertJson([
            'success' => true,
            'data'    => [
                'schedule' => $customSchedule,
            ],
        ]);

        // Validasi menolak bila jam tutup lebih awal atau sama dengan jam buka
        $invalidSchedule = $customSchedule;
        $invalidSchedule['friday'] = ['is_open' => true, 'open_time' => '12:00', 'close_time' => '08:00'];

        $invalidRes = $this->actingAs($admin, 'sanctum')->putJson('/api/v1/admin/lockers/desk/schedule', [
            'schedule' => $invalidSchedule,
        ]);
        $invalidRes->assertStatus(422)->assertJson(['success' => false]);
    }
}
