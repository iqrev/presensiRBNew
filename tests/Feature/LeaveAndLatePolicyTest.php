<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\LatePolicyService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeaveAndLatePolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        Role::create(['name' => 'karyawan', 'guard_name' => 'web']);

        // SystemSetting punya cache statis antar-tes, jadi set semua kunci yang dipakai.
        SystemSetting::set('jam_masuk', '08:00');
        SystemSetting::set('jam_pulang', '17:00');
        SystemSetting::set('toleransi_terlambat_menit', 15);
        SystemSetting::set('maks_terlambat_menit', 60);
        SystemSetting::set('maks_terlambat_per_bulan', 3);

        $this->employee = User::factory()->create(['name' => 'Budi', 'nik' => 'K001', 'status' => 'aktif']);
        $this->employee->assignRole('karyawan');
        $this->admin = User::factory()->create(['status' => 'aktif']);
        $this->admin->assignRole('admin');
    }

    protected function tearDown(): void
    {
        if (isset($this->employee)) {
            File::deleteDirectory(storage_path("app/private/leave-attachments/{$this->employee->id}"));
        }
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Formulir izin di kiosk ─────────────────────────────

    public function test_kiosk_leave_form_is_public(): void
    {
        $this->get(route('kiosk.leave.create'))
            ->assertOk()
            ->assertSee('Izin Tidak Masuk')
            ->assertSee('Izin Sakit');
    }

    public function test_kiosk_employee_search_returns_matching_active_employees_only(): void
    {
        $other = User::factory()->create(['name' => 'Budiman Sakti', 'jabatan' => 'Staf', 'status' => 'aktif']);
        $other->assignRole('karyawan');
        $inactive = User::factory()->create(['name' => 'Budi Nonaktif', 'status' => 'nonaktif']);
        $inactive->assignRole('karyawan');

        $this->getJson(route('kiosk.leave.employees', ['q' => 'b']))->assertOk()->assertExactJson([]);

        $res = $this->getJson(route('kiosk.leave.employees', ['q' => 'bud']))->assertOk();
        $this->assertEqualsCanonicalizing(['Budi', 'Budiman Sakti'], array_column($res->json(), 'name'));
        $this->assertSame(['id', 'name', 'jabatan'], array_keys($res->json()[0])); // tanpa NIK/email

        // Admin tidak ikut muncul.
        $this->getJson(route('kiosk.leave.employees', ['q' => $this->admin->name]))->assertExactJson([]);
    }

    public function test_kiosk_izin_tidak_masuk_creates_pending_request(): void
    {
        $this->post(route('kiosk.leave.store'), [
            'user_id'    => $this->employee->id,
            'type'       => 'izin',
            'start_date' => today()->addDay()->toDateString(),
            'end_date'   => today()->addDays(2)->toDateString(),
            'reason'     => 'Acara keluarga',
        ])->assertRedirect(route('kiosk.leave.create'))->assertSessionHasNoErrors();

        $leave = LeaveRequest::sole();
        $this->assertSame($this->employee->id, $leave->user_id);
        $this->assertSame('izin', $leave->type);
        $this->assertSame('pending', $leave->status);
        $this->assertSame(2, $leave->duration_days);
    }

    public function test_kiosk_rejects_unknown_or_inactive_employee(): void
    {
        $this->post(route('kiosk.leave.store'), [
            'user_id' => 999999, 'type' => 'izin', 'reason' => 'x',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(),
        ])->assertSessionHasErrors('user_id');

        $this->employee->update(['status' => 'nonaktif']);
        $this->post(route('kiosk.leave.store'), [
            'user_id' => $this->employee->id, 'type' => 'izin', 'reason' => 'x',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(),
        ])->assertSessionHasErrors('user_id');

        $this->assertSame(0, LeaveRequest::count());
    }

    public function test_kiosk_sakit_requires_attachment_and_stores_it_privately(): void
    {
        $payload = [
            'user_id' => $this->employee->id, 'type' => 'sakit',
            'start_date' => today()->subDay()->toDateString(), 'end_date' => today()->toDateString(),
        ];

        $this->post(route('kiosk.leave.store'), $payload)->assertSessionHasErrors('attachment');

        $this->post(route('kiosk.leave.store'), $payload + [
            'attachment' => UploadedFile::fake()->create('surat-dokter.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $leave = LeaveRequest::sole();
        $this->assertSame('sakit', $leave->type);
        $this->assertStringStartsWith("private/leave-attachments/{$this->employee->id}/", $leave->attachment_path);
        $this->assertFileExists(storage_path("app/{$leave->attachment_path}"));

        // Admin bisa membuka lampiran lewat route foto privat.
        $this->actingAs($this->admin)
            ->get(route('photos.show', base64_encode($leave->attachment_path)))
            ->assertOk();
    }

    public function test_kiosk_rejects_overlapping_and_too_old_requests(): void
    {
        LeaveRequest::create([
            'user_id' => $this->employee->id, 'type' => 'izin', 'reason' => 'x', 'status' => 'pending',
            'start_date' => today()->toDateString(), 'end_date' => today()->addDays(2)->toDateString(),
        ]);

        $this->post(route('kiosk.leave.store'), [
            'user_id' => $this->employee->id, 'type' => 'izin', 'reason' => 'lagi',
            'start_date' => today()->addDay()->toDateString(), 'end_date' => today()->addDays(4)->toDateString(),
        ])->assertSessionHasErrors('start_date');

        $this->post(route('kiosk.leave.store'), [
            'user_id' => $this->employee->id, 'type' => 'izin', 'reason' => 'lama',
            'start_date' => today()->subDays(30)->toDateString(), 'end_date' => today()->subDays(29)->toDateString(),
        ])->assertSessionHasErrors('start_date');

        $this->assertSame(1, LeaveRequest::count());
    }

    // ── Input izin oleh admin ──────────────────────────────

    public function test_admin_can_input_leave_which_is_approved_immediately(): void
    {
        $this->actingAs($this->admin)->get(route('admin.leave.create'))->assertOk()->assertSee('Budi');

        $this->actingAs($this->admin)->post(route('admin.leave.store'), [
            'user_id'    => $this->employee->id,
            'type'       => 'sakit',
            'start_date' => today()->toDateString(),
            'end_date'   => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $leave = LeaveRequest::sole();
        $this->assertSame('approved', $leave->status);
        $this->assertSame($this->admin->id, $leave->approved_by);
        $this->assertNotNull($leave->approved_at);
    }

    public function test_employee_cannot_use_admin_leave_input(): void
    {
        $this->actingAs($this->employee)
            ->post(route('admin.leave.store'), ['user_id' => $this->employee->id])
            ->assertForbidden();
    }

    // ── Batas maksimal terlambat ───────────────────────────

    private function checkIn(string $datetime): Attendance
    {
        return Attendance::create([
            'user_id' => $this->employee->id, 'type' => 'check_in',
            'attendance_time' => Carbon::parse($datetime),
            'latitude' => 0, 'longitude' => 0, 'distance_meter' => 0,
            'is_within_radius' => true, 'is_face_verified' => true,
            'photo_path' => 'private/x.jpg', 'status' => 'valid',
        ])->load('user');
    }

    public function test_minutes_late_and_minute_limit(): void
    {
        $policy = app(LatePolicyService::class);

        $this->assertSame(0, $policy->minutesLate(Carbon::parse('2026-11-02 08:10')));   // dalam toleransi
        $this->assertSame(20, $policy->minutesLate(Carbon::parse('2026-11-02 08:20')));
        $this->assertFalse($policy->exceedsMinuteLimit(Carbon::parse('2026-11-02 09:00')));
        $this->assertTrue($policy->exceedsMinuteLimit(Carbon::parse('2026-11-02 09:01')));

        $warnings = $policy->warningsFor($this->checkIn('2026-11-02 09:30'));
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('90 menit', $warnings[0]);
    }

    public function test_monthly_limit_warns_before_and_blocks_at_the_limit(): void
    {
        $policy = app(LatePolicyService::class);

        $this->checkIn('2026-11-03 08:05'); // tidak terlambat
        $this->checkIn('2026-10-30 08:30'); // bulan lain
        $first = $this->checkIn('2026-11-02 08:30');
        $this->assertSame([], $policy->warningsFor($first));
        $this->assertFalse($policy->blockIfLimitReached($first));

        $second = $this->checkIn('2026-11-04 08:30');
        $this->assertStringContainsString('sekali lagi', $policy->warningsFor($second)[0]);
        $this->assertFalse($policy->blockIfLimitReached($second));
        $this->assertFalse($this->employee->fresh()->isLateBlocked());

        $third = $this->checkIn('2026-11-05 08:30');
        $warning = $policy->warningsFor($third)[0];
        $this->assertStringContainsString('ke-3', $warning);
        $this->assertStringContainsString('hubungi admin', $warning);
        $this->assertTrue($policy->blockIfLimitReached($third));
        $this->assertTrue($this->employee->fresh()->isLateBlocked());

        $list = $policy->employeesOverMonthlyLimit(Carbon::parse('2026-11-15'));
        $this->assertCount(1, $list);
        $this->assertSame(3, $list[0]['count']);
    }

    public function test_on_time_check_in_never_blocks(): void
    {
        $policy = app(LatePolicyService::class);
        foreach (['02', '03', '04'] as $day) {
            $this->checkIn("2026-11-{$day} 08:30");
        }
        $this->employee->update(['late_blocked_at' => null]);

        $this->assertFalse($policy->blockIfLimitReached($this->checkIn('2026-11-05 08:05')));
        $this->assertFalse($this->employee->fresh()->isLateBlocked());
    }

    public function test_admin_can_unblock_late_blocked_employee(): void
    {
        $this->employee->update(['late_blocked_at' => now()]);

        $this->actingAs($this->admin)->get(route('admin.karyawan.show', $this->employee))
            ->assertOk()
            ->assertSee('Buka Blokir Presensi');

        $this->actingAs($this->admin)
            ->patch(route('admin.karyawan.unblock', $this->employee))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($this->employee->fresh()->isLateBlocked());
    }

    public function test_blocked_employees_listed_with_unblock_buttons(): void
    {
        $other = User::factory()->create(['name' => 'Sari', 'status' => 'aktif']);
        $other->assignRole('karyawan');
        $this->employee->update(['late_blocked_at' => now()]);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Presensi Diblokir')
            ->assertSee(route('admin.karyawan.unblock', $this->employee));

        $this->actingAs($this->admin)->get(route('admin.karyawan.index', ['status' => 'diblokir']))
            ->assertOk()
            ->assertSee('Budi')
            ->assertDontSee('Sari')
            ->assertSee(route('admin.karyawan.unblock', $this->employee));
    }

    public function test_zero_disables_limits(): void
    {
        SystemSetting::set('maks_terlambat_menit', 0);
        SystemSetting::set('maks_terlambat_per_bulan', 0);
        $policy = app(LatePolicyService::class);

        foreach (range(2, 6) as $day) {
            $last = $this->checkIn("2026-11-0{$day} 11:00");
        }

        $this->assertSame([], $policy->warningsFor($last));
        $this->assertFalse($policy->blockIfLimitReached($last));
        $this->assertTrue($policy->employeesOverMonthlyLimit(Carbon::parse('2026-11-15'))->isEmpty());
    }

    public function test_dashboard_lists_employees_over_monthly_limit(): void
    {
        Carbon::setTestNow('2026-11-20 10:00');
        foreach (range(2, 5) as $day) {
            $this->checkIn("2026-11-0{$day} 08:45");
        }

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Mencapai Batas Terlambat')
            ->assertSee('4x terlambat');
    }

    public function test_settings_save_late_limits(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'jam_masuk' => '08:00', 'jam_pulang' => '17:00', 'toleransi_terlambat_menit' => 10,
            'maks_terlambat_menit' => 45, 'maks_terlambat_per_bulan' => 5, 'nama_kantor' => 'Kantor',
        ])->assertSessionHasNoErrors();

        $this->assertSame('45', (string) SystemSetting::find('maks_terlambat_menit')->value);
        $this->assertSame('5', (string) SystemSetting::find('maks_terlambat_per_bulan')->value);
    }
}
