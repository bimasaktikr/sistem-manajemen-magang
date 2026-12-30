<?php

namespace Tests\Feature\Certificate;

use App\Models\ApplicationMember;
use App\Models\Certificate;
use App\Models\Division;
use App\Models\EmployeeProfile;
use App\Models\InternshipApplication;
use App\Models\StudentMonthlyProgress;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use RefreshDatabase;

    private function studentWithCompleteProgress(array $profile = []): StudentProfile
    {
        $student = StudentProfile::factory()->create(array_merge([
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
            'full_name' => 'Dian Puspita',
        ], $profile));

        StudentMonthlyProgress::factory()
            ->for($student, 'student')
            ->forPeriod(2026, 6)
            ->approved()
            ->create();

        return $student;
    }

    private function issuePayload(StudentProfile $student, array $overrides = []): array
    {
        return array_merge([
            'student_id' => $student->id,
            'certificate_number' => 'B-1234/35730/KP.010/06/2026',
            'predicate' => 'Sangat Baik',
            'issue_date' => '2026-06-30',
            'signer_name' => 'Erny Fatma Setyoharini, S.E., M.Si.',
            'signer_position' => 'Kepala BPS Kota Malang',
            'notes' => 'Selesai tepat waktu',
        ], $overrides);
    }

    public function test_staff_can_issue_a_certificate_for_a_student_with_complete_progress(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = $this->studentWithCompleteProgress();
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $student->user_id,
            'division_id' => $student->division_id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $this->actingAs($pegawai)
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student, [
                'certificate_number' => '  B-1234/35730/KP.010/06/2026  ',
                'signer_name' => '  Erny Fatma Setyoharini, S.E., M.Si.  ',
                'signer_position' => '  Kepala BPS Kota Malang  ',
            ]))
            ->assertSessionHas('success');

        $certificate = Certificate::firstOrFail();
        $this->assertSame($student->id, $certificate->student_id);
        $this->assertSame($student->user_id, $certificate->user_id);
        $this->assertSame($application->id, $certificate->application_id);
        $this->assertSame($student->division_id, $certificate->division_id);
        $this->assertSame('B-1234/35730/KP.010/06/2026', $certificate->certificate_number);
        $this->assertSame('Sangat Baik', $certificate->predicate);
        $this->assertSame('Dian Puspita', $certificate->student_name);
        $this->assertSame('Erny Fatma Setyoharini, S.E., M.Si.', $certificate->signer_name);
        $this->assertSame('Kepala BPS Kota Malang', $certificate->signer_position);
        $this->assertSame($pegawai->id, $certificate->issued_by);
        $this->assertSame('issued', $certificate->status);

        $this->assertSame('completed', $application->fresh()->status);
        $this->assertSame('calon_peserta', $student->user->fresh()->role);
        $this->assertDatabaseHas('log_activities', [
            'action' => 'Terbitkan Sertifikat Magang',
            'status' => 'berhasil',
        ]);
    }

    public function test_certificate_requires_all_monthly_progress_to_be_approved(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = StudentProfile::factory()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-07-31',
        ]);
        StudentMonthlyProgress::factory()
            ->for($student, 'student')
            ->forPeriod(2026, 6)
            ->approved()
            ->create();
        StudentMonthlyProgress::factory()
            ->for($student, 'student')
            ->forPeriod(2026, 7)
            ->create();

        $this->actingAs($pegawai)
            ->from('/pegawai/rekap-absensi')
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student))
            ->assertRedirect('/pegawai/rekap-absensi')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('certificates', 0);
        $this->assertSame('siswa', $student->user->fresh()->role);
    }

    public function test_certificate_cannot_be_issued_without_any_progress(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = StudentProfile::factory()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $this->actingAs($pegawai)
            ->from('/pegawai/rekap-absensi')
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('certificates', 0);
    }

    /**
     * @dataProvider closedApplicationStatuses
     */
    public function test_certificate_is_rejected_for_resigned_or_terminated_participants(string $status): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = $this->studentWithCompleteProgress();
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $student->user_id,
            'division_id' => $student->division_id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
            'status' => $status,
        ]);
        ApplicationMember::factory()->leader()->create([
            'application_id' => $application->id,
            'user_id' => $student->user_id,
        ]);

        $this->actingAs($pegawai)
            ->from('/pegawai/rekap-absensi')
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('certificates', 0);
        $this->assertSame($status, $application->fresh()->status);
    }

    public static function closedApplicationStatuses(): array
    {
        return [
            'resigned' => ['resigned'],
            'terminated' => ['terminated'],
        ];
    }

    public function test_certificate_issue_validates_required_fields(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = $this->studentWithCompleteProgress();

        $this->actingAs($pegawai)
            ->from('/pegawai/rekap-absensi')
            ->post('/pegawai/sertifikat/terbitkan', [
                'student_id' => 999999,
            ])
            ->assertSessionHasErrors([
                'student_id',
                'certificate_number',
                'predicate',
                'issue_date',
                'signer_name',
                'signer_position',
            ]);

        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_issuing_a_certificate_twice_updates_the_same_student_record(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = $this->studentWithCompleteProgress();

        $this->actingAs($pegawai)
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student))
            ->assertSessionHas('success');

        $this->actingAs($pegawai)
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student, [
                'certificate_number' => 'B-9999/35730/KP.010/06/2026',
                'predicate' => 'Baik',
            ]))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('certificates', 1);
        $certificate = Certificate::firstOrFail();
        $this->assertSame('B-9999/35730/KP.010/06/2026', $certificate->certificate_number);
        $this->assertSame('Baik', $certificate->predicate);
    }

    public function test_students_cannot_issue_certificates(): void
    {
        $student = $this->studentWithCompleteProgress();

        $this->actingAs($student->user)
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student))
            ->assertRedirect('/siswa/absen');

        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_admins_cannot_issue_certificates(): void
    {
        $admin = User::factory()->admin()->create();
        $student = $this->studentWithCompleteProgress();

        $this->actingAs($admin)
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student))
            ->assertRedirect('/admin/dashboard');

        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_certificate_cannot_be_issued_before_internship_end_date(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = $this->studentWithCompleteProgress([
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $this->actingAs($pegawai)
            ->from('/pegawai/rekap-absensi')
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student))
            ->assertRedirect('/pegawai/rekap-absensi')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('certificates', 0);
        $this->assertSame('siswa', $student->user->fresh()->role);
    }

    public function test_staff_cannot_issue_certificate_for_student_in_another_division(): void
    {
        $ownDivision = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $ownDivision->id]);
        $student = $this->studentWithCompleteProgress(['division_id' => $otherDivision->id]);

        $this->actingAs($employee->user)
            ->from('/pegawai/rekap-absensi')
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student))
            ->assertRedirect('/pegawai/rekap-absensi')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_group_application_stays_approved_until_all_members_receive_certificates(): void
    {
        $division = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $division->id]);
        $memberA = $this->studentWithCompleteProgress(['division_id' => $division->id, 'full_name' => 'Anggota A']);
        $memberB = $this->studentWithCompleteProgress(['division_id' => $division->id, 'full_name' => 'Anggota B']);

        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $memberA->user_id,
            'division_id' => $division->id,
            'type' => 'kelompok',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
        ]);
        ApplicationMember::factory()->leader()->create([
            'application_id' => $application->id,
            'user_id' => $memberA->user_id,
        ]);
        ApplicationMember::factory()->create([
            'application_id' => $application->id,
            'user_id' => $memberB->user_id,
        ]);

        // Terbitkan untuk Anggota A: aplikasi kelompok masih approved, Anggota B belum punya sertifikat
        $this->actingAs($employee->user)
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($memberA, ['certificate_number' => 'B-001/2026']))
            ->assertSessionHas('success');

        $this->assertSame('approved', $application->fresh()->status);
        $this->assertNotNull($application->fresh()->certificateForUser($memberA->user_id));
        $this->assertNull($application->fresh()->certificateForUser($memberB->user_id));

        // Terbitkan untuk Anggota B: sekarang semua anggota sudah menerima sertifikat -> completed
        $this->actingAs($employee->user)
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($memberB, ['certificate_number' => 'B-002/2026']))
            ->assertSessionHas('success');

        $this->assertSame('completed', $application->fresh()->status);
        $this->assertNotNull($application->fresh()->certificateForUser($memberB->user_id));
    }

    public function test_reapplied_alumni_certificate_does_not_overwrite_previous_certificate(): void
    {
        $division = Division::factory()->create();
        $employee = EmployeeProfile::factory()->create(['division_id' => $division->id]);
        $student = $this->studentWithCompleteProgress(['division_id' => $division->id]);

        $firstApp = InternshipApplication::factory()->create([
            'leader_user_id' => $student->user_id,
            'division_id' => $division->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-02-28',
            'status' => 'completed',
        ]);
        Certificate::factory()->create([
            'user_id' => $student->user_id,
            'student_id' => $student->id,
            'application_id' => $firstApp->id,
            'certificate_number' => 'B-OLD/2026',
        ]);

        $secondApp = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $student->user_id,
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
        ]);

        $this->actingAs($employee->user)
            ->post('/pegawai/sertifikat/terbitkan', $this->issuePayload($student, ['certificate_number' => 'B-NEW/2026']))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('certificates', 2);
        $this->assertDatabaseHas('certificates', [
            'application_id' => $firstApp->id,
            'certificate_number' => 'B-OLD/2026',
        ]);
        $this->assertDatabaseHas('certificates', [
            'application_id' => $secondApp->id,
            'certificate_number' => 'B-NEW/2026',
        ]);
    }

    public function test_certificate_can_be_viewed_by_its_owner(): void
    {
        $certificate = Certificate::factory()->create(['student_name' => 'Dian Puspita']);

        $this->actingAs($certificate->user)
            ->get("/sertifikat/{$certificate->id}")
            ->assertOk()
            ->assertSee('Dian Puspita')
            ->assertSee($certificate->certificate_number);
    }

    public function test_owner_can_view_certificate_via_clean_sertifikat_url(): void
    {
        $certificate = Certificate::factory()->create(['student_name' => 'Zena Agustania']);

        $this->actingAs($certificate->user)
            ->get('/sertifikat')
            ->assertOk()
            ->assertSee('Zena Agustania')
            ->assertSee($certificate->certificate_number);
    }

    public function test_opening_certificate_via_post_redirects_to_clean_sertifikat_url(): void
    {
        $certificate = Certificate::factory()->create(['student_name' => 'Zena Agustania']);

        $this->actingAs($certificate->user)
            ->post('/sertifikat/buka', ['certificate_id' => $certificate->id])
            ->assertRedirect(route('sertifikat.index'));

        $this->actingAs($certificate->user)
            ->get('/sertifikat')
            ->assertOk()
            ->assertSee('Zena Agustania');
    }

    public function test_other_participant_cannot_open_someone_elses_certificate_via_post(): void
    {
        $certificate = Certificate::factory()->create();
        $other = User::factory()->calonPeserta()->create();

        $this->actingAs($other)
            ->post('/sertifikat/buka', ['certificate_id' => $certificate->id])
            ->assertForbidden();
    }

    public function test_certificate_is_forbidden_for_other_participants(): void
    {
        $certificate = Certificate::factory()->create();
        $other = User::factory()->calonPeserta()->create();

        $this->actingAs($other)
            ->get("/sertifikat/{$certificate->id}")
            ->assertForbidden();
    }

    public function test_certificate_can_be_viewed_by_admin_and_staff(): void
    {
        $certificate = Certificate::factory()->create();
        $admin = User::factory()->admin()->create();
        $pegawai = User::factory()->pegawai()->create();

        $this->actingAs($admin)->get("/sertifikat/{$certificate->id}")->assertOk();
        $this->actingAs($pegawai)->get("/sertifikat/{$certificate->id}")->assertOk();
    }

    public function test_unknown_certificate_returns_not_found(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get('/sertifikat/999999')->assertNotFound();
    }

    public function test_guest_cannot_view_a_certificate(): void
    {
        $certificate = Certificate::factory()->create();

        $this->get("/sertifikat/{$certificate->id}")
            ->assertRedirect(route('login'));
    }
}
