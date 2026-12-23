<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class LoadTestSeeder extends Seeder
{
    private const DEFAULT_PASSWORD = 'password';

    public function run(): void
    {
        $studentCount = $this->envInt('LOAD_TEST_STUDENTS', 1500);
        $historyDays = $this->envInt('LOAD_TEST_HISTORY_DAYS', 20);
        $pegawaiCount = $this->envInt('LOAD_TEST_PEGAWAI', 5);
        $adminCount = $this->envInt('LOAD_TEST_ADMINS', 3);
        $confirmed = filter_var(
            env('LOAD_TEST_SEED_CONFIRM', getenv('LOAD_TEST_SEED_CONFIRM') ?: false),
            FILTER_VALIDATE_BOOLEAN
        );

        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        $host = (string) config("database.connections.{$connection}.host");

        $needsConfirm = app()->environment('production') || preg_match('/prod/i', $database) === 1;
        if ($needsConfirm && ! $confirmed) {
            throw new RuntimeException(
                "Refusing to seed load-test data into {$connection}://{$host}/{$database}. ".
                'Confirm this is a staging or test database, then set LOAD_TEST_SEED_CONFIRM=true.'
            );
        }

        $this->line("Load test seed target: connection={$connection} host={$host} database={$database}");
        $this->line(
            "Students={$studentCount}, historyDays={$historyDays}, pegawai={$pegawaiCount}, admins={$adminCount}"
        );

        $now = now();
        $nowString = $now->toDateTimeString();
        $today = Carbon::today();
        $passwordHash = Hash::make(self::DEFAULT_PASSWORD);

        $this->seedSettings($nowString);
        $buildingId = $this->seedBuilding($nowString);
        $this->seedLeaveTypes($nowString);
        $divisionIds = $this->seedDivisions($studentCount, $nowString);

        $pegawaiUsers = [];
        for ($i = 1; $i <= $pegawaiCount; $i++) {
            $pegawaiUsers[] = [
                'username' => "pegawai{$i}",
                'email' => "pegawai{$i}@test.com",
                'role' => 'pegawai',
                'index' => $i,
            ];
        }

        $adminUsers = [];
        for ($i = 1; $i <= $adminCount; $i++) {
            $adminUsers[] = [
                'username' => "admin{$i}",
                'email' => "admin{$i}@test.com",
                'role' => 'admin',
                'index' => $i,
            ];
        }

        $studentUsers = [];
        for ($i = 1; $i <= $studentCount; $i++) {
            $studentUsers[] = [
                'username' => "student{$i}",
                'email' => "student{$i}@test.com",
                'role' => 'siswa',
                'index' => $i,
            ];
        }

        $allUsers = array_merge($pegawaiUsers, $adminUsers, $studentUsers);
        $userIds = $this->seedUsers($allUsers, $passwordHash, $nowString);

        $this->seedEmployeeProfiles($pegawaiUsers, $userIds, $buildingId, $divisionIds, $nowString);
        $this->seedStudentProfiles(
            $studentUsers,
            $userIds,
            $buildingId,
            $divisionIds,
            $today,
            $studentCount,
            $nowString
        );

        $studentProfiles = $this->resolveStudentProfiles($studentUsers, $userIds);
        $reviewerId = $userIds['pegawai1'] ?? null;
        $workdays = $this->recentWorkdays($today, $historyDays);

        $this->seedHistory(
            $studentProfiles,
            $workdays,
            $buildingId,
            $reviewerId,
            $nowString
        );

        $this->line('Seeded demo accounts (password: '.self::DEFAULT_PASSWORD.'):');
        $this->line("  students: student1..student{$studentCount} (studentN@test.com)");
        $this->line("  pegawai:  pegawai1..pegawai{$pegawaiCount} (pegawaiN@test.com)");
        $this->line("  admins:   admin1..admin{$adminCount} (adminN@test.com)");
        $this->line('Totals: users='.DB::table('users')->count()
            .', student_profiles='.DB::table('student_profiles')->count()
            .', attendances='.DB::table('attendances')->count()
            .', logbooks='.DB::table('logbooks')->count()
            .', logbook_activities='.DB::table('logbook_activities')->count());
    }

    private function envInt(string $key, int $default): int
    {
        $raw = env($key);
        if ($raw === null || $raw === '') {
            $raw = getenv($key);
        }

        $value = filter_var($raw, FILTER_VALIDATE_INT);

        return ($value !== false && $value > 0) ? (int) $value : $default;
    }

    private function line(string $message): void
    {
        if ($this->command) {
            $this->command->info($message);
        } else {
            fwrite(STDOUT, $message.PHP_EOL);
        }
    }

    private function seedSettings(string $now): void
    {
        $settings = [
            'jam_telat' => '08:16:00',
            'logbook_review_enabled' => '1',
        ];

        foreach ($settings as $key => $value) {
            $exists = DB::table('settings')->where('key', $key)->exists();
            if ($exists) {
                DB::table('settings')->where('key', $key)->update([
                    'value' => $value,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function seedBuilding(string $now): int
    {
        $existing = DB::table('buildings')->where('name', 'Load Test Building')->first();
        if ($existing) {
            DB::table('buildings')->where('id', $existing->id)->update([
                'latitude' => -7.94825900,
                'longitude' => 112.62884700,
                'radius_meter' => 100,
                'updated_at' => $now,
            ]);

            return (int) $existing->id;
        }

        return (int) DB::table('buildings')->insertGetId([
            'name' => 'Load Test Building',
            'latitude' => -7.94825900,
            'longitude' => 112.62884700,
            'radius_meter' => 100,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function seedLeaveTypes(string $now): void
    {
        foreach (['Sakit', 'Izin Kampus / Sekolah', 'Keperluan Mendesak'] as $name) {
            if (DB::table('leave_types')->where('name', $name)->doesntExist()) {
                DB::table('leave_types')->insert([
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function seedDivisions(int $studentCount, string $now): array
    {
        $names = [
            'IPDS (Integrasi Pengolahan dan Diseminasi Statistik)',
            'Statistik Sosial',
            'Statistik Produksi',
            'Statistik Distribusi',
            'Nerwilis (Neraca Wilayah dan Analisis Statistik)',
            'Tata Usaha / Umum',
        ];

        $quota = max(5, (int) ceil($studentCount / count($names)) + 10);
        $ids = [];

        foreach ($names as $name) {
            $id = DB::table('divisions')->where('name', $name)->value('id');
            if ($id) {
                $ids[] = (int) $id;

                continue;
            }

            $ids[] = (int) DB::table('divisions')->insertGetId([
                'name' => $name,
                'description' => 'Load test division',
                'quota' => $quota,
                'is_active' => DB::raw('true'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $ids;
    }

    private function seedUsers(array $users, string $passwordHash, string $now): array
    {
        $ids = [];

        foreach (array_chunk($users, 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $user) {
                $rows[] = [
                    'username' => $user['username'],
                    'email' => $user['email'],
                    'password' => $passwordHash,
                    'role' => $user['role'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('users')->upsert(
                $rows,
                ['username'],
                ['email', 'password', 'role', 'updated_at']
            );

            $usernames = array_column($chunk, 'username');
            $found = DB::table('users')->whereIn('username', $usernames)->pluck('id', 'username');
            foreach ($found as $username => $id) {
                $ids[$username] = (int) $id;
            }
        }

        return $ids;
    }

    private function seedEmployeeProfiles(
        array $pegawaiUsers,
        array $userIds,
        int $buildingId,
        array $divisionIds,
        string $now
    ): void {
        if (empty($pegawaiUsers)) {
            return;
        }

        $pegawaiUserIds = [];
        foreach ($pegawaiUsers as $spec) {
            if (isset($userIds[$spec['username']])) {
                $pegawaiUserIds[] = $userIds[$spec['username']];
            }
        }

        $existing = DB::table('employee_profiles')
            ->whereIn('user_id', $pegawaiUserIds)
            ->pluck('user_id')
            ->flip();

        $rows = [];
        foreach ($pegawaiUsers as $spec) {
            $userId = $userIds[$spec['username']] ?? null;
            if (! $userId || $existing->has($userId)) {
                continue;
            }

            $rows[] = [
                'user_id' => $userId,
                'full_name' => 'Load Test Pegawai '.$spec['index'],
                'building_id' => $buildingId,
                'division_id' => $divisionIds[($spec['index'] - 1) % count($divisionIds)],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('employee_profiles')->insert($chunk);
        }
    }

    private function seedStudentProfiles(
        array $studentUsers,
        array $userIds,
        int $buildingId,
        array $divisionIds,
        Carbon $today,
        int $studentCount,
        string $now
    ): void {
        $studentUserIds = [];
        foreach ($studentUsers as $spec) {
            if (isset($userIds[$spec['username']])) {
                $studentUserIds[] = $userIds[$spec['username']];
            }
        }

        $existing = [];
        foreach (array_chunk($studentUserIds, 1000) as $chunk) {
            $found = DB::table('student_profiles')->whereIn('user_id', $chunk)->pluck('id', 'user_id');
            foreach ($found as $userId => $profileId) {
                $existing[(int) $userId] = (int) $profileId;
            }
        }

        $rows = [];
        foreach ($studentUsers as $spec) {
            $userId = $userIds[$spec['username']] ?? null;
            if (! $userId) {
                continue;
            }

            [$startDate, $endDate] = $this->studentInternshipDates(
                $spec['index'],
                $studentCount,
                $today
            );

            if (isset($existing[$userId])) {
                DB::table('student_profiles')->where('id', $existing[$userId])->update([
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'updated_at' => $now,
                ]);

                continue;
            }

            $rows[] = [
                'user_id' => $userId,
                'full_name' => 'Load Test Student '.$spec['index'],
                'institution' => 'Load Test University',
                'major' => 'Informatics',
                'building_id' => $buildingId,
                'division_id' => $divisionIds[($spec['index'] - 1) % count($divisionIds)],
                'start_date' => $startDate,
                'end_date' => $endDate,
                'can_shortcut' => DB::raw('false'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('student_profiles')->insert($chunk);
        }
    }

    private function studentInternshipDates(int $index, int $studentCount, Carbon $today): array
    {
        $activeCount = max(1, (int) floor($studentCount * 0.8));

        if ($index <= $activeCount) {
            // Active periods overlap around today with different starts, ends, and lengths.
            $startOffset = 15 + (($index * 37) % 150);
            $endOffset = 7 + intdiv($index - 1, 150) * 7 + (($index * 13) % 7);

            return [
                $today->copy()->subDays($startOffset)->toDateString(),
                $today->copy()->addDays($endOffset)->toDateString(),
            ];
        }

        $remainingIndex = $index - $activeCount;
        $pairIndex = intdiv($remainingIndex - 1, 2);
        $dayOffset = 5 + (($pairIndex * 17) % 150);
        $duration = 30 + (($pairIndex * 23) % 90);

        if ($remainingIndex % 2 === 1) {
            // Finished internships do not overlap active or upcoming periods.
            $end = $today->copy()->subDays($dayOffset);
            $start = $end->copy()->subDays($duration);

            return [$start->toDateString(), $end->toDateString()];
        }

        // Upcoming internships do not overlap active or finished periods.
        $start = $today->copy()->addDays($dayOffset);
        $end = $start->copy()->addDays($duration);

        return [$start->toDateString(), $end->toDateString()];
    }

    private function resolveStudentProfiles(array $studentUsers, array $userIds): array
    {
        $profiles = [];

        foreach (array_chunk($studentUsers, 1000) as $chunk) {
            $userIdsChunk = [];
            foreach ($chunk as $spec) {
                if (isset($userIds[$spec['username']])) {
                    $userIdsChunk[] = $userIds[$spec['username']];
                }
            }
            if (empty($userIdsChunk)) {
                continue;
            }

            $found = DB::table('student_profiles')
                ->whereIn('user_id', $userIdsChunk)
                ->get(['id', 'user_id', 'start_date', 'end_date'])
                ->keyBy('user_id');

            foreach ($chunk as $spec) {
                $userId = $userIds[$spec['username']] ?? null;
                if ($userId && $found->has($userId)) {
                    $profiles[] = $found->get($userId);
                }
            }
        }

        return $profiles;
    }

    private function recentWorkdays(Carbon $today, int $count): array
    {
        $days = [];
        $cursor = $today->copy()->subDay();

        while (count($days) < $count) {
            if (! $cursor->isWeekend()) {
                $days[] = $cursor->toDateString();
            }
            $cursor->subDay();
        }

        return array_reverse($days);
    }

    private function seedHistory(
        array $studentProfiles,
        array $workdays,
        int $buildingId,
        ?int $reviewerId,
        string $now
    ): void {
        if (empty($studentProfiles) || empty($workdays)) {
            return;
        }

        $building = DB::table('buildings')->where('id', $buildingId)->first();
        $latitude = $building ? $building->latitude : -7.94825900;
        $longitude = $building ? $building->longitude : 112.62884700;

        foreach (array_chunk($studentProfiles, 100) as $profileChunk) {
            $attendanceRows = [];
            $logbookRows = [];

            foreach ($profileChunk as $profile) {
                $profileId = (int) $profile->id;
                $startDate = $profile->start_date ? substr((string) $profile->start_date, 0, 10) : null;
                $endDate = $profile->end_date ? substr((string) $profile->end_date, 0, 10) : null;

                foreach ($workdays as $dayIndex => $date) {
                    if (
                        ($startDate !== null && $date < $startDate) ||
                        ($endDate !== null && $date > $endDate)
                    ) {
                        continue;
                    }

                    if ((($profileId + $dayIndex) % 20) !== 0) {
                        $isLate = (($profileId + $dayIndex) % 17) === 0;
                        $attendanceRows[] = [
                            'student_id' => $profileId,
                            'date' => $date,
                            'check_in_time' => $isLate ? '08:24:00' : '07:58:00',
                            'punctuality_status' => $isLate ? 'Terlambat' : 'Tepat Waktu',
                            'check_out_time' => '16:30:00',
                            'work_type' => DB::raw('true'),
                            'attendance_status' => DB::raw('true'),
                            'check_in_photo' => null,
                            'check_in_latitude' => $latitude,
                            'check_in_longitude' => $longitude,
                            'check_out_photo' => null,
                            'is_permission' => DB::raw('false'),
                            'leave_type_id' => null,
                            'leave_description' => null,
                            'leave_file' => null,
                            'created_at' => $date.' 17:00:00',
                            'updated_at' => $now,
                        ];
                    }

                    if ((($profileId + $dayIndex) % 11) !== 0) {
                        $statusSlot = ($profileId + $dayIndex) % 10;
                        if ($statusSlot <= 6) {
                            $status = 'approved';
                            $reviewNote = null;
                        } elseif ($statusSlot <= 8) {
                            $status = 'pending';
                            $reviewNote = null;
                        } else {
                            $status = 'rejected';
                            $reviewNote = 'Load test review note: please add more detail.';
                        }

                        $reviewed = $status !== 'pending';
                        $logbookRows[] = [
                            'student_id' => $profileId,
                            'date' => $date,
                            'status' => $status,
                            'review_note' => $reviewNote,
                            'reviewed_by' => $reviewed ? $reviewerId : null,
                            'reviewed_at' => $reviewed ? $date.' 18:00:00' : null,
                            'created_at' => $date.' 16:45:00',
                            'updated_at' => $now,
                        ];
                    }
                }
            }

            foreach (array_chunk($attendanceRows, 500) as $chunk) {
                DB::table('attendances')->insertOrIgnore($chunk);
            }

            foreach (array_chunk($logbookRows, 500) as $chunk) {
                DB::table('logbooks')->insertOrIgnore($chunk);
            }

            $profileIds = collect($profileChunk)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if (! empty($profileIds) && ! empty($workdays)) {
                $logbookEntries = DB::table('logbooks')
                    ->whereIn('student_id', $profileIds)
                    ->whereIn('date', $workdays)
                    ->whereNotExists(function ($query) {
                        $query->select(DB::raw(1))
                            ->from('logbook_activities')
                            ->whereColumn('logbook_activities.logbook_id', 'logbooks.id');
                    })
                    ->get(['id', 'student_id', 'date']);

                $activityRows = [];
                foreach ($logbookEntries as $logbook) {
                    $date = substr((string) $logbook->date, 0, 10);
                    $activityRows[] = [
                        'logbook_id' => $logbook->id,
                        'activity' => "Load test activity for profile {$logbook->student_id} on {$date}: verified survey data and updated the daily recap.",
                        'result' => "Load test output for profile {$logbook->student_id} on {$date}.",
                        'sort_order' => 1,
                        'created_at' => $date.' 16:45:00',
                        'updated_at' => $now,
                    ];
                }

                foreach (array_chunk($activityRows, 500) as $chunk) {
                    DB::table('logbook_activities')->insert($chunk);
                }
            }
        }
    }
}
