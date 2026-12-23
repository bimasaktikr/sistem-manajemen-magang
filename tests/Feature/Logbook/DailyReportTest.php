<?php

namespace Tests\Feature\Logbook;

use App\Models\EmployeeProfile;
use App\Models\Logbook;
use App\Models\Setting;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_submit_todays_logbook_with_multiple_activities_as_pending_review(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->post('/siswa/logbook', [
                'date' => '2026-06-15',
                'activities' => [
                    [
                        'activity' => 'Merekap data survei harga konsumen',
                        'result' => 'Tabel rekap selesai',
                    ],
                    [
                        'activity' => 'Menginput data ke sistem',
                        'result' => '',
                    ],
                ],
            ])
            ->assertRedirect(route('siswa.absen.form', ['tab' => 'logbook', 'date' => '2026-06-15']))
            ->assertSessionHas('success');

        $logbook = Logbook::with('activities')->firstOrFail();
        $this->assertSame($student->id, $logbook->student_id);
        $this->assertSame('2026-06-15', $logbook->date->toDateString());
        $this->assertSame(Logbook::STATUS_PENDING, $logbook->status);
        $this->assertCount(2, $logbook->activities);

        $this->assertSame('Merekap data survei harga konsumen', $logbook->activities[0]->activity);
        $this->assertSame('Tabel rekap selesai', $logbook->activities[0]->result);
        $this->assertSame(1, $logbook->activities[0]->sort_order);

        $this->assertSame('Menginput data ke sistem', $logbook->activities[1]->activity);
        $this->assertNull($logbook->activities[1]->result);
        $this->assertSame(2, $logbook->activities[1]->sort_order);
    }

    public function test_logbook_allows_more_than_ten_activities_in_a_day(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $activities = collect(range(1, 12))
            ->map(fn ($i) => ['activity' => "Kegiatan ke-{$i}", 'result' => "Hasil ke-{$i}"])
            ->all();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activities' => $activities,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('logbook.activities.11.activity', 'Kegiatan ke-12')
            ->assertJsonPath('logbook.activities.11.result', 'Hasil ke-12');

        $logbook = Logbook::with('activities')->firstOrFail();
        $this->assertCount(12, $logbook->activities);
        $this->assertSame('Kegiatan ke-12', $logbook->activities[11]->activity);
        $this->assertSame(12, $logbook->activities[11]->sort_order);
    }

    public function test_logbook_submission_requires_at_least_one_activity(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activities' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('activities');

        $this->assertDatabaseCount('logbooks', 0);
        $this->assertDatabaseCount('logbook_activities', 0);
    }

    public function test_logbook_submission_returns_json_when_requested(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activities' => [
                    ['activity' => 'Mengolah data statistik'],
                    ['activity' => 'Menyusun laporan harian', 'result' => 'Draft laporan'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('logbook.status', Logbook::STATUS_PENDING)
            ->assertJsonPath('logbook.activities.0.activity', 'Mengolah data statistik')
            ->assertJsonPath('logbook.activities.1.activity', 'Menyusun laporan harian')
            ->assertJsonPath('logbook.activities.1.result', 'Draft laporan');
    }

    public function test_logbook_is_auto_approved_when_review_is_disabled(): void
    {
        Setting::create(['key' => 'logbook_review_enabled', 'value' => '0']);
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activities' => [
                    ['activity' => 'Mengolah data statistik'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('logbook.status', Logbook::STATUS_APPROVED);

        $this->assertNotNull(Logbook::firstOrFail()->reviewed_at);
    }

    /**
     * @dataProvider invalidLogbookPayloads
     */
    public function test_invalid_logbook_input_is_rejected(array $payload, string $field): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('logbooks', 0);
        $this->assertDatabaseCount('logbook_activities', 0);
    }

    public static function invalidLogbookPayloads(): array
    {
        $valid = [
            'date' => '2026-06-15',
            'activities' => [
                [
                    'activity' => 'Kegiatan yang valid',
                    'result' => 'Hasil yang valid',
                ],
            ],
        ];

        return [
            'missing date' => [array_diff_key($valid, ['date' => true]), 'date'],
            'bad date format' => [array_merge($valid, ['date' => '15-06-2026']), 'date'],
            'missing activities' => [array_diff_key($valid, ['activities' => true]), 'activities'],
            'empty activities' => [array_merge($valid, ['activities' => []]), 'activities'],
            'missing activity text' => [
                array_merge($valid, ['activities' => [['result' => 'Tanpa uraian']]]),
                'activities.0.activity',
            ],
            'activity too short' => [
                array_merge($valid, ['activities' => [['activity' => 'ab']]]),
                'activities.0.activity',
            ],
            'activity too long' => [
                array_merge($valid, ['activities' => [['activity' => str_repeat('a', 2001)]]]),
                'activities.0.activity',
            ],
            'result too long' => [
                array_merge($valid, ['activities' => [[
                    'activity' => 'Kegiatan yang valid',
                    'result' => str_repeat('b', 2001),
                ]]]),
                'activities.0.result',
            ],
        ];
    }

    public function test_logbook_for_tomorrow_is_rejected(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-16',
                'activities' => [
                    ['activity' => 'Mencoba mengisi masa depan'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('logbooks', 0);
    }

    public function test_logbook_for_yesterday_is_still_editable(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-14',
                'activities' => [
                    ['activity' => 'Mengisi logbook kemarin'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('2026-06-14', Logbook::firstOrFail()->date->toDateString());
    }

    public function test_logbook_older_than_the_grace_period_is_locked(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-13',
                'activities' => [
                    ['activity' => 'Mencoba mengisi logbook kedaluwarsa'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('logbooks', 0);
    }

    public function test_logbook_outside_the_internship_period_is_rejected(): void
    {
        $student = StudentProfile::factory()->active()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-10',
        ]);

        $this->travelTo(\Carbon\Carbon::create(2026, 6, 15, 8, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-14',
                'activities' => [
                    ['activity' => 'Di luar periode magang'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('logbooks', 0);
    }

    public function test_student_can_update_their_pending_logbook_activities_for_today(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $existing = Logbook::factory()
            ->for($student, 'student')
            ->withActivities([
                ['activity' => 'Kegiatan lama', 'result' => 'Hasil lama'],
            ])
            ->create([
                'date' => '2026-06-15',
                'status' => Logbook::STATUS_PENDING,
            ]);

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activities' => [
                    ['activity' => 'Kegiatan yang sudah diperbaiki', 'result' => 'Hasil baru'],
                    ['activity' => 'Kegiatan tambahan', 'result' => 'Hasil tambahan'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('logbooks', 1);
        $this->assertDatabaseCount('logbook_activities', 2);
        $this->assertDatabaseMissing('logbook_activities', ['activity' => 'Kegiatan lama']);

        $existing->refresh();
        $this->assertSame(Logbook::STATUS_PENDING, $existing->status);
        $this->assertSame('Kegiatan yang sudah diperbaiki', $existing->activities[0]->activity);
        $this->assertSame('Hasil baru', $existing->activities[0]->result);
        $this->assertSame('Kegiatan tambahan', $existing->activities[1]->activity);
        $this->assertSame('Hasil tambahan', $existing->activities[1]->result);
    }

    public function test_approved_logbook_cannot_be_changed(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $approved = Logbook::factory()
            ->for($student, 'student')
            ->withActivities([
                ['activity' => 'Kegiatan yang sudah disetujui'],
            ])
            ->approved()
            ->create([
                'date' => '2026-06-15',
            ]);

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activities' => [
                    ['activity' => 'Usaha mengubah'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $approved->refresh();
        $this->assertSame('Kegiatan yang sudah disetujui', $approved->activities[0]->activity);
    }

    public function test_logbook_detail_returns_the_students_own_entry_with_editability_flags(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $other = StudentProfile::factory()->active()->create();

        $logbook = Logbook::factory()
            ->for($student, 'student')
            ->withActivities([
                ['activity' => 'Kegiatan pertama', 'result' => 'Hasil pertama'],
                ['activity' => 'Kegiatan kedua', 'result' => 'Hasil kedua'],
            ])
            ->create([
                'date' => '2026-06-15',
                'status' => Logbook::STATUS_PENDING,
            ]);
        Logbook::factory()->for($other, 'student')->create(['date' => '2026-06-14']);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=2026-06-15')
            ->assertOk()
            ->assertJsonPath('exists', true)
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('logbook.id', $logbook->id)
            ->assertJsonPath('logbook.activities.0.activity', 'Kegiatan pertama')
            ->assertJsonPath('logbook.activities.0.result', 'Hasil pertama')
            ->assertJsonPath('logbook.activities.1.activity', 'Kegiatan kedua')
            ->assertJsonPath('logbook.activities.1.result', 'Hasil kedua');

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=2026-06-14')
            ->assertOk()
            ->assertJsonPath('exists', false)
            ->assertJsonPath('can_edit', true);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=2026-06-16')
            ->assertOk()
            ->assertJsonPath('exists', false)
            ->assertJsonPath('is_future', true)
            ->assertJsonPath('can_edit', false);
    }

    public function test_approved_logbook_detail_is_not_editable(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Logbook::factory()->for($student, 'student')->approved()->create([
            'date' => '2026-06-15',
        ]);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=2026-06-15')
            ->assertOk()
            ->assertJsonPath('exists', true)
            ->assertJsonPath('can_edit', false)
            ->assertJsonPath('lock_reason', 'Logbook sudah disetujui dan tidak dapat diubah lagi.');
    }

    public function test_logbook_detail_rejects_an_invalid_date(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=bukan-tanggal')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');
    }

    public function test_monthly_logbook_status_only_includes_the_students_own_entries(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $other = StudentProfile::factory()->active()->create();

        Logbook::factory()->for($student, 'student')->create(['date' => '2026-06-10']);
        Logbook::factory()->for($student, 'student')->approved()->create(['date' => '2026-06-11']);
        Logbook::factory()->for($student, 'student')->create(['date' => '2026-05-10']);
        Logbook::factory()->for($other, 'student')->create(['date' => '2026-06-10']);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/bulan?bulan=6&tahun=2026')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['date' => '2026-06-10', 'status' => 'pending'])
            ->assertJsonFragment(['date' => '2026-06-11', 'status' => 'approved']);
    }

    public function test_supervisor_can_approve_a_pending_logbook(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $logbook = Logbook::factory()->create();

        $this->actingAs($pegawai)
            ->post("/pegawai/logbook/{$logbook->id}/approve")
            ->assertSessionHas('success');

        $logbook->refresh();
        $this->assertSame(Logbook::STATUS_APPROVED, $logbook->status);
        $this->assertSame($pegawai->id, $logbook->reviewed_by);
        $this->assertNotNull($logbook->reviewed_at);
    }

    public function test_supervisor_rejecting_a_logbook_requires_a_reason(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $logbook = Logbook::factory()->create();

        $this->actingAs($pegawai)
            ->post("/pegawai/logbook/{$logbook->id}/reject", [])
            ->assertSessionHasErrors('review_note');

        $this->assertSame(Logbook::STATUS_PENDING, $logbook->fresh()->status);
    }

    public function test_supervisor_can_reject_a_logbook_with_a_review_note(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $logbook = Logbook::factory()->create();

        $this->actingAs($pegawai)
            ->post("/pegawai/logbook/{$logbook->id}/reject", [
                'review_note' => '  Uraian kegiatan kurang rinci.  ',
            ])
            ->assertSessionHas('success');

        $logbook->refresh();
        $this->assertSame(Logbook::STATUS_REJECTED, $logbook->status);
        $this->assertSame('Uraian kegiatan kurang rinci.', $logbook->review_note);
        $this->assertSame($pegawai->id, $logbook->reviewed_by);
    }

    public function test_supervisor_logbook_list_shows_all_activities_for_a_day(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $student = StudentProfile::factory()->active()->create([
            'division_id' => $employee->division_id,
            'full_name' => 'Siswa Logbook',
        ]);
        Logbook::factory()
            ->for($student, 'student')
            ->withActivities([
                ['activity' => 'Kegiatan pertama', 'result' => 'Hasil pertama'],
                ['activity' => 'Kegiatan kedua', 'result' => 'Hasil kedua'],
            ])
            ->create(['date' => '2026-06-15']);

        $this->actingAs($employee->user)
            ->get('/pegawai/rekap-absensi?tab=logbook&dari=2026-06-15&ke=2026-06-15')
            ->assertOk()
            ->assertSee('Kegiatan pertama')
            ->assertSee('Kegiatan kedua')
            ->assertSee('Hasil kedua');
    }

    public function test_student_can_export_their_monthly_logbook(): void
    {
        $student = StudentProfile::factory()->active()->create(['full_name' => 'Budi Santoso']);
        Logbook::factory()
            ->for($student, 'student')
            ->withActivities([
                ['activity' => 'Kegiatan ekspor logbook', 'result' => 'Hasil ekspor logbook'],
                ['activity' => 'Kegiatan ekspor kedua', 'result' => 'Hasil ekspor kedua'],
            ])
            ->create([
                'date' => '2026-06-10',
            ]);

        $this->actingAs($student->user)
            ->get('/siswa/logbook/export?bulan=6&tahun=2026')
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Kegiatan ekspor logbook')
            ->assertSee('Hasil ekspor logbook')
            ->assertSee('Kegiatan ekspor kedua')
            ->assertSee('Hasil ekspor kedua');
    }

    public function test_supervisor_can_export_a_students_monthly_logbook(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = StudentProfile::factory()->active()->create(['full_name' => 'Siti Aminah']);
        Logbook::factory()
            ->for($student, 'student')
            ->withActivities([
                ['activity' => 'Kegiatan ekspor oleh pegawai'],
            ])
            ->create([
                'date' => '2026-06-10',
            ]);

        $this->actingAs($pegawai)
            ->get("/pegawai/siswa/{$student->id}/logbook/export?bulan=6&tahun=2026")
            ->assertOk()
            ->assertSee('Siti Aminah')
            ->assertSee('Kegiatan ekspor oleh pegawai');
    }

    public function test_student_attendance_page_renders_multi_activity_logbook_form(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->get('/siswa/absen?tab=logbook')
            ->assertOk()
            ->assertSee('id="logbookActivitiesContainer"', false)
            ->assertSee('id="logbookActivityRowTemplate"', false);
    }

    public function test_student_completion_page_lists_logbook_activities(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Logbook::factory()
            ->for($student, 'student')
            ->withActivities([
                ['activity' => 'Kegiatan pertama', 'result' => 'Hasil pertama'],
                ['activity' => 'Kegiatan kedua', 'result' => 'Hasil kedua'],
            ])
            ->create(['date' => '2026-06-10']);

        $this->actingAs($student->user)
            ->get('/siswa/penyelesaian')
            ->assertOk()
            ->assertSee('Kegiatan pertama')
            ->assertSee('Kegiatan kedua')
            ->assertSee('Hasil kedua');
    }

    public function test_logbook_page_redirects_to_the_attendance_logbook_tab(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->get('/siswa/logbook?date=2026-06-14')
            ->assertRedirect(route('siswa.absen.form', ['tab' => 'logbook', 'date' => '2026-06-14']));
    }
}
