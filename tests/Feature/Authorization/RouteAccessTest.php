<?php

namespace Tests\Feature\Authorization;

use App\Models\Logbook;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouteAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @dataProvider protectedRoutes
     */
    public function test_guests_are_redirected_to_login(string $method, string $uri): void
    {
        $this->call($method, $uri)->assertRedirect(route('login'));
    }

    public static function protectedRoutes(): array
    {
        return [
            'student attendance page' => ['GET', '/siswa/absen'],
            'student logbook submission' => ['POST', '/siswa/logbook'],
            'supervisor dashboard' => ['GET', '/pegawai/rekap-absensi'],
            'admin dashboard' => ['GET', '/admin/dashboard'],
            'registration portal' => ['GET', '/pendaftaran'],
        ];
    }

    /**
     * @dataProvider crossRoleRoutes
     */
    public function test_users_are_redirected_when_accessing_another_role_area(
        string $role,
        string $method,
        string $uri,
        string $expectedRedirect,
    ): void {
        $user = match ($role) {
            'siswa' => StudentProfile::factory()->active()->create()->user,
            'pegawai' => User::factory()->pegawai()->create(),
            'admin' => User::factory()->admin()->create(),
        };

        $this->actingAs($user)->call($method, $uri)->assertRedirect($expectedRedirect);
    }

    public static function crossRoleRoutes(): array
    {
        return [
            'student on admin dashboard' => ['siswa', 'GET', '/admin/dashboard', '/siswa/absen'],
            'student on supervisor dashboard' => ['siswa', 'GET', '/pegawai/rekap-absensi', '/siswa/absen'],
            'student deleting admin user' => ['siswa', 'DELETE', '/admin/users/1', '/siswa/absen'],
            'supervisor on admin dashboard' => ['pegawai', 'GET', '/admin/dashboard', '/pegawai/rekap-absensi'],
            'supervisor on student attendance' => ['pegawai', 'GET', '/siswa/absen', '/pegawai/rekap-absensi'],
            'admin on student attendance' => ['admin', 'GET', '/siswa/absen', '/admin/dashboard'],
            'admin on supervisor dashboard' => ['admin', 'GET', '/pegawai/rekap-absensi', '/admin/dashboard'],
        ];
    }

    public function test_student_cannot_approve_a_logbook(): void
    {
        $logbook = Logbook::factory()->create();
        $otherStudent = StudentProfile::factory()->active()->create()->user;

        $this->actingAs($otherStudent)
            ->post("/pegawai/logbook/{$logbook->id}/approve")
            ->assertRedirect('/siswa/absen');

        $this->assertSame(Logbook::STATUS_PENDING, $logbook->fresh()->status);
        $this->assertNull($logbook->fresh()->reviewed_by);
    }

    public function test_supervisor_cannot_manage_admin_users(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $target = User::factory()->siswa()->create();

        $this->actingAs($pegawai)
            ->delete("/admin/users/{$target->id}")
            ->assertRedirect('/pegawai/rekap-absensi');

        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_admin_cannot_submit_a_student_logbook(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post('/siswa/logbook', [
                'date' => now()->toDateString(),
                'activities' => [
                    ['activity' => 'Mencoba mengisi'],
                ],
            ])
            ->assertRedirect('/admin/dashboard');

        $this->assertDatabaseCount('logbooks', 0);
    }

    public function test_guest_cannot_access_certificate_download_route(): void
    {
        $this->get('/pendaftaran')->assertRedirect(route('login'));
    }
}
