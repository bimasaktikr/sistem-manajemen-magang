<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\StudentProfile;
use App\Models\InternshipApplication;
use App\Models\User;
use App\Http\Controllers\StudentProgressController;
use App\Helpers\LogHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class CertificateController extends Controller
{
    /**
     * Terbitkan sertifikat magang untuk peserta dan selesaikan magang.
     */
    public function issue(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:student_profiles,id',
            'certificate_number' => 'required|string|max:100',
            'predicate' => 'required|string|max:50',
            'issue_date' => 'required|date',
            'signer_name' => 'required|string|max:150',
            'signer_position' => 'required|string|max:150',
            'notes' => 'nullable|string|max:1000',
        ], [
            'student_id.required' => 'Data peserta magang tidak valid.',
            'certificate_number.required' => 'Nomor sertifikat wajib diisi.',
            'predicate.required' => 'Predikat kelulusan wajib dipilih.',
            'issue_date.required' => 'Tanggal terbit sertifikat wajib diisi.',
            'signer_name.required' => 'Nama penandatangan sertifikat wajib diisi.',
            'signer_position.required' => 'Jabatan penandatangan wajib diisi.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput()->with('error', $validator->errors()->first());
        }

        $student = StudentProfile::with(['user', 'division', 'building'])->findOrFail($request->student_id);
        $user = $student->user;

        // Otorisasi divisi: pegawai hanya berhak menerbitkan sertifikat untuk peserta di divisinya sendiri
        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->divisi_id && (int) $student->division_id !== (int) $pegawaiProfile->divisi_id) {
                $divisionLabel = $pegawaiProfile->divisi->nama_divisi ?? 'Khusus';
                LogHelper::fail($request, 'Terbitkan Sertifikat Ditolak (Bukan Divisi Pegawai)', "Pegawai {$currentUser->username} mencoba menerbitkan sertifikat untuk siswa ID #{$student->id} di luar divisinya.");

                return back()->with('error', "Akses Ditolak: Anda bertugas pada Divisi {$divisionLabel} dan hanya berhak menerbitkan sertifikat untuk peserta di divisi tersebut.");
            }
        }

        // Cari permohonan magang terkait
        $application = null;
        if ($user) {
            $application = $user->activeApplication()
                ?: $user->ledApplications()->latest()->first()
                ?: $user->memberApplications()->latest()->first();
        }

        if ($application && in_array($application->status, ['resigned', 'terminated'])) {
            return back()->with('error', 'Peserta yang mengundurkan diri atau diberhentikan tidak dapat diberikan sertifikat magang.');
        }

        // Validasi periode: sertifikat hanya dapat diterbitkan pada atau setelah tanggal selesai magang
        $endDate = $student->end_date ?: $application?->end_date;
        if ($endDate && now()->startOfDay()->lt(Carbon::parse($endDate)->startOfDay())) {
            $endLabel = Carbon::parse($endDate)->translatedFormat('d F Y');

            return back()->with('error', "Sertifikat belum dapat diterbitkan karena periode magang peserta baru berakhir pada {$endLabel}.");
        }

        // Validasi: Berkas progres bulanan wajib lengkap dan disetujui seluruhnya sebelum menerbitkan sertifikat
        $progressData = app(StudentProgressController::class)->buildProgressListForStudent($student);
        $totalMonths = $progressData['total_months'] ?? 0;
        $totalApproved = $progressData['total_approved'] ?? 0;
        $isComplete = ($totalMonths > 0 && $totalApproved >= $totalMonths);

        if (!$isComplete) {
            return back()->with('error', "Sertifikat tidak dapat diterbitkan karena berkas logbook bulanan peserta belum lengkap ({$totalApproved} dari {$totalMonths} bulan disetujui). Seluruh berkas harus disetujui terlebih dahulu.");
        }

        $studentName = $request->input('student_name', $student->full_name);
        $institution = $request->input('institution', $student->institution ?: ($user?->participantProfile?->institution ?: '-'));
        $divisionName = $student->division?->nama_divisi ?? ($application?->division?->nama_divisi ?? 'BPS Kota Malang');

        $targetUserId = $user?->id ?? $student->user_id;
        $matchKey = $application
            ? ['user_id' => $targetUserId, 'application_id' => $application->id]
            : ['user_id' => $targetUserId, 'student_id' => $student->id];

        $certificate = Certificate::updateOrCreate(
            $matchKey,
            [
                'student_id' => $student->id,
                'application_id' => $application?->id,
                'division_id' => $student->division_id,
                'certificate_number' => trim($request->certificate_number),
                'student_name' => $studentName,
                'institution' => $institution,
                'division_name' => $divisionName,
                'start_date' => $student->start_date ?: $application?->start_date,
                'end_date' => $endDate,
                'issue_date' => $request->issue_date,
                'predicate' => $request->predicate,
                'issued_by' => Auth::user()?->id,
                'signer_name' => trim($request->signer_name),
                'signer_position' => trim($request->signer_position),
                'status' => 'issued',
                'notes' => $request->notes,
            ]
        );

        // Tandai permohonan magang sebagai completed hanya jika seluruh anggota (untuk kelompok) sudah menerima sertifikat
        if ($application) {
            $application->load('members');
            $memberUserIds = $application->members
                ->pluck('user_id')
                ->filter()
                ->unique()
                ->values();

            if ($memberUserIds->isEmpty() && $application->leader_user_id) {
                $memberUserIds = collect([$application->leader_user_id]);
            }

            $issuedMemberCount = $memberUserIds->isEmpty()
                ? 1
                : Certificate::where('application_id', $application->id)
                    ->whereIn('user_id', $memberUserIds)
                    ->distinct('user_id')
                    ->count('user_id');

            if ($issuedMemberCount >= $memberUserIds->count()) {
                $application->update([
                    'status' => 'completed',
                ]);
            }
        }

        // Kembalikan role user ke calon_peserta (alumni) agar diarahkan kembali ke akun pendaftaran / history
        if ($user && $user->role === 'siswa') {
            $user->update(['role' => 'calon_peserta']);
        }

        LogHelper::success(
            $request,
            'Terbitkan Sertifikat Magang',
            "Pengguna " . (Auth::user()->username ?? 'Pegawai') . " menerbitkan sertifikat No. {$certificate->certificate_number} untuk {$studentName}."
        );

        return back()->with('success', "Penyelesaian magang berhasil disetujui! Sertifikat No. {$certificate->certificate_number} telah resmi diterbitkan.");
    }

    /**
     * Tampilkan sertifikat melalui URL bersih /sertifikat (tanpa ID di URL).
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $certificate = null;

        $sessionCertId = $request->session()->get('active_certificate_id');
        if ($sessionCertId) {
            $candidate = Certificate::with(['user', 'student.division', 'application.division', 'issuer'])->find($sessionCertId);
            if ($candidate && $this->canViewCertificate($user, $candidate)) {
                $certificate = $candidate;
            }
        }

        if (!$certificate && $user) {
            $certificate = Certificate::with(['user', 'student.division', 'application.division', 'issuer'])
                ->where('user_id', $user->id)
                ->latest('id')
                ->first();
        }

        if (!$certificate) {
            abort(404, 'Sertifikat magang tidak ditemukan.');
        }

        return view('sertifikat.template', compact('certificate'));
    }

    /**
     * Pilih sertifikat tertentu ke session lalu arahkan ke URL bersih /sertifikat.
     */
    public function open(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'certificate_id' => 'required|integer|exists:certificates,id',
        ]);

        if ($validator->fails()) {
            abort(404, 'Sertifikat magang tidak ditemukan.');
        }

        $certificate = Certificate::findOrFail($request->input('certificate_id'));
        if (!$this->canViewCertificate(Auth::user(), $certificate)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat sertifikat ini.');
        }

        $request->session()->put('active_certificate_id', $certificate->id);

        return redirect()->route('sertifikat.index');
    }

    /**
     * Tampilkan template sertifikat berdasarkan ID (kompatibilitas & redirect ke /sertifikat).
     */
    public function show(Request $request, $id)
    {
        $certificate = Certificate::with(['user', 'student.division', 'application.division', 'issuer'])->findOrFail($id);

        if (!$this->canViewCertificate(Auth::user(), $certificate)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat sertifikat ini.');
        }

        $request->session()->put('active_certificate_id', $certificate->id);

        if ($request->boolean('redirect')) {
            return redirect()->route('sertifikat.index');
        }

        return view('sertifikat.template', compact('certificate'));
    }

    private function canViewCertificate(?User $user, Certificate $certificate): bool
    {
        if (!$user) {
            return false;
        }

        return in_array($user->role, ['admin', 'pegawai'], true) || (int) $user->id === (int) $certificate->user_id;
    }
}
