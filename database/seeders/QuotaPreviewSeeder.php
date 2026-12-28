<?php

namespace Database\Seeders;

use App\Models\ApplicationMember;
use App\Models\Building;
use App\Models\Division;
use App\Models\InternshipApplication;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class QuotaPreviewSeeder extends Seeder
{
    /**
     * Seed dummy approved applications & active students so admin can preview:
     * - Today's quota occupancy (X/Y)
     * - Next leaving date
     * - Next incoming schedule + "+N peserta lainnya" dropdown
     */
    public function run(): void
    {
        $dbName = strtolower((string) config('database.connections.' . config('database.default') . '.database'));
        if (app()->environment('production') && !filter_var(env('QUOTA_PREVIEW_SEED_CONFIRM', false), FILTER_VALIDATE_BOOL)) {
            $this->command?->error('Dibatalkan: jangan jalankan QuotaPreviewSeeder di production tanpa QUOTA_PREVIEW_SEED_CONFIRM=true.');
            return;
        }
        if (str_contains($dbName, 'prod') && !filter_var(env('QUOTA_PREVIEW_SEED_CONFIRM', false), FILTER_VALIDATE_BOOL)) {
            $this->command?->error("Dibatalkan: nama database ({$dbName}) mengandung 'prod'.");
            return;
        }

        $divisions = Division::orderBy('name')->get();
        if ($divisions->isEmpty()) {
            $this->command?->error('Belum ada data divisi. Jalankan DatabaseSeeder terlebih dahulu.');
            return;
        }

        $building = Building::first();
        $admin = User::where('role', 'admin')->first();
        $today = now()->copy()->startOfDay();

        // Bersihkan dummy sebelumnya agar aman dijalankan berulang kali (idempotent)
        $existingDummyIds = User::where('username', 'like', 'dummy_kuota_%')->pluck('id');
        if ($existingDummyIds->isNotEmpty()) {
            $appIds = InternshipApplication::whereIn('leader_user_id', $existingDummyIds)->pluck('id');
            if ($appIds->isNotEmpty()) {
                ApplicationMember::whereIn('application_id', $appIds)->delete();
                InternshipApplication::whereIn('id', $appIds)->delete();
            }
            StudentProfile::whereIn('user_id', $existingDummyIds)->delete();
            User::whereIn('id', $existingDummyIds)->delete();
        }

        $counter = 1;
        $createDummyUser = function (string $fullName, string $role) use (&$counter): User {
            $idx = $counter++;
            return User::create([
                'username' => "dummy_kuota_{$idx}",
                'email' => "dummy.kuota.{$idx}@example.test",
                'password' => Hash::make('password'),
                'role' => $role,
            ]);
        };

        $createApprovedBatch = function (
            Division $division,
            string $startDate,
            string $endDate,
            array $names,
            bool $isActiveToday,
            ?string $groupName = null
        ) use ($createDummyUser, $building, $admin): void {
            $users = [];
            foreach ($names as $name) {
                $users[] = [
                    'name' => $name,
                    'user' => $createDummyUser($name, $isActiveToday ? 'siswa' : 'calon_peserta'),
                ];
            }

            $leader = $users[0]['user'];
            $isGroup = count($users) > 1;

            $app = InternshipApplication::create([
                'leader_user_id' => $leader->id,
                'division_id' => $division->id,
                'type' => $isGroup ? 'kelompok' : 'individu',
                'group_name' => $isGroup ? ($groupName ?: 'Kelompok Dummy') : null,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => 'approved',
                'approved_by' => $admin?->id,
                'approved_at' => now(),
            ]);

            foreach ($users as $i => $entry) {
                ApplicationMember::create([
                    'application_id' => $app->id,
                    'user_id' => $entry['user']->id,
                    'full_name' => $entry['name'],
                    'institution' => 'Universitas Contoh Malang',
                    'major' => 'Statistika',
                    'phone' => '081200000' . str_pad((string) $entry['user']->id, 3, '0', STR_PAD_LEFT),
                    'cv_path' => 'cv/dummy-preview.pdf',
                    'is_leader' => $i === 0,
                ]);

                if ($isActiveToday) {
                    StudentProfile::create([
                        'user_id' => $entry['user']->id,
                        'full_name' => $entry['name'],
                        'institution' => 'Universitas Contoh Malang',
                        'major' => 'Statistika',
                        'building_id' => $building?->id,
                        'division_id' => $division->id,
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ]);
                }
            }
        };

        // Divisi 1: 1 aktif hari ini + 3 terjadwal masuk + 2 terjadwal masuk batch berikutnya (dropdown +2 peserta lainnya)
        $div1 = $divisions->get(0);
        if ($div1) {
            $createApprovedBatch(
                $div1,
                $today->copy()->subDays(14)->toDateString(),
                $today->copy()->addDays(20)->toDateString(),
                ['Raka Pratama (Dummy)'],
                true
            );
            $createApprovedBatch(
                $div1,
                $today->copy()->addDays(20)->toDateString(),
                $today->copy()->addDays(80)->toDateString(),
                ['Nadia Putri (Dummy)', 'Bagas Saputra (Dummy)', 'Siti Rahma (Dummy)'],
                false,
                'Tim Data A (Dummy)'
            );
            $createApprovedBatch(
                $div1,
                $today->copy()->addDays(35)->toDateString(),
                $today->copy()->addDays(95)->toDateString(),
                ['Dimas Kurnia (Dummy)', 'Aulia Zahra (Dummy)'],
                false,
                'Tim Data B (Dummy)'
            );
        }

        // Divisi 2: 2 aktif hari ini dengan 2 tanggal selesai berbeda + 2 jadwal masuk berbeda (dropdown selesai & masuk)
        $div2 = $divisions->get(1);
        if ($div2) {
            $createApprovedBatch(
                $div2,
                $today->copy()->subDays(20)->toDateString(),
                $today->copy()->addDays(10)->toDateString(),
                ['Fajar Nugroho (Dummy)'],
                true
            );
            $createApprovedBatch(
                $div2,
                $today->copy()->subDays(10)->toDateString(),
                $today->copy()->addDays(25)->toDateString(),
                ['Lina Marlina (Dummy)'],
                true
            );
            $createApprovedBatch(
                $div2,
                $today->copy()->addDays(15)->toDateString(),
                $today->copy()->addDays(75)->toDateString(),
                ['Taufik Hidayat (Dummy)', 'Dewi Lestari (Dummy)'],
                false,
                'Tim Sosial A (Dummy)'
            );
            $createApprovedBatch(
                $div2,
                $today->copy()->addDays(40)->toDateString(),
                $today->copy()->addDays(100)->toDateString(),
                ['Rizky Ramadhan (Dummy)'],
                false
            );
        }

        // Divisi 3: 0 aktif hari ini + 2 terjadwal masuk mendatang (tanpa dropdown)
        $div3 = $divisions->get(2);
        if ($div3) {
            $createApprovedBatch(
                $div3,
                $today->copy()->addDays(12)->toDateString(),
                $today->copy()->addDays(72)->toDateString(),
                ['Hendra Wijaya (Dummy)', 'Putri Melati (Dummy)'],
                false,
                'Tim Produksi (Dummy)'
            );
        }

        $this->command?->info('Dummy data preview kuota berhasil dibuat (username: dummy_kuota_*).');
    }
}
