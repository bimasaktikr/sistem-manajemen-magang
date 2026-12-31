<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Building;
use App\Models\Division;
use App\Models\InternshipApplication;
use App\Models\LeaveType;
use App\Models\Setting;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_student_account_with_a_profile(): void
    {
        $admin = User::factory()->admin()->create();
        $building = Building::factory()->create();

        $this->actingAs($admin)
            ->postJson('/admin/users/store', [
                'username' => 'siswa_baru',
                'password' => 'rahasia123',
                'role' => 'siswa',
                'nama_lengkap' => 'Budi Santoso',
                'asal_pkl' => 'SMK Negeri 1 Malang',
                'jurusan' => 'Rekayasa Perangkat Lunak',
                'gedung_id' => $building->id,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $user = User::where('username', 'siswa_baru')->firstOrFail();
        $this->assertSame('siswa', $user->role);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $user->id,
            'full_name' => 'Budi Santoso',
            'institution' => 'SMK Negeri 1 Malang',
            'major' => 'Rekayasa Perangkat Lunak',
            'building_id' => $building->id,
        ]);
    }

    public function test_admin_can_create_a_staff_account_with_a_division(): void
    {
        $admin = User::factory()->admin()->create();
        $building = Building::factory()->create();
        $division = Division::factory()->create();

        $this->actingAs($admin)
            ->postJson('/admin/users/store', [
                'username' => 'pegawai_baru',
                'password' => 'rahasia123',
                'role' => 'pegawai',
                'nama_lengkap' => 'Siti Aminah',
                'gedung_id' => $building->id,
                'divisi_id' => $division->id,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $user = User::where('username', 'pegawai_baru')->firstOrFail();
        $this->assertSame('pegawai', $user->role);
        $this->assertDatabaseHas('employee_profiles', [
            'user_id' => $user->id,
            'full_name' => 'Siti Aminah',
            'building_id' => $building->id,
            'division_id' => $division->id,
        ]);
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_admin_can_create_an_admin_account_without_a_profile(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson('/admin/users/store', [
                'username' => 'admin_kedua',
                'password' => 'rahasia123',
                'role' => 'admin',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('users', ['username' => 'admin_kedua', 'role' => 'admin']);
        $this->assertDatabaseCount('student_profiles', 0);
        $this->assertDatabaseCount('employee_profiles', 0);
    }

    public function test_creating_a_user_with_invalid_input_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $building = Building::factory()->create();
        User::factory()->create(['username' => 'username_terpakai']);

        $this->actingAs($admin)
            ->postJson('/admin/users/store', [
                'username' => 'username_terpakai',
                'password' => '123',
                'role' => 'superuser',
                'gedung_id' => 999999,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors([
                'username',
                'password',
                'role',
                'gedung_id',
            ]);

        $this->assertDatabaseMissing('users', ['role' => 'superuser']);
        $this->assertDatabaseCount('student_profiles', 0);

        $this->actingAs($admin)
            ->postJson('/admin/users/store', [
                'username' => 'siswa_kurang_data',
                'password' => 'rahasia123',
                'role' => 'siswa',
                'gedung_id' => $building->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama_lengkap', 'asal_pkl']);

        $this->actingAs($admin)
            ->postJson('/admin/users/store', [
                'username' => 'pegawai_tanpa_divisi',
                'password' => 'rahasia123',
                'role' => 'pegawai',
                'nama_lengkap' => 'Tanpa Divisi',
                'gedung_id' => $building->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('divisi_id');
    }

    public function test_validation_failure_for_a_form_request_redirects_back_with_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from('/admin/dashboard')
            ->post('/admin/users/store', [
                'username' => 'ab',
                'password' => '123',
                'role' => 'siswa',
            ])
            ->assertRedirect('/admin/dashboard')
            ->assertSessionHasErrors(['password', 'nama_lengkap', 'asal_pkl', 'gedung_id']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_creating_a_student_logs_invalid_input(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson('/admin/users/store', [
                'username' => 'x',
                'password' => '123',
                'role' => 'siswa',
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('log_activities', [
            'action' => 'Tambah User (Salah Isi)',
            'status' => 'salah_isi',
        ]);
    }

    public function test_admin_can_update_a_students_credentials_and_profile(): void
    {
        $admin = User::factory()->admin()->create();
        $student = StudentProfile::factory()->active()->create([
            'full_name' => 'Nama Lama',
            'institution' => 'Kampus Lama',
            'major' => 'Lama',
        ]);
        $newBuilding = Building::factory()->create();

        $this->actingAs($admin)
            ->putJson("/admin/admin/users/{$student->user_id}/update", [
                'username' => 'username_baru',
                'password' => 'passwordbaru',
                'role' => 'siswa',
                'nama_lengkap' => 'Nama Baru',
                'asal_pkl' => 'Kampus Baru',
                'jurusan' => 'Statistika',
                'gedung_id' => $newBuilding->id,
                'tanggal_mulai' => '2026-06-01',
                'tanggal_selesai' => '2026-08-31',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $student->user->refresh();
        $this->assertSame('username_baru', $student->user->username);
        $this->assertTrue(Hash::check('passwordbaru', $student->user->password));

        $student->refresh();
        $this->assertSame('Nama Baru', $student->full_name);
        $this->assertSame('Kampus Baru', $student->institution);
        $this->assertSame('Statistika', $student->major);
        $this->assertSame($newBuilding->id, $student->building_id);
        $this->assertSame('2026-06-01', $student->start_date->toDateString());
        $this->assertSame('2026-08-31', $student->end_date->toDateString());
    }

    public function test_updating_a_user_rejects_a_username_taken_by_someone_else(): void
    {
        $admin = User::factory()->admin()->create();
        $student = StudentProfile::factory()->active()->create();
        User::factory()->create(['username' => 'sudah_dipakai']);

        $this->actingAs($admin)
            ->putJson("/admin/admin/users/{$student->user_id}/update", [
                'username' => 'sudah_dipakai',
                'role' => 'siswa',
                'nama_lengkap' => 'Nama',
                'asal_pkl' => 'Asal',
                'gedung_id' => $student->building_id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('username');

        $this->assertNotSame('sudah_dipakai', $student->user->fresh()->username);
    }

    public function test_updating_a_student_keeps_the_existing_password_when_blank(): void
    {
        $admin = User::factory()->admin()->create();
        $student = StudentProfile::factory()->active()->create();
        $oldHash = $student->user->password;

        $this->actingAs($admin)
            ->putJson("/admin/admin/users/{$student->user_id}/update", [
                'username' => $student->user->username,
                'password' => '',
                'role' => 'siswa',
                'nama_lengkap' => 'Nama Tetap',
                'asal_pkl' => 'Asal Tetap',
                'gedung_id' => $student->building_id,
            ])
            ->assertOk();

        $this->assertSame($oldHash, $student->user->fresh()->password);
    }

    public function test_admin_can_update_a_staff_member_division(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = \App\Models\EmployeeProfile::factory()->create();
        $division = Division::factory()->create();

        $this->actingAs($admin)
            ->putJson("/admin/admin/users/{$employee->user_id}/update", [
                'username' => $employee->user->username,
                'role' => 'pegawai',
                'nama_lengkap' => 'Pegawai Pindah',
                'gedung_id' => $employee->building_id,
                'divisi_id' => $division->id,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $employee->refresh();
        $this->assertSame('Pegawai Pindah', $employee->full_name);
        $this->assertSame($division->id, $employee->division_id);
    }

    public function test_updating_an_unknown_user_returns_not_found(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->putJson('/admin/admin/users/999999/update', [
                'username' => 'tidak_ada',
            ])
            ->assertNotFound();
    }

    public function test_admin_can_delete_a_user(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->siswa()->create();

        $this->actingAs($admin)
            ->deleteJson("/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseHas('log_activities', [
            'action' => 'Hapus User Berhasil',
            'status' => 'berhasil',
        ]);
    }

    public function test_admin_can_manage_buildings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson('/admin/admin/gedungs', [
                'nama' => 'Gedung Baru',
                'latitude' => -7.98,
                'longitude' => 112.62,
                'radius_meter' => 150,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $building = Building::where('name', 'Gedung Baru')->firstOrFail();
        $this->assertSame(150, $building->radius_meter);

        $this->actingAs($admin)
            ->putJson("/admin/admin/gedungs/{$building->id}", [
                'nama' => 'Gedung Diperbarui',
                'latitude' => -7.99,
                'longitude' => 112.63,
                'radius_meter' => 200,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $building->refresh();
        $this->assertSame('Gedung Diperbarui', $building->name);
        $this->assertSame(200, $building->radius_meter);

        $this->actingAs($admin)
            ->delete("/admin/admin/gedungs/{$building->id}")
            ->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseMissing('buildings', ['id' => $building->id]);
    }

    public function test_building_management_validates_input(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson('/admin/admin/gedungs', [
                'nama' => '',
                'latitude' => 'bukan-angka',
                'longitude' => '',
                'radius_meter' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['nama', 'latitude', 'longitude', 'radius_meter']);

        $this->assertDatabaseCount('buildings', 0);
    }

    public function test_admin_can_manage_divisions(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson('/admin/divisi', [
                'nama_divisi' => 'Divisi Baru',
                'deskripsi' => 'Deskripsi divisi',
                'kuota' => 6,
                'is_active' => 1,
                'aktivitas' => ['Kegiatan A', '  Kegiatan B  ', ''],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $division = Division::where('name', 'Divisi Baru')->firstOrFail();
        $this->assertSame(6, $division->quota);
        $this->assertTrue($division->is_active);
        $this->assertSame(['Kegiatan A', 'Kegiatan B'], $division->activities);

        $this->actingAs($admin)
            ->putJson("/admin/divisi/{$division->id}", [
                'nama_divisi' => 'Divisi Diperbarui',
                'deskripsi' => 'Deskripsi baru',
                'kuota' => 8,
                'is_active' => 1,
                'aktivitas' => ['Kegiatan C'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $division->refresh();
        $this->assertSame('Divisi Diperbarui', $division->name);
        $this->assertSame(8, $division->quota);
        $this->assertSame('Deskripsi baru', $division->description);
        $this->assertSame(['Kegiatan C'], $division->activities);
    }

    public function test_division_validation_rejects_duplicate_name_and_invalid_quota(): void
    {
        $admin = User::factory()->admin()->create();
        Division::factory()->create(['name' => 'Divisi Unik']);

        $this->actingAs($admin)
            ->postJson('/admin/divisi', [
                'nama_divisi' => 'Divisi Unik',
                'kuota' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['nama_divisi', 'kuota']);
    }

    public function test_division_with_applications_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $division = Division::factory()->create();
        InternshipApplication::factory()->create(['division_id' => $division->id]);

        $this->actingAs($admin)
            ->from('/admin/dashboard')
            ->delete("/admin/divisi/{$division->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('divisions', ['id' => $division->id]);
    }

    public function test_unused_division_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $division = Division::factory()->create();

        $this->actingAs($admin)
            ->from('/admin/dashboard')
            ->delete("/admin/divisi/{$division->id}")
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('divisions', ['id' => $division->id]);
    }

    public function test_admin_can_manage_leave_types(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson('/admin/jenis-izin', ['name' => 'Cuti Khusus'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $leaveType = LeaveType::where('name', 'Cuti Khusus')->firstOrFail();

        $this->actingAs($admin)
            ->postJson('/admin/jenis-izin', ['name' => 'Cuti Khusus'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('name');

        $this->actingAs($admin)
            ->from('/admin/jenis-izin')
            ->delete("/admin/jenis-izin/{$leaveType->id}")
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('leave_types', ['id' => $leaveType->id]);
    }

    public function test_leave_type_that_has_been_used_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $attendance = Attendance::factory()->permission()->create();
        $leaveType = $attendance->leaveType;

        $this->actingAs($admin)
            ->from('/admin/jenis-izin')
            ->delete("/admin/jenis-izin/{$leaveType->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('leave_types', ['id' => $leaveType->id]);
    }

    public function test_admin_can_update_the_late_threshold_setting(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->putJson('/admin/admin/jam-telat', ['jam_telat' => '08:30'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('08:30', Setting::where('key', 'jam_telat')->value('value'));

        $this->actingAs($admin)
            ->putJson('/admin/admin/jam-telat', ['jam_telat' => '25:99'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('jam_telat');

        $this->assertSame('08:30', Setting::where('key', 'jam_telat')->value('value'));
    }

    public function test_admin_can_toggle_logbook_review(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from('/admin/dashboard')
            ->post('/logbook/toggle', ['enabled' => 1])
            ->assertSessionHas('success');
        $this->assertSame('1', Setting::where('key', 'logbook_review_enabled')->value('value'));

        $this->actingAs($admin)
            ->from('/admin/dashboard')
            ->post('/logbook/toggle')
            ->assertSessionHas('success');
        $this->assertSame('0', Setting::where('key', 'logbook_review_enabled')->value('value'));
    }

    public function test_staff_cannot_manage_admin_resources(): void
    {
        $pegawai = User::factory()->pegawai()->create();

        $this->actingAs($pegawai)
            ->postJson('/admin/users/store', [
                'username' => 'tidak_boleh',
                'password' => 'rahasia123',
                'role' => 'admin',
            ])
            ->assertRedirect('/pegawai/rekap-absensi');

        $this->assertDatabaseMissing('users', ['username' => 'tidak_boleh']);

        $this->actingAs($pegawai)
            ->putJson('/admin/admin/jam-telat', ['jam_telat' => '09:00'])
            ->assertRedirect('/pegawai/rekap-absensi');

        $this->assertDatabaseMissing('settings', ['key' => 'jam_telat']);
    }

    public function test_admin_dashboard_lists_all_registered_users_in_registered_tab(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin_utama']);
        $siswa = StudentProfile::factory()->create(['full_name' => 'Siswa Terdaftar'])->user;
        $pegawai = User::factory()->pegawai()->create(['username' => 'pegawai_terdaftar']);
        $calon = User::factory()->calonPeserta()->create([
            'username' => 'calon_terdaftar',
            'email' => 'calon@example.test',
        ]);

        $response = $this->actingAs($admin)->get('/admin/dashboard');

        $response->assertOk()
            ->assertViewHas('allUsers', function ($allUsers) use ($admin, $siswa, $pegawai, $calon) {
                return $allUsers->pluck('id')->contains($admin->id)
                    && $allUsers->pluck('id')->contains($siswa->id)
                    && $allUsers->pluck('id')->contains($pegawai->id)
                    && $allUsers->pluck('id')->contains($calon->id);
            })
            ->assertSee('id="user-table-registered"', false)
            ->assertSee('Daftar Pengguna Terdaftar (4)')
            ->assertSee('Siswa Terdaftar')
            ->assertSee('@'.$pegawai->username)
            ->assertSee('@calon_terdaftar')
            ->assertSee('calon@example.test')
            ->assertSee('Calon Peserta')
            ->assertSee('Edit / Ubah Password Calon Peserta')
            ->assertSee('<option value="calon_peserta">Calon Peserta</option>', false);
    }

    public function test_admin_can_update_a_calon_peserta_password(): void
    {
        $admin = User::factory()->admin()->create();
        $calon = User::factory()->calonPeserta()->create([
            'username' => 'calon_lupa_pw',
            'password' => Hash::make('lama12345'),
        ]);

        $this->actingAs($admin)
            ->putJson("/admin/admin/users/{$calon->id}/update", [
                'username' => 'calon_lupa_pw',
                'password' => 'baru12345',
                'role' => 'calon_peserta',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $calon->refresh();
        $this->assertSame('calon_peserta', $calon->role);
        $this->assertTrue(Hash::check('baru12345', $calon->password));
    }

    public function test_admin_dashboard_renders_backup_section_and_docker_volume_instructions(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('id="main-content-backup"', false)
            ->assertSee('Backup Sekarang')
            ->assertSee('Konfigurasi Auto-Backup')
            ->assertSee('name="db_backup_frequency"', false)
            ->assertSee('name="db_backup_month"', false)
            ->assertSee('docker compose cp app:/var/backups/postgres/. ./backups/')
            ->assertDontSee('id="backup-last-log-card"', false);
    }

    public function test_admin_can_update_monthly_and_yearly_backup_settings_and_validates_input(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->putJson('/admin/backup/settings', [
                'db_backup_enabled' => '1',
                'db_backup_frequency' => 'monthly',
                'db_backup_day' => 15,
                'db_backup_time' => '03:30',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('1', Setting::where('key', 'db_backup_enabled')->value('value'));
        $this->assertSame('monthly', Setting::where('key', 'db_backup_frequency')->value('value'));
        $this->assertSame('15', Setting::where('key', 'db_backup_day')->value('value'));
        $this->assertSame('03:30', Setting::where('key', 'db_backup_time')->value('value'));

        $this->actingAs($admin)
            ->putJson('/admin/backup/settings', [
                'db_backup_enabled' => '1',
                'db_backup_frequency' => 'yearly',
                'db_backup_month' => 12,
                'db_backup_day' => 20,
                'db_backup_time' => '04:15',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('yearly', Setting::where('key', 'db_backup_frequency')->value('value'));
        $this->assertSame('12', Setting::where('key', 'db_backup_month')->value('value'));
        $this->assertSame('20', Setting::where('key', 'db_backup_day')->value('value'));
        $this->assertSame('04:15', Setting::where('key', 'db_backup_time')->value('value'));

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Tahunan — Setiap 20 Desember pukul 04:15 WIB');

        $this->actingAs($admin)
            ->putJson('/admin/backup/settings', [
                'db_backup_enabled' => '1',
                'db_backup_frequency' => 'weekly',
                'db_backup_day' => 15,
                'db_backup_time' => '03:30',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['db_backup_frequency']);

        $this->actingAs($admin)
            ->putJson('/admin/backup/settings', [
                'db_backup_enabled' => '1',
                'db_backup_frequency' => 'yearly',
                'db_backup_day' => 15,
                'db_backup_time' => '03:30',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['db_backup_month']);

        $this->actingAs($admin)
            ->putJson('/admin/backup/settings', [
                'db_backup_enabled' => '1',
                'db_backup_frequency' => 'monthly',
                'db_backup_day' => 31,
                'db_backup_time' => '03:30',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['db_backup_day']);
    }

    public function test_console_schedule_registers_monthly_and_yearly_backup_cron_expressions(): void
    {
        Setting::updateOrCreate(['key' => 'db_backup_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'db_backup_frequency'], ['value' => 'monthly']);
        Setting::updateOrCreate(['key' => 'db_backup_day'], ['value' => '15']);
        Setting::updateOrCreate(['key' => 'db_backup_time'], ['value' => '03:30']);

        $schedule = new \Illuminate\Console\Scheduling\Schedule();
        $kernel = $this->app->make(\App\Console\Kernel::class);
        $method = new \ReflectionMethod($kernel, 'schedule');
        $method->setAccessible(true);
        $method->invoke($kernel, $schedule);

        $events = collect($schedule->events());
        $this->assertCount(3, $events);
        $this->assertSame('30 3 15 * *', $events->first()->expression);

        Setting::updateOrCreate(['key' => 'db_backup_frequency'], ['value' => 'yearly']);
        Setting::updateOrCreate(['key' => 'db_backup_month'], ['value' => '12']);
        Setting::updateOrCreate(['key' => 'db_backup_day'], ['value' => '20']);
        Setting::updateOrCreate(['key' => 'db_backup_time'], ['value' => '04:15']);

        $yearlySchedule = new \Illuminate\Console\Scheduling\Schedule();
        $method->invoke($kernel, $yearlySchedule);

        $yearlyEvents = collect($yearlySchedule->events());
        $this->assertCount(3, $yearlyEvents);
        $this->assertSame('15 4 20 12 *', $yearlyEvents->first()->expression);
    }

    public function test_admin_can_trigger_manual_backup_and_non_admin_is_blocked(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $this->actingAs($pegawai)
            ->post('/admin/backup/run')
            ->assertRedirect('/pegawai/rekap-absensi');

        $admin = User::factory()->admin()->create();
        Artisan::shouldReceive('call')
            ->once()
            ->with('backup:run', ['--only-db' => true, '--disable-notifications' => true])
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('Backup completed!');

        $this->actingAs($admin)
            ->postJson('/admin/backup/run')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('success', Setting::where('key', 'db_backup_last_status')->value('value'));
    }

    public function test_admin_can_delete_a_backup_file_and_non_admin_is_blocked(): void
    {
        Storage::fake('backups');
        $disk = Storage::disk('backups');
        $disk->put('Laravel/2026-06-14-02-00-00.zip', 'old-zip');
        $disk->put('Laravel/2026-06-15-02-00-00.zip', 'new-zip');

        $pegawai = User::factory()->pegawai()->create();
        $this->actingAs($pegawai)
            ->delete('/admin/backup/file', ['path' => 'Laravel/2026-06-15-02-00-00.zip'])
            ->assertRedirect('/pegawai/rekap-absensi');
        $disk->assertExists('Laravel/2026-06-15-02-00-00.zip');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->deleteJson('/admin/backup/file', ['path' => '../secret.zip'])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->deleteJson('/admin/backup/file', ['path' => 'Laravel/non-existent.zip'])
            ->assertNotFound();

        $this->actingAs($admin)
            ->deleteJson('/admin/backup/file', ['path' => 'Laravel/2026-06-15-02-00-00.zip'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $disk->assertMissing('Laravel/2026-06-15-02-00-00.zip');
        $disk->assertExists('Laravel/2026-06-14-02-00-00.zip');
    }

    public function test_admin_can_prune_old_backups_when_more_than_ten_exist(): void
    {
        Storage::fake('backups');
        $disk = Storage::disk('backups');
        $baseTime = now()->subDays(20)->timestamp;

        for ($i = 1; $i <= 12; $i++) {
            $path = sprintf('Laravel/backup-%02d.zip', $i);
            $disk->put($path, 'zip-' . $i);
            touch($disk->path($path), $baseTime + ($i * 60));
        }

        $pegawai = User::factory()->pegawai()->create();
        $this->actingAs($pegawai)
            ->post('/admin/backup/prune')
            ->assertRedirect('/pegawai/rekap-absensi');
        $this->assertCount(12, $disk->allFiles());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->postJson('/admin/backup/prune')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('deleted', 2)
            ->assertJsonPath('remaining', 10);

        $disk->assertMissing('Laravel/backup-01.zip');
        $disk->assertMissing('Laravel/backup-02.zip');
        for ($i = 3; $i <= 12; $i++) {
            $disk->assertExists(sprintf('Laravel/backup-%02d.zip', $i));
        }

        $this->actingAs($admin)
            ->postJson('/admin/backup/prune')
            ->assertOk()
            ->assertJsonPath('deleted', 0)
            ->assertJsonPath('remaining', 10);
    }

    public function test_artisan_backup_prune_command_keeps_only_ten_newest_backups(): void
    {
        Storage::fake('backups');
        $disk = Storage::disk('backups');
        $baseTime = now()->subDays(20)->timestamp;

        for ($i = 1; $i <= 13; $i++) {
            $path = sprintf('Laravel/backup-%02d.zip', $i);
            $disk->put($path, 'zip-' . $i);
            touch($disk->path($path), $baseTime + ($i * 60));
        }

        $this->artisan('backup:prune', ['--keep' => 10])
            ->assertExitCode(0);

        $disk->assertMissing('Laravel/backup-01.zip');
        $disk->assertMissing('Laravel/backup-02.zip');
        $disk->assertMissing('Laravel/backup-03.zip');
        for ($i = 4; $i <= 13; $i++) {
            $disk->assertExists(sprintf('Laravel/backup-%02d.zip', $i));
        }
    }

    public function test_manual_backup_run_prunes_old_backups_over_ten(): void
    {
        Storage::fake('backups');
        $disk = Storage::disk('backups');
        $baseTime = now()->subDays(20)->timestamp;

        for ($i = 1; $i <= 11; $i++) {
            $path = sprintf('Laravel/backup-%02d.zip', $i);
            $disk->put($path, 'zip-' . $i);
            touch($disk->path($path), $baseTime + ($i * 60));
        }

        $admin = User::factory()->admin()->create();
        Artisan::shouldReceive('call')
            ->once()
            ->with('backup:run', ['--only-db' => true, '--disable-notifications' => true])
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('Backup completed!');

        $this->actingAs($admin)
            ->postJson('/admin/backup/run')
            ->assertOk()
            ->assertJsonPath('success', true);

        $disk->assertMissing('Laravel/backup-01.zip');
        $this->assertCount(10, $disk->allFiles());
    }

    public function test_admin_can_configure_backup_retention_limit_and_pruning_uses_it(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->putJson('/admin/backup/settings', [
                'db_backup_enabled' => '1',
                'db_backup_frequency' => 'monthly',
                'db_backup_day' => 15,
                'db_backup_time' => '03:30',
                'db_backup_max_files' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['db_backup_max_files']);

        $this->actingAs($admin)
            ->putJson('/admin/backup/settings', [
                'db_backup_enabled' => '1',
                'db_backup_frequency' => 'monthly',
                'db_backup_day' => 15,
                'db_backup_time' => '03:30',
                'db_backup_max_files' => 101,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['db_backup_max_files']);

        $this->actingAs($admin)
            ->putJson('/admin/backup/settings', [
                'db_backup_enabled' => '1',
                'db_backup_frequency' => 'monthly',
                'db_backup_day' => 15,
                'db_backup_time' => '03:30',
                'db_backup_max_files' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('3', Setting::where('key', 'db_backup_max_files')->value('value'));

        Storage::fake('backups');
        $disk = Storage::disk('backups');
        $baseTime = now()->subDays(10)->timestamp;

        for ($i = 1; $i <= 5; $i++) {
            $path = sprintf('Laravel/backup-%02d.zip', $i);
            $disk->put($path, 'zip-' . $i);
            touch($disk->path($path), $baseTime + ($i * 60));
        }

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Hapus Backup Lama (> 3)', false);

        $this->actingAs($admin)
            ->postJson('/admin/backup/prune')
            ->assertOk()
            ->assertJsonPath('deleted', 2)
            ->assertJsonPath('remaining', 3);

        $disk->assertMissing('Laravel/backup-01.zip');
        $disk->assertMissing('Laravel/backup-02.zip');
        $disk->assertExists('Laravel/backup-03.zip');
        $disk->assertExists('Laravel/backup-04.zip');
        $disk->assertExists('Laravel/backup-05.zip');

        $disk->put('Laravel/backup-06.zip', 'zip-6');
        touch($disk->path('Laravel/backup-06.zip'), $baseTime + 360);

        $this->artisan('backup:prune')->assertExitCode(0);
        $disk->assertMissing('Laravel/backup-03.zip');
        $this->assertCount(3, $disk->allFiles());
    }
}
