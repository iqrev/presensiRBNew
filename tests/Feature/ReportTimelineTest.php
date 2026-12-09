<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AttendanceReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'superadmin', 'guard_name' => 'web']);
        Role::create(['name' => 'karyawan', 'guard_name' => 'web']);

        SystemSetting::set('jam_masuk', '08:00');
        SystemSetting::set('toleransi_terlambat_menit', 15);
    }

    public function test_timeline_generates_empty_days_for_selected_period(): void
    {
        $employee = User::factory()->create([
            'name' => 'Budi Santoso',
            'created_at' => Carbon::parse('2026-10-01'),
        ]);
        $employee->assignRole('karyawan');

        $service = app(AttendanceReportService::class);
        $filters = [
            'start' => '2026-10-12', // Senin
            'end' => '2026-10-16',   // Jumat (5 hari kerja)
            'user_id' => (string) $employee->id,
            'department' => 'all',
            'arrival' => 'all',
        ];

        $employees = collect([$employee]);
        $timeline = $service->getDailyTimeline($filters, $employees);

        // Harus menghasilkan 5 hari walaupun tidak ada data presensi sama sekali
        $this->assertCount(5, $timeline);

        // Pastikan semua 5 hari bertatus absent (tidak hadir) karena tidak ada presensi
        foreach ($timeline as $day) {
            $this->assertEquals('absent', $day['status_code']);
            $this->assertEquals('Tidak Hadir', $day['status_label']);
            $this->assertEquals('-', $day['check_in_time']);
            $this->assertEquals('-', $day['check_out_time']);
        }

        $summary = $service->buildSummary($filters, $employees, $timeline);
        $this->assertEquals(0, $summary[0]['total_hadir']);
        $this->assertEquals(5, $summary[0]['tidak_hadir']);
    }

    public function test_admin_can_view_reports_page(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('superadmin');

        $employee = User::factory()->create();
        $employee->assignRole('karyawan');

        $response = $this->actingAs($admin)->get(route('admin.reports.index', [
            'start' => '2026-10-12',
            'end' => '2026-10-14',
            'user_id' => 'all',
        ]));

        $response->assertStatus(200);
        $response->assertSee('Detail Presensi Harian');
        $response->assertSee('Tidak Hadir');
    }
    private function employee(string $name, string $status = 'aktif'): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'status' => $status,
            'created_at' => Carbon::parse('2026-10-01'),
        ]);
        $user->assignRole('karyawan');
        return $user;
    }

    private function checkIn(User $user, string $time): void
    {
        Attendance::create([
            'user_id' => $user->id,
            'type' => 'check_in',
            'attendance_time' => Carbon::parse($time),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'photo_path' => 'private/attendance-photos/x.jpg',
            'status' => 'valid',
        ]);
    }

    public function test_reports_show_only_active_employees_by_default(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('superadmin');
        $this->employee('Andi Aktif');
        $this->employee('Nina Nonaktif', 'nonaktif');

        $url = route('admin.reports.index', ['start' => '2026-10-12', 'end' => '2026-10-12']);

        $this->actingAs($admin)->get($url)
            ->assertOk()
            ->assertViewHas('filters', fn ($f) => $f['employee_status'] === 'aktif')
            ->assertViewHas('summary', fn ($summary) => collect($summary)->pluck('user.name')->all() === ['Andi Aktif']);

        $this->actingAs($admin)->get($url . '&employee_status=all')
            ->assertViewHas('summary', fn ($summary) => count($summary) === 2);
    }

    public function test_selecting_inactive_employee_directly_still_shows_their_data(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('superadmin');
        $nina = $this->employee('Nina Nonaktif', 'nonaktif');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['start' => '2026-10-12', 'end' => '2026-10-12', 'user_id' => $nina->id]))
            ->assertOk()
            ->assertViewHas('summary', fn ($summary) => count($summary) === 1);
    }

    public function test_timeline_sorted_by_newest_check_in_within_each_day(): void
    {
        $andi = $this->employee('Andi');
        $budi = $this->employee('Budi');
        $citra = $this->employee('Citra');

        $this->checkIn($andi, '2026-10-12 07:30:00');
        $this->checkIn($citra, '2026-10-12 08:10:00');
        $this->checkIn($andi, '2026-10-13 07:50:00');
        $this->checkIn($budi, '2026-10-13 07:40:00');

        $timeline = app(AttendanceReportService::class)->getDailyTimeline([
            'start' => '2026-10-12',
            'end' => '2026-10-13',
            'user_id' => 'all',
            'department' => 'all',
            'arrival' => 'all',
            'employee_status' => 'aktif',
        ], User::role('karyawan')->get());

        $this->assertSame(
            ['2026-10-13 Andi', '2026-10-13 Budi', '2026-10-13 Citra', '2026-10-12 Citra', '2026-10-12 Andi', '2026-10-12 Budi'],
            $timeline->map(fn ($row) => $row['date'] . ' ' . $row['user']->name)->all()
        );
    }
}
