<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\FaceReference;
use App\Models\OfficeLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeDeactivationTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        Role::create(['name' => 'karyawan', 'guard_name' => 'web']);

        $this->employee = User::factory()->create(['name' => 'Budi', 'status' => 'aktif']);
        $this->employee->assignRole('karyawan');
        $this->admin = User::factory()->create(['status' => 'aktif']);
        $this->admin->assignRole('admin');
    }

    public function test_admin_can_deactivate_and_reactivate_employee(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.karyawan.status', $this->employee), ['status' => 'nonaktif'])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('nonaktif', $this->employee->fresh()->status);

        $this->actingAs($this->admin)
            ->patch(route('admin.karyawan.status', $this->employee), ['status' => 'aktif'])
            ->assertRedirect();
        $this->assertSame('aktif', $this->employee->fresh()->status);
    }

    public function test_status_endpoint_rejects_invalid_value_and_non_employee(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.karyawan.status', $this->employee), ['status' => 'hapus'])
            ->assertSessionHasErrors('status');

        $this->actingAs($this->admin)
            ->patch(route('admin.karyawan.status', $this->admin), ['status' => 'nonaktif'])
            ->assertNotFound();
        $this->assertSame('aktif', $this->admin->fresh()->status);
    }

    public function test_employee_cannot_change_status(): void
    {
        $this->actingAs($this->employee)
            ->patch(route('admin.karyawan.status', $this->employee), ['status' => 'nonaktif'])
            ->assertForbidden();
    }

    public function test_employee_list_shows_toggle_buttons(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.karyawan.index'))
            ->assertOk()
            ->assertSee('Nonaktifkan');

        $this->employee->update(['status' => 'nonaktif']);

        $this->actingAs($this->admin)
            ->get(route('admin.karyawan.show', $this->employee))
            ->assertOk()
            ->assertSee('Aktifkan')
            ->assertSee('Akun ini nonaktif');
    }

    public function test_deactivated_employee_cannot_check_in_at_kiosk(): void
    {
        FaceReference::create([
            'user_id'    => $this->employee->id,
            'image_path' => 'private/face-references/x.jpg',
            'face_token' => json_encode(array_fill(0, 128, 0.1)),
            'is_active'  => true,
        ]);
        OfficeLocation::create([
            'name'         => 'Kantor',
            'latitude'     => -6.2,
            'longitude'    => 106.8,
            'radius_meter' => 100,
            'is_active'    => true,
        ]);

        $this->employee->update(['status' => 'nonaktif']);

        $this->postJson(route('attendance.checkin'), [
            'photo'      => UploadedFile::fake()->image('face.jpg', 640, 480),
            'descriptor' => json_encode(array_fill(0, 128, 0.1)),
            'latitude'   => -6.2,
            'longitude'  => 106.8,
        ])->assertJson(['success' => false])
          ->assertJsonFragment(['message' => 'Akun Budi sedang nonaktif. Silakan hubungi HR.']);

        $this->assertSame(0, Attendance::count());
    }

    public function test_deactivated_employee_is_hidden_from_kiosk_leave_list(): void
    {
        $this->employee->update(['status' => 'nonaktif']);

        $this->getJson(route('kiosk.leave.employees', ['q' => 'Bud']))
            ->assertOk()
            ->assertDontSee('Budi');
    }
    private function kioskSetup(): void
    {
        FaceReference::create([
            'user_id'    => $this->employee->id,
            'image_path' => 'private/face-references/x.jpg',
            'face_token' => json_encode(array_fill(0, 128, 0.1)),
            'is_active'  => true,
        ]);
        OfficeLocation::create([
            'name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8,
            'radius_meter' => 100, 'is_active' => true,
        ]);
    }

    private function kioskCheckIn()
    {
        return $this->postJson(route('attendance.checkin'), [
            'photo'      => UploadedFile::fake()->image('face.jpg', 640, 480),
            'descriptor' => json_encode(array_fill(0, 128, 0.1)),
            'latitude'   => -6.2,
            'longitude'  => 106.8,
        ]);
    }

    public function test_late_blocked_employee_cannot_check_in_at_kiosk(): void
    {
        $this->kioskSetup();
        $this->employee->update(['late_blocked_at' => now()]);

        $this->kioskCheckIn()
            ->assertJson(['success' => false])
            ->assertJsonFragment(['message' => 'Halo Budi, akses presensi Anda dinonaktifkan karena sudah mencapai batas keterlambatan bulan ini. Silakan hubungi admin.']);

        $this->assertSame(0, Attendance::count());
    }

    public function test_third_late_kiosk_check_in_is_recorded_then_blocks(): void
    {
        \App\Models\SystemSetting::set('jam_masuk', '08:00');
        \App\Models\SystemSetting::set('toleransi_terlambat_menit', 15);
        \App\Models\SystemSetting::set('maks_terlambat_menit', 0);
        \App\Models\SystemSetting::set('maks_terlambat_per_bulan', 3);
        $this->kioskSetup();

        foreach (['2026-11-02', '2026-11-03'] as $date) {
            Attendance::create([
                'user_id' => $this->employee->id, 'type' => 'check_in',
                'attendance_time' => \Carbon\Carbon::parse("{$date} 08:40"),
                'latitude' => -6.2, 'longitude' => 106.8,
                'photo_path' => 'private/x.jpg', 'status' => 'valid',
            ]);
        }

        \Carbon\Carbon::setTestNow('2026-11-04 08:45');
        try {
            $this->kioskCheckIn()->assertJson(['success' => true]);
            $this->assertTrue($this->employee->fresh()->isLateBlocked());

            \Carbon\Carbon::setTestNow('2026-11-05 07:50');
            $this->kioskCheckIn()->assertJson(['success' => false]);
            $this->assertSame(3, Attendance::count());
        } finally {
            \Carbon\Carbon::setTestNow();
            \Illuminate\Support\Facades\File::deleteDirectory(storage_path("app/private/attendance-photos/{$this->employee->id}"));
        }
    }
}
