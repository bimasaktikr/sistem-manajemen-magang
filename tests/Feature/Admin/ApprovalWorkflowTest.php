<?php

namespace Tests\Feature\Admin;

use App\Models\ApplicationMember;
use App\Models\Division;
use App\Models\EmployeeProfile;
use App\Models\InternshipApplication;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function applicationWithLeader(array $attributes = [], array $leaderAttributes = []): InternshipApplication
    {
        $divisionId = $attributes['division_id'] ?? Division::factory()->create(['quota' => 5])->id;
        $leader = User::factory()->calonPeserta()->create($leaderAttributes);

        $application = InternshipApplication::factory()->create(array_merge([
            'leader_user_id' => $leader->id,
            'division_id' => $divisionId,
            'status' => 'pending',
            'start_date' => '2026-06-20',
            'end_date' => '2026-07-20',
        ], $attributes));

        ApplicationMember::factory()->leader()->create([
            'application_id' => $application->id,
            'user_id' => $leader->id,
            'full_name' => 'Peserta Magang',
            'institution' => 'Universitas Brawijaya',
            'major' => 'Statistika',
            'phone' => '081234567890',
            'cv_path' => 'pendaftaran/cv/2026-06/cv.pdf',
        ]);

        return $application->fresh();
    }

    public function test_admin_can_approve_an_application_and_activate_the_student(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader();
        $leader = $application->leader;

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/approve")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_over_quota', false);

        $application->refresh();
        $this->assertSame('approved', $application->status);
        $this->assertSame($admin->id, $application->approved_by);
        $this->assertNotNull($application->approved_at);
        $this->assertFalse($application->is_over_quota);

        $leader->refresh();
        $this->assertSame('siswa', $leader->role);
        $profile = StudentProfile::where('user_id', $leader->id)->firstOrFail();
        $this->assertSame($application->division_id, $profile->division_id);
        $this->assertSame('2026-06-20', $profile->start_date->toDateString());
        $this->assertSame('2026-07-20', $profile->end_date->toDateString());
        $this->assertSame('Peserta Magang', $profile->full_name);
        $this->assertSame('Universitas Brawijaya', $profile->institution);
        $this->assertSame('Statistika', $profile->major);

        $this->assertDatabaseHas('log_activities', [
            'action' => 'Approve Pendaftaran Magang Berhasil',
            'status' => 'berhasil',
        ]);
    }

    public function test_approving_a_group_creates_a_profile_for_every_member(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader();
        $member = User::factory()->calonPeserta()->create();
        ApplicationMember::factory()->create([
            'application_id' => $application->id,
            'user_id' => $member->id,
            'full_name' => 'Anggota Dua',
            'institution' => 'Universitas Negeri Malang',
            'major' => 'Informatika',
            'phone' => '0812',
            'cv_path' => 'cv.pdf',
            'is_leader' => false,
        ]);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/approve")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('siswa', $application->leader->fresh()->role);
        $this->assertSame('siswa', $member->fresh()->role);
        $this->assertDatabaseHas('student_profiles', ['user_id' => $member->id, 'full_name' => 'Anggota Dua']);
        $this->assertDatabaseCount('student_profiles', 2);
    }

    public function test_approval_is_rejected_when_division_quota_is_full(): void
    {
        $admin = User::factory()->admin()->create();
        $division = Division::factory()->create(['quota' => 1]);
        StudentProfile::factory()->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-07-31',
        ]);
        $application = $this->applicationWithLeader(['division_id' => $division->id]);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/approve")
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('needs_over_quota_confirmation', true);

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame('calon_peserta', $application->leader->fresh()->role);
        $this->assertDatabaseCount('student_profiles', 1);
    }

    public function test_approval_can_override_a_full_quota_when_explicitly_forced(): void
    {
        $admin = User::factory()->admin()->create();
        $division = Division::factory()->create(['quota' => 1]);
        StudentProfile::factory()->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-07-31',
        ]);
        $application = $this->applicationWithLeader(['division_id' => $division->id]);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/approve", ['force_over_quota' => true])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_over_quota', true);

        $application->refresh();
        $this->assertSame('approved', $application->status);
        $this->assertTrue($application->is_over_quota);
        $this->assertDatabaseHas('student_profiles', ['user_id' => $application->leader_user_id]);
        $this->assertSame(1, $division->fresh()->quota);
    }

    public function test_approving_an_already_approved_application_is_a_noop(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'approved', 'approved_at' => now()->subDay()]);
        $approvedAt = $application->approved_at;

        $this->actingAs($admin)
            ->from('/pendaftaran')
            ->post("/pendaftaran/{$application->id}/approve")
            ->assertSessionHas('info');

        $application->refresh();
        $this->assertSame('approved', $application->status);
        $this->assertTrue($approvedAt->equalTo($application->approved_at));
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_staff_can_only_approve_applicants_of_their_own_division(): void
    {
        $ownDivision = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $ownDivision->id]);
        $application = $this->applicationWithLeader(['division_id' => $otherDivision->id]);

        $this->actingAs($employee->user)
            ->from('/pegawai/rekap-absensi')
            ->post("/pendaftaran/{$application->id}/approve")
            ->assertRedirect('/pegawai/rekap-absensi')
            ->assertSessionHas('error');

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame('calon_peserta', $application->leader->fresh()->role);
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_staff_can_approve_applicants_of_their_own_division(): void
    {
        $division = Division::factory()->create(['quota' => 5]);
        $employee = EmployeeProfile::factory()->create(['division_id' => $division->id]);
        $application = $this->applicationWithLeader(['division_id' => $division->id]);

        $this->actingAs($employee->user)
            ->postJson("/pendaftaran/{$application->id}/approve")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('approved', $application->fresh()->status);
        $this->assertSame('siswa', $application->leader->fresh()->role);
    }

    public function test_admin_can_reject_an_application_with_a_note(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader();

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reject", [
                'catatan_admin' => 'Berkas portofolio belum sesuai ketentuan.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('rejected', $application->status);
        $this->assertSame('Berkas portofolio belum sesuai ketentuan.', $application->admin_note);
        $this->assertSame($admin->id, $application->approved_by);
        $this->assertNotNull($application->approved_at);
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_rejecting_requires_a_manual_reason_and_does_not_use_a_system_template(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader();

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reject", [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('catatan_admin');

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertNull($application->fresh()->admin_note);
    }

    public function test_rejecting_validates_the_note_length(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader();

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reject", [
                'catatan_admin' => str_repeat('a', 501),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('catatan_admin');

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_staff_cannot_reject_applicants_of_another_division(): void
    {
        $ownDivision = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $ownDivision->id]);
        $application = $this->applicationWithLeader(['division_id' => $otherDivision->id]);

        $this->actingAs($employee->user)
            ->postJson("/pendaftaran/{$application->id}/reject", [
                'catatan_admin' => 'Berkas tidak sesuai dengan kebutuhan divisi.',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_admin_can_cancel_a_rejection_and_return_status_to_pending(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader([
            'status' => 'rejected',
            'admin_note' => 'Berkas belum lengkap.',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/cancel-reject")
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('pending', $application->status);
        $this->assertNull($application->admin_note);
        $this->assertNull($application->approved_by);
        $this->assertNull($application->approved_at);
    }

    public function test_staff_can_cancel_a_rejection_in_their_own_division(): void
    {
        $division = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $division->id]);
        $application = $this->applicationWithLeader([
            'division_id' => $division->id,
            'status' => 'rejected',
            'admin_note' => 'Salah klik tolak.',
            'approved_by' => $employee->user->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($employee->user)
            ->postJson("/pendaftaran/{$application->id}/cancel-reject")
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('pending', $application->status);
        $this->assertNull($application->admin_note);
    }

    public function test_staff_cannot_cancel_a_rejection_of_another_division(): void
    {
        $ownDivision = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $ownDivision->id]);
        $application = $this->applicationWithLeader([
            'division_id' => $otherDivision->id,
            'status' => 'rejected',
            'admin_note' => 'Berkas belum sesuai.',
        ]);

        $this->actingAs($employee->user)
            ->postJson("/pendaftaran/{$application->id}/cancel-reject")
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('rejected', $application->fresh()->status);
    }

    public function test_cannot_cancel_rejection_for_non_rejected_application(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'pending']);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/cancel-reject")
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_admin_can_reschedule_an_application(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader();

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reschedule", [
                'tanggal_mulai_saran' => '2026-07-01',
                'tanggal_selesai_saran' => '2026-08-01',
                'catatan_revisi_jadwal' => 'Kuota bulan Juni penuh untuk divisi ini.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('rescheduled', $application->status);
        $this->assertSame('2026-07-01', $application->suggested_start_date->toDateString());
        $this->assertSame('2026-08-01', $application->suggested_end_date->toDateString());
        $this->assertSame('Kuota bulan Juni penuh untuk divisi ini.', $application->reschedule_reason);
        $this->assertSame($admin->id, $application->rescheduled_by);
        $this->assertNotNull($application->rescheduled_at);
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_reschedule_validates_the_suggested_dates_and_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader();

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reschedule", [
                'tanggal_mulai_saran' => '2026-06-01',
                'tanggal_selesai_saran' => '2026-05-01',
                'catatan_revisi_jadwal' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors([
                'tanggal_mulai_saran',
                'tanggal_selesai_saran',
                'catatan_revisi_jadwal',
            ]);

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_rescheduling_requires_quota_confirmation_when_the_new_period_is_full(): void
    {
        $admin = User::factory()->admin()->create();
        $division = Division::factory()->create(['quota' => 1]);
        StudentProfile::factory()->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-08-31',
        ]);
        $application = $this->applicationWithLeader(['division_id' => $division->id]);
        $payload = [
            'tanggal_mulai_saran' => '2026-07-01',
            'tanggal_selesai_saran' => '2026-08-01',
            'catatan_revisi_jadwal' => 'Penyesuaian jadwal.',
        ];

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reschedule", $payload)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('needs_over_quota_confirmation', true);

        $this->assertSame('pending', $application->fresh()->status);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reschedule", array_merge($payload, [
                'force_over_quota' => true,
            ]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('rescheduled', $application->status);
        $this->assertTrue($application->is_over_quota);
    }

    public function test_an_approved_application_cannot_be_rescheduled(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'approved']);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reschedule", [
                'tanggal_mulai_saran' => '2026-07-01',
                'tanggal_selesai_saran' => '2026-08-01',
                'catatan_revisi_jadwal' => 'Penyesuaian jadwal.',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_staff_cannot_reschedule_applicants_of_another_division(): void
    {
        $ownDivision = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $ownDivision->id]);
        $application = $this->applicationWithLeader(['division_id' => $otherDivision->id]);

        $this->actingAs($employee->user)
            ->postJson("/pendaftaran/{$application->id}/reschedule", [
                'tanggal_mulai_saran' => '2026-07-01',
                'tanggal_selesai_saran' => '2026-08-01',
                'catatan_revisi_jadwal' => 'Penyesuaian jadwal.',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_admin_can_approve_a_resignation_request_and_free_the_quota(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'resignation_requested']);
        $leader = $application->leader;
        $leader->update(['role' => 'siswa']);
        StudentProfile::factory()->create([
            'user_id' => $leader->id,
            'division_id' => $application->division_id,
        ]);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/approve-undur-diri", [
                'catatan' => 'Sudah diverifikasi.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('resigned', $application->status);
        $this->assertSame($admin->id, $application->resignation_approved_by);
        $this->assertSame('Sudah diverifikasi.', $application->resignation_admin_note);
        $this->assertSame('approved', $application->resignation_history[0]['action']);
        $this->assertSame('calon_peserta', $leader->fresh()->role);
        $this->assertDatabaseMissing('student_profiles', ['user_id' => $leader->id]);
    }

    public function test_resignation_approval_requires_a_pending_resignation_request(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'approved']);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/approve-undur-diri")
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_resignation_approval_cannot_be_done_by_staff_from_another_division(): void
    {
        $ownDivision = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $ownDivision->id]);
        $application = $this->applicationWithLeader([
            'division_id' => $otherDivision->id,
            'status' => 'resignation_requested',
        ]);

        $this->actingAs($employee->user)
            ->postJson("/pendaftaran/{$application->id}/approve-undur-diri")
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('resignation_requested', $application->fresh()->status);
    }

    public function test_admin_can_reject_a_resignation_request_and_keep_the_internship_active(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'resignation_requested']);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reject-undur-diri", [
                'catatan_admin' => 'Alasan belum dapat diterima.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('approved', $application->status);
        $this->assertSame('Alasan belum dapat diterima.', $application->resignation_admin_note);
        $this->assertSame('rejected', $application->resignation_history[0]['action']);
    }

    public function test_rejecting_a_resignation_requires_a_note(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'resignation_requested']);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reject-undur-diri", [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('catatan');

        $this->assertSame('resignation_requested', $application->fresh()->status);
    }

    public function test_rejecting_a_resignation_requires_a_pending_request(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'approved']);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/reject-undur-diri", [
                'catatan_admin' => 'Tidak ada permohonan.',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_admin_can_terminate_a_participant_with_a_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'approved']);
        $leader = $application->leader;
        $leader->update(['role' => 'siswa']);
        StudentProfile::factory()->create([
            'user_id' => $leader->id,
            'division_id' => $application->division_id,
            'end_date' => '2026-07-20',
        ]);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/berhentikan", [
                'alasan_pemberhentian' => 'Melanggar peraturan kedisiplinan kantor.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('terminated', $application->status);
        $this->assertSame('terminated', $application->resignation_history[0]['action']);
        $this->assertSame('Melanggar peraturan kedisiplinan kantor.', $application->resignation_history[0]['reason']);
        $this->assertSame('2026-06-15', $application->end_date->toDateString());
        $this->assertSame('calon_peserta', $leader->fresh()->role);
        $this->assertSame('2026-06-14', StudentProfile::where('user_id', $leader->id)->firstOrFail()->end_date->toDateString());
        $this->assertDatabaseHas('log_activities', [
            'action' => 'Pemberhentian Siswa Magang',
            'status' => 'warning',
        ]);
    }

    public function test_terminating_validates_the_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $application = $this->applicationWithLeader(['status' => 'approved']);

        $this->actingAs($admin)
            ->postJson("/pendaftaran/{$application->id}/berhentikan", [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('alasan_pemberhentian');

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_staff_cannot_terminate_a_participant_from_another_division(): void
    {
        $ownDivision = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $ownDivision->id]);
        $application = $this->applicationWithLeader([
            'division_id' => $otherDivision->id,
            'status' => 'approved',
        ]);

        $this->actingAs($employee->user)
            ->from('/pegawai/rekap-absensi')
            ->post("/pendaftaran/{$application->id}/berhentikan", [
                'alasan_pemberhentian' => 'Tidak hadir tanpa keterangan.',
            ])
            ->assertSessionHas('error');

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_admin_can_change_a_students_internship_period(): void
    {
        $admin = User::factory()->admin()->create();
        $student = StudentProfile::factory()->active()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-07-31',
        ]);
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $student->user_id,
            'division_id' => $student->division_id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-07-31',
        ]);

        $this->actingAs($admin)
            ->postJson("/siswa/{$student->id}/update-periode", [
                'tanggal_mulai' => '2026-06-05',
                'tanggal_selesai' => '2026-08-15',
                'alasan' => 'Penyesuaian jadwal kampus.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('new_end_date', '15/08/2026');

        $student->refresh();
        $this->assertSame('2026-06-05', $student->start_date->toDateString());
        $this->assertSame('2026-08-15', $student->end_date->toDateString());

        $application->refresh();
        $this->assertSame('2026-06-05', $application->start_date->toDateString());
        $this->assertSame('2026-08-15', $application->end_date->toDateString());
        $this->assertSame('siswa', $student->user->fresh()->role);
    }

    public function test_updating_a_students_period_validates_dates(): void
    {
        $admin = User::factory()->admin()->create();
        $student = StudentProfile::factory()->active()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-07-31',
        ]);

        $this->actingAs($admin)
            ->postJson("/siswa/{$student->id}/update-periode", [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('tanggal_selesai');

        $this->actingAs($admin)
            ->postJson("/siswa/{$student->id}/update-periode", [
                'tanggal_mulai' => '2026-06-10',
                'tanggal_selesai' => '2026-06-01',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('tanggal_selesai');

        $this->assertSame('2026-07-31', $student->fresh()->end_date->toDateString());
    }

    public function test_staff_cannot_change_the_period_of_a_student_outside_their_division(): void
    {
        $ownDivision = Division::factory()->create();
        $student = StudentProfile::factory()->active()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $ownDivision->id]);

        $this->actingAs($employee->user)
            ->postJson("/siswa/{$student->id}/update-periode", [
                'tanggal_selesai' => '2026-08-15',
            ])
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->assertSame($student->end_date->toDateString(), $student->fresh()->end_date->toDateString());
    }

    public function test_quota_calendar_reports_daily_occupancy_for_a_division(): void
    {
        $admin = User::factory()->admin()->create();
        $division = Division::factory()->create(['quota' => 1]);
        StudentProfile::factory()->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-10',
            'end_date' => '2026-06-20',
            'full_name' => 'Penghuni Kuota',
        ]);

        $this->actingAs($admin)
            ->getJson("/divisi/{$division->id}/quota-calendar?year=2026&month=6")
            ->assertOk()
            ->assertJsonPath('year', 2026)
            ->assertJsonPath('month', 6)
            ->assertJsonPath('total_days', 30)
            ->assertJsonPath('divisi.kuota', 1)
            ->assertJsonPath('days.0.tanggal', '2026-06-01')
            ->assertJsonPath('days.0.terisi', 0)
            ->assertJsonPath('days.0.status', 'tersedia')
            ->assertJsonPath('days.9.tanggal', '2026-06-10')
            ->assertJsonPath('days.9.terisi', 1)
            ->assertJsonPath('days.9.sisa', 0)
            ->assertJsonPath('days.9.status', 'penuh')
            ->assertJsonPath('days.15.tanggal', '2026-06-16')
            ->assertJsonPath('days.15.terisi', 1)
            ->assertJsonPath('days.20.tanggal', '2026-06-21')
            ->assertJsonPath('days.20.terisi', 0)
            ->assertJsonPath('days.20.status', 'tersedia');
    }

    public function test_staff_and_admin_can_view_the_quota_calendar_but_students_cannot(): void
    {
        $division = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create();
        $admin = User::factory()->admin()->create();
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($employee->user)
            ->getJson("/divisi/{$division->id}/quota-calendar?year=2026&month=6")
            ->assertOk();

        $this->actingAs($admin)
            ->getJson("/divisi/{$division->id}/quota-calendar?year=2026&month=6")
            ->assertOk();

        $this->actingAs($student->user)
            ->get("/divisi/{$division->id}/quota-calendar?year=2026&month=6")
            ->assertRedirect('/siswa/absen');
    }
}
