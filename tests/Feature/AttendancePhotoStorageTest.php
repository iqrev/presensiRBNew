<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\FaceReference;
use App\Models\OfficeLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AttendancePhotoStorageTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'karyawan', 'guard_name' => 'web']);

        $this->employee = User::factory()->create();
        $this->employee->assignRole('karyawan');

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
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path("app/private/attendance-photos/{$this->employee->id}"));
        parent::tearDown();
    }

    public function test_check_in_moves_photo_to_user_folder_and_serves_it(): void
    {
        $this->postJson(route('attendance.checkin'), [
            'photo'      => UploadedFile::fake()->image('face.jpg', 640, 480),
            'descriptor' => json_encode(array_fill(0, 128, 0.1)),
            'latitude'   => -6.2,
            'longitude'  => 106.8,
        ])->assertOk()->assertJson(['success' => true]);

        $attendance = Attendance::firstOrFail();

        $this->assertStringStartsWith(
            "private/attendance-photos/{$this->employee->id}/",
            $attendance->photo_path
        );
        $this->assertFileExists(storage_path("app/{$attendance->photo_path}"));
        $this->assertFileDoesNotExist(
            storage_path('app/private/attendance-photos/temp/' . basename($attendance->photo_path))
        );

        $this->actingAs($this->employee)->get($attendance->photo_url)->assertOk();
    }
}
