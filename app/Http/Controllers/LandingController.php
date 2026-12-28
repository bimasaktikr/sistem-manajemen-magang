<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Division;
use App\Models\Building;
use App\Models\Divisi;
use App\Models\Gedung;
use App\Models\User;
use App\Models\ApplicationMember;

class LandingController extends Controller
{
    /**
     * Tampilkan Halaman Awal / Landing Page Portal Magang BPS Kota Malang
     */
    public function index()
    {
        if (Auth::check()) {
            $dashboardUrl = match (Auth::user()->role) {
                'admin' => route('admin.dashboard'),
                'pegawai' => route('pegawai.absensi.rekap'),
                'siswa' => route('siswa.absen.form'),
                'calon_peserta' => route('pendaftaran.index'),
                default => null,
            };

            if ($dashboardUrl) {
                return redirect()->to($dashboardUrl);
            }
        }

        $divisis = Division::where('is_active', true)->orderBy('name')->get();
        $gedung = Building::first();
        $totalSiswaSelesai = User::where('role', 'calon_peserta')->whereHas('studentProfile')->count();
        $totalSiswaAktif = User::where('role', 'siswa')->count();

        $statistikPendaftaran = ApplicationMember::query()
            ->join('internship_applications', 'application_members.application_id', '=', 'internship_applications.id')
            ->where('internship_applications.status', '!=', 'cancelled')
            ->selectRaw("
                COUNT(*) as total_pendaftar,
                SUM(CASE WHEN internship_applications.status IN ('approved', 'completed', 'resignation_requested', 'resigned', 'terminated') THEN 1 ELSE 0 END) as total_diterima,
                SUM(CASE WHEN internship_applications.status = 'rejected' THEN 1 ELSE 0 END) as total_ditolak
            ")
            ->first();

        $totalPendaftar = (int) ($statistikPendaftaran->total_pendaftar ?? 0);
        $totalDiterima = (int) ($statistikPendaftaran->total_diterima ?? 0);
        $totalDitolak = (int) ($statistikPendaftaran->total_ditolak ?? 0);
        $dashboardUrl = null;

        return view('landing', compact(
            'divisis',
            'gedung',
            'totalSiswaSelesai',
            'totalSiswaAktif',
            'totalPendaftar',
            'totalDiterima',
            'totalDitolak',
            'dashboardUrl'
        ));
    }
}
