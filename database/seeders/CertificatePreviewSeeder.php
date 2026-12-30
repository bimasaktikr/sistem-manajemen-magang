<?php

namespace Database\Seeders;

use App\Models\ApplicationMember;
use App\Models\Building;
use App\Models\Certificate;
use App\Models\Division;
use App\Models\EmployeeProfile;
use App\Models\InternshipApplication;
use App\Models\StudentMonthlyProgress;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CertificatePreviewSeeder extends Seeder
{
    /**
     * Seed dummy peserta magang yang sudah selesai untuk mengetes halaman & penerbitan sertifikat.
     */
    public function run(): void
    {
        $dbName = strtolower((string) config('database.connections.' . config('database.default') . '.database'));
        if (app()->environment('production') && !filter_var(env('CERT_PREVIEW_SEED_CONFIRM', false), FILTER_VALIDATE_BOOL)) {
            $this->command?->error('Dibatalkan: jalankan dengan CERT_PREVIEW_SEED_CONFIRM=true jika memang di lingkungan lokal/staging.');
            return;
        }
        if (str_contains($dbName, 'prod') && !filter_var(env('CERT_PREVIEW_SEED_CONFIRM', false), FILTER_VALIDATE_BOOL)) {
            $this->command?->error("Dibatalkan: nama database ({$dbName}) mengandung 'prod'.");
            return;
        }

        $division = Division::orderBy('name')->first();
        $building = Building::first();
        if (!$division || !$building) {
            $this->command?->error('Divisi atau gedung belum tersedia. Jalankan DatabaseSeeder terlebih dahulu.');
            return;
        }

        // Bersihkan dummy sebelumnya agar idempotent
        $existingIds = User::where('username', 'like', 'dummy_sertif_%')->pluck('id');
        if ($existingIds->isNotEmpty()) {
            $studentIds = StudentProfile::whereIn('user_id', $existingIds)->pluck('id');
            if ($studentIds->isNotEmpty()) {
                StudentMonthlyProgress::whereIn('student_id', $studentIds)->delete();
            }
            Certificate::whereIn('user_id', $existingIds)->delete();
            $appIds = InternshipApplication::whereIn('leader_user_id', $existingIds)->pluck('id');
            if ($appIds->isNotEmpty()) {
                ApplicationMember::whereIn('application_id', $appIds)->delete();
                InternshipApplication::whereIn('id', $appIds)->delete();
            }
            StudentProfile::whereIn('user_id', $existingIds)->delete();
            EmployeeProfile::whereIn('user_id', $existingIds)->delete();
            User::whereIn('id', $existingIds)->delete();
        }

        // 1. Pegawai dummy di divisi yang sama (untuk uji terbitkan / lihat sertifikat)
        $pegawaiUser = User::create([
            'username' => 'dummy_sertif_pegawai',
            'email' => 'dummy.sertif.pegawai@example.test',
            'password' => Hash::make('password'),
            'role' => 'pegawai',
        ]);
        EmployeeProfile::create([
            'user_id' => $pegawaiUser->id,
            'full_name' => 'Pembimbing Dummy BPS',
            'building_id' => $building->id,
            'division_id' => $division->id,
        ]);

        $startDate = '2026-08-03';
        $endDate = '2026-09-10';

        // 2. Peserta 1: Sudah selesai & sertifikat SUDAH terbit (bisa langsung buka /sertifikat/{id})
        $issuedUser = User::create([
            'username' => 'dummy_sertif_terbit',
            'email' => 'dummy.sertif.terbit@example.test',
            'password' => Hash::make('password'),
            'role' => 'calon_peserta',
        ]);
        $issuedApp = InternshipApplication::create([
            'leader_user_id' => $issuedUser->id,
            'division_id' => $division->id,
            'type' => 'individu',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => 'completed',
            'approved_by' => $pegawaiUser->id,
            'approved_at' => now(),
        ]);
        ApplicationMember::create([
            'application_id' => $issuedApp->id,
            'user_id' => $issuedUser->id,
            'full_name' => 'Zena Agustania',
            'institution' => 'Universitas Merdeka Malang',
            'major' => 'Statistika',
            'phone' => '081234567801',
            'cv_path' => 'cv/dummy-preview.pdf',
            'is_leader' => true,
        ]);
        $issuedStudent = StudentProfile::create([
            'user_id' => $issuedUser->id,
            'full_name' => 'Zena Agustania',
            'institution' => 'Universitas Merdeka Malang',
            'major' => 'Statistika',
            'building_id' => $building->id,
            'division_id' => $division->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
        foreach ([8, 9] as $month) {
            StudentMonthlyProgress::create([
                'student_id' => $issuedStudent->id,
                'year' => 2026,
                'month' => $month,
                'file_path' => "progress/{$issuedStudent->id}/dummy-2026-0{$month}.pdf",
                'file_name' => "Logbook_2026_0{$month}.pdf",
                'file_size' => 102400,
                'status' => StudentMonthlyProgress::STATUS_APPROVED,
                'reviewed_by' => $pegawaiUser->id,
                'reviewed_at' => now(),
            ]);
        }
        $certificate = Certificate::create([
            'user_id' => $issuedUser->id,
            'student_id' => $issuedStudent->id,
            'application_id' => $issuedApp->id,
            'division_id' => $division->id,
            'certificate_number' => 'B-65.1/35730/HM.340/2026',
            'student_name' => 'Zena Agustania',
            'institution' => 'Universitas Merdeka Malang',
            'division_name' => $division->nama_divisi,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'issue_date' => $endDate,
            'predicate' => 'Sangat Baik',
            'issued_by' => $pegawaiUser->id,
            'signer_name' => 'UMAR SJAIFUDIN, M.Si.',
            'signer_position' => 'Kepala Badan Pusat Statistik Kota Malang',
            'status' => 'issued',
        ]);

        // 3. Peserta 2: Sudah selesai & progres lengkap (ACC), siap diterbitkan sertifikatnya oleh pegawai
        $readyUser = User::create([
            'username' => 'dummy_sertif_siap',
            'email' => 'dummy.sertif.siap@example.test',
            'password' => Hash::make('password'),
            'role' => 'siswa',
        ]);
        $readyApp = InternshipApplication::create([
            'leader_user_id' => $readyUser->id,
            'division_id' => $division->id,
            'type' => 'individu',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => 'approved',
            'approved_by' => $pegawaiUser->id,
            'approved_at' => now(),
        ]);
        ApplicationMember::create([
            'application_id' => $readyApp->id,
            'user_id' => $readyUser->id,
            'full_name' => "Adhana Milyya Ni'Mah",
            'institution' => 'Universitas Merdeka Malang',
            'major' => 'Statistika',
            'phone' => '081234567802',
            'cv_path' => 'cv/dummy-preview.pdf',
            'is_leader' => true,
        ]);
        $readyStudent = StudentProfile::create([
            'user_id' => $readyUser->id,
            'full_name' => "Adhana Milyya Ni'Mah",
            'institution' => 'Universitas Merdeka Malang',
            'major' => 'Statistika',
            'building_id' => $building->id,
            'division_id' => $division->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
        foreach ([8, 9] as $month) {
            StudentMonthlyProgress::create([
                'student_id' => $readyStudent->id,
                'year' => 2026,
                'month' => $month,
                'file_path' => "progress/{$readyStudent->id}/dummy-2026-0{$month}.pdf",
                'file_name' => "Logbook_2026_0{$month}.pdf",
                'file_size' => 102400,
                'status' => StudentMonthlyProgress::STATUS_APPROVED,
                'reviewed_by' => $pegawaiUser->id,
                'reviewed_at' => now(),
            ]);
        }

        $this->command?->info('=== Dummy Sertifikat Berhasil Dibuat ===');
        $this->command?->info("Divisi               : {$division->nama_divisi}");
        $this->command?->info("1) Sudah Terbit      : username = dummy_sertif_terbit | password = password");
        $this->command?->info("   Link Sertifikat   : /sertifikat/{$certificate->id}");
        $this->command?->info("2) Siap Diterbitkan  : username = dummy_sertif_siap | password = password");
        $this->command?->info("3) Pegawai Divisi    : username = dummy_sertif_pegawai | password = password");
    }
}
