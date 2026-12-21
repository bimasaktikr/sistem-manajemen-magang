<?php

namespace Tests\Feature\Attendance;

use App\Models\Attendance;
use App\Models\LeaveType;
use App\Models\Logbook;
use App\Models\Setting;
use App\Models\StudentProfile;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private const BUILDING_LAT = -7.983908;

    private const BUILDING_LNG = 112.621391;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::create(['key' => 'jam_telat', 'value' => '08:16:00']);
    }

    private function checkInPayload(array $overrides = []): array
    {
        return array_merge([
            'latitude' => self::BUILDING_LAT,
            'longitude' => self::BUILDING_LNG,
            'foto' => $this->fakeAttendancePhoto(),
        ], $overrides);
    }

    public function test_student_can_check_in_inside_the_building_radius(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->travelTo(Carbon::create(2026, 6, 15, 8, 15, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-masuk', $this->checkInPayload())
            ->assertRedirect(route('siswa.absen.form'))
            ->assertSessionHas('success');

        $attendance = Attendance::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('2026-06-15', $attendance->date->toDateString());
        $this->assertSame('08:15:00', $attendance->check_in_time);
        $this->assertSame('Tepat Waktu', $attendance->punctuality_status);
        $this->assertTrue($attendance->attendance_status);
        $this->assertTrue($attendance->work_type);
        $this->assertNotNull($attendance->check_in_photo);
        Storage::disk('public')->assertExists('absen/'.$attendance->check_in_photo);
    }

    public function test_check_in_at_the_late_boundary_minute_is_still_on_time(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->travelTo(Carbon::create(2026, 6, 15, 8, 16, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-masuk', $this->checkInPayload())
            ->assertSessionHas('success');

        $this->assertSame('Tepat Waktu', Attendance::firstOrFail()->punctuality_status);
    }

    public function test_check_in_one_second_after_the_boundary_is_late(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->travelTo(Carbon::create(2026, 6, 15, 8, 16, 1, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-masuk', $this->checkInPayload())
            ->assertSessionHas('success');

        $attendance = Attendance::firstOrFail();
        $this->assertSame('Terlambat', $attendance->punctuality_status);
        $this->assertSame('08:16:01', $attendance->check_in_time);
    }

    public function test_check_in_outside_the_radius_without_wfh_is_rejected(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-masuk', $this->checkInPayload([
                'latitude' => self::BUILDING_LAT + 0.05,
                'longitude' => self::BUILDING_LNG + 0.05,
            ]))
            ->assertRedirect('/siswa/absen')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_check_in_outside_the_radius_is_allowed_during_a_wfh_period(): void
    {
        $student = StudentProfile::factory()
            ->active()
            ->wfhOn('2026-06-15', '2026-06-15')
            ->create();

        $this->actingAs($student->user)
            ->post('/siswa/absen-masuk', $this->checkInPayload([
                'latitude' => self::BUILDING_LAT + 0.05,
                'longitude' => self::BUILDING_LNG + 0.05,
            ]))
            ->assertSessionHas('success');

        $attendance = Attendance::firstOrFail();
        $this->assertFalse($attendance->work_type);
        $this->assertTrue($attendance->attendance_status);
    }

    public function test_check_in_before_the_internship_starts_is_rejected(): void
    {
        $student = StudentProfile::factory()->upcoming()->create();

        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-masuk', $this->checkInPayload())
            ->assertSessionHas('error');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_check_in_after_the_internship_ended_is_rejected(): void
    {
        $student = StudentProfile::factory()->expired()->create();

        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-masuk', $this->checkInPayload())
            ->assertSessionHas('error');

        $this->assertDatabaseCount('attendances', 0);
    }

    /**
     * @dataProvider invalidCheckInPayloads
     */
    public function test_check_in_requires_location_and_photo(array $payload, string $field): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-masuk', $payload)
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('attendances', 0);
    }

    public static function invalidCheckInPayloads(): array
    {
        return [
            'missing latitude' => [['longitude' => 112.621391, 'foto' => 'x'], 'latitude'],
            'missing longitude' => [['latitude' => -7.983908, 'foto' => 'x'], 'longitude'],
            'missing photo' => [['latitude' => -7.983908, 'longitude' => 112.621391], 'foto'],
            'non numeric latitude' => [['latitude' => 'abc', 'longitude' => 112.621391, 'foto' => 'x'], 'latitude'],
        ];
    }

    public function test_check_in_with_a_corrupt_photo_is_rejected(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-masuk', $this->checkInPayload(['foto' => 'bukan-gambar']))
            ->assertSessionHasErrors('foto');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_a_second_check_in_on_the_same_day_is_rejected_and_keeps_the_first_record(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->travelTo(Carbon::create(2026, 6, 15, 8, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($student->user)
            ->post('/siswa/absen-masuk', $this->checkInPayload())
            ->assertRedirect(route('siswa.absen.form'))
            ->assertSessionHas('success');

        $this->travelTo(Carbon::create(2026, 6, 15, 8, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-masuk', $this->checkInPayload())
            ->assertRedirect('/siswa/absen')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('attendances', 1);
        $attendance = Attendance::firstOrFail();
        $this->assertSame('08:00:00', $attendance->check_in_time);
        $this->assertSame('Tepat Waktu', $attendance->punctuality_status);
        $this->assertDatabaseHas('log_activities', [
            'action' => 'Absen Masuk Gagal (Sudah Presensi Hari Ini)',
            'status' => 'gagal',
        ]);
    }

    public function test_check_in_is_rejected_after_a_permission_leave_request(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $leaveType = LeaveType::factory()->create();
        $attendance = Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => null,
            'is_permission' => true,
            'leave_type_id' => $leaveType->id,
            'attendance_status' => false,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 8, 15, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-masuk', $this->checkInPayload())
            ->assertRedirect('/siswa/absen')
            ->assertSessionHas('error');

        $this->assertDatabaseCount('attendances', 1);
        $attendance->refresh();
        $this->assertNull($attendance->check_in_time);
        $this->assertTrue($attendance->is_permission);
        $this->assertSame($leaveType->id, $attendance->leave_type_id);
        $this->assertFalse($attendance->attendance_status);
    }

    public function test_student_can_check_out_after_checking_in(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:00:00',
            'check_out_time' => null,
        ]);
        Logbook::factory()->for($student, 'student')->onDate('2026-06-15')->create();

        $this->travelTo(Carbon::create(2026, 6, 15, 16, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-keluar', $this->checkInPayload())
            ->assertRedirect(route('siswa.absen.form'))
            ->assertSessionHas('success');

        $attendance = Attendance::firstOrFail();
        $this->assertSame('16:05:00', $attendance->check_out_time);
        $this->assertNotNull($attendance->check_out_photo);
        Storage::disk('public')->assertExists('absen/'.$attendance->check_out_photo);
    }

    public function test_check_out_is_rejected_without_a_logbook_for_today(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:00:00',
            'check_out_time' => null,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 16, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-keluar', $this->checkInPayload())
            ->assertRedirect(route('siswa.absen.form', ['tab' => 'logbook', 'date' => '2026-06-15']))
            ->assertSessionHas('error');

        $attendance = Attendance::firstOrFail();
        $this->assertNull($attendance->check_out_time);
        $this->assertNull($attendance->check_out_photo);
        $this->assertDatabaseHas('log_activities', [
            'action' => 'Absen Keluar Gagal (Logbook Belum Diisi)',
            'status' => 'gagal',
        ]);
    }

    public function test_check_out_is_rejected_when_todays_logbook_has_no_activities(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:00:00',
            'check_out_time' => null,
        ]);
        $logbook = Logbook::factory()->for($student, 'student')->onDate('2026-06-15')->create();
        $logbook->activities()->delete();

        $this->travelTo(Carbon::create(2026, 6, 15, 16, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-keluar', $this->checkInPayload())
            ->assertRedirect(route('siswa.absen.form', ['tab' => 'logbook', 'date' => '2026-06-15']))
            ->assertSessionHas('error');

        $this->assertNull(Attendance::firstOrFail()->check_out_time);
    }

    public function test_check_out_is_rejected_when_only_yesterdays_logbook_exists(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:00:00',
            'check_out_time' => null,
        ]);
        Logbook::factory()->for($student, 'student')->onDate('2026-06-14')->create();

        $this->travelTo(Carbon::create(2026, 6, 15, 16, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-keluar', $this->checkInPayload())
            ->assertRedirect(route('siswa.absen.form', ['tab' => 'logbook', 'date' => '2026-06-15']))
            ->assertSessionHas('error');

        $this->assertNull(Attendance::firstOrFail()->check_out_time);
    }

    public function test_check_out_is_allowed_with_a_rejected_logbook_that_has_activities(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:00:00',
            'check_out_time' => null,
        ]);
        Logbook::factory()->for($student, 'student')->onDate('2026-06-15')->rejected()->create();

        $this->travelTo(Carbon::create(2026, 6, 15, 16, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-keluar', $this->checkInPayload())
            ->assertRedirect(route('siswa.absen.form'))
            ->assertSessionHas('success');

        $this->assertSame('16:05:00', Attendance::firstOrFail()->check_out_time);
    }

    public function test_attendance_page_locks_checkout_when_today_logbook_is_missing(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:00:00',
            'check_out_time' => null,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 12, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->get('/siswa/absen')
            ->assertOk()
            ->assertSee('ABSEN PULANG TERKUNCI')
            ->assertSee('Isi logbook hari ini minimal 1 kegiatan untuk dapat absen pulang.');

        Logbook::factory()->for($student, 'student')->onDate('2026-06-15')->create();

        $this->actingAs($student->user)
            ->get('/siswa/absen')
            ->assertOk()
            ->assertDontSee('ABSEN PULANG TERKUNCI')
            ->assertSee('ABSEN PULANG');
    }

    public function test_check_out_without_a_check_in_is_rejected(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->post('/siswa/absen-keluar', $this->checkInPayload())
            ->assertRedirect(route('siswa.absen.form'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_second_check_out_is_rejected_and_keeps_the_first_time(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:00:00',
            'check_out_time' => '16:00:00',
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 17, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->post('/siswa/absen-keluar', $this->checkInPayload())
            ->assertSessionHas('error');

        $this->assertSame('16:00:00', Attendance::firstOrFail()->check_out_time);
    }

    public function test_student_can_request_permission_leave(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $leaveType = LeaveType::factory()->create(['name' => 'Sakit']);

        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-izin', [
                'jenis_izin_id' => $leaveType->id,
                'keperluan' => 'Demam, ada surat dokter',
            ])
            ->assertRedirect('/siswa/absen')
            ->assertSessionHas('success');

        $attendance = Attendance::firstOrFail();
        $this->assertTrue($attendance->is_permission);
        $this->assertFalse($attendance->attendance_status);
        $this->assertSame($leaveType->id, $attendance->leave_type_id);
        $this->assertSame('Demam, ada surat dokter', $attendance->leave_description);
    }

    public function test_permission_leave_can_include_a_supporting_file(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $leaveType = LeaveType::factory()->create();
        Storage::fake('public');

        $this->actingAs($student->user)
            ->post('/siswa/absen-izin', [
                'jenis_izin_id' => $leaveType->id,
                'keperluan' => 'Ada surat dokter',
                'file_izin' => UploadedFile::fake()->create('surat.pdf', 120, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        $attendance = Attendance::firstOrFail();
        $this->assertNotNull($attendance->leave_file);
        Storage::disk('public')->assertExists($attendance->leave_file);
    }

    public function test_permission_leave_is_rejected_after_checking_in(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $leaveType = LeaveType::factory()->create();
        $attendance = Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:00:00',
        ]);

        $this->actingAs($student->user)
            ->from('/siswa/absen')
            ->post('/siswa/absen-izin', [
                'jenis_izin_id' => $leaveType->id,
                'keperluan' => 'Terlambat mengajukan',
            ])
            ->assertSessionHas('error');

        $attendance->refresh();
        $this->assertFalse($attendance->is_permission);
        $this->assertTrue($attendance->attendance_status);
        $this->assertSame('08:00:00', $attendance->check_in_time);
    }

    public function test_permission_leave_requires_a_valid_leave_type(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->post('/siswa/absen-izin', [
                'jenis_izin_id' => 999,
                'keperluan' => 'Izin',
            ])
            ->assertSessionHasErrors('jenis_izin_id');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_attendance_history_returns_only_the_students_own_records_for_the_month(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $other = StudentProfile::factory()->active()->create();

        $own = Attendance::factory()->for($student, 'student')->onDate('2026-06-15')->create();
        Attendance::factory()->for($student, 'student')->onDate('2026-05-31')->create();
        Attendance::factory()->for($other, 'student')->onDate('2026-06-15')->create();

        $response = $this->actingAs($student->user)
            ->getJson('/siswa/riwayat?bulan=6&tahun=2026')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $own->id);

        $this->assertNotNull($response->json('0.foto_masuk_url'));
    }

    public function test_attendance_history_requires_a_valid_month_and_year(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->getJson('/siswa/riwayat?bulan=13')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bulan', 'tahun']);
    }

    public function test_attendance_photo_route_serves_stored_photos_and_rejects_invalid_paths(): void
    {
        Storage::disk('public')->put('absen/2026-06/absen_masuk_1_123.jpg', 'jpeg-bytes');

        $this->get('/storage/absen/2026-06/absen_masuk_1_123.jpg')->assertOk();

        $this->get('/storage/absen/../../.env')->assertNotFound();
        $this->get('/storage/absen/2026-06/file.php')->assertNotFound();
    }
}
