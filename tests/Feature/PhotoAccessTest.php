<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PhotoAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;
    private User $otherEmployee;
    private User $admin;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        Role::create(['name' => 'karyawan', 'guard_name' => 'web']);

        $this->employee = User::factory()->create();
        $this->employee->assignRole('karyawan');
        $this->otherEmployee = User::factory()->create();
        $this->otherEmployee->assignRole('karyawan');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->dir = storage_path("app/private/attendance-photos/{$this->employee->id}");
        File::ensureDirectoryExists($this->dir);
        File::put("{$this->dir}/photo-test.jpg", 'fake-image');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function url(string $path): string
    {
        return route('photos.show', ['path' => base64_encode($path)]);
    }

    public function test_owner_can_view_own_photo(): void
    {
        $this->actingAs($this->employee)
            ->get($this->url("private/attendance-photos/{$this->employee->id}/photo-test.jpg"))
            ->assertOk();
    }

    public function test_other_employee_is_forbidden(): void
    {
        $this->actingAs($this->otherEmployee)
            ->get($this->url("private/attendance-photos/{$this->employee->id}/photo-test.jpg"))
            ->assertForbidden();
    }

    public function test_admin_can_view_any_photo(): void
    {
        $this->actingAs($this->admin)
            ->get($this->url("private/attendance-photos/{$this->employee->id}/photo-test.jpg"))
            ->assertOk();
    }

    public function test_path_traversal_is_blocked_for_employee(): void
    {
        $id = $this->employee->id;

        $this->actingAs($this->employee)
            ->get($this->url("private/attendance-photos/{$id}/../../../../composer.json"))
            ->assertNotFound();
    }

    public function test_path_traversal_is_blocked_for_admin(): void
    {
        $this->actingAs($this->admin)
            ->get($this->url('private/../../composer.json'))
            ->assertNotFound();
    }
}
