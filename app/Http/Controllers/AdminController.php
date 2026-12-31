<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\StudentProfile;
use App\Models\EmployeeProfile;
use App\Models\Building;
use App\Models\Division;
use App\Models\InternshipApplication;
use App\Models\ApplicationMember;
use App\Models\ParticipantProfile;
use App\Models\LeaveType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use App\Console\Commands\PruneOldBackups;
use App\Helpers\LogHelper;
use App\Models\Setting;
use Carbon\Carbon;   

class AdminController extends Controller
{
    public function index()
    {
        $siswaUsers = User::with('siswaProfile.gedung')->where('role', 'siswa')->get();
        $pegawaiUsers = User::with(['pegawaiProfile.gedung', 'pegawaiProfile.divisi'])->where('role', 'pegawai')->get();
        $adminUsers = User::where('role', 'admin')->get();
        $allUsers = User::with([
            'siswaProfile.gedung',
            'pegawaiProfile.gedung',
            'pegawaiProfile.divisi',
            'participantProfile',
        ])->latest()->get();
        $gedungs = Building::all();
        $jamTelat = Setting::where('key', 'jam_telat')->value('value') ?? '08:16';
        $allSiswas = StudentProfile::orderBy('full_name')->get();
        $jenisIzin = LeaveType::all();

        // Data Divisi & Pendaftaran Magang
        $divisis = Division::withCount(['pendaftarans' => function ($q) {
            $q->where('status', 'approved');
        }])->orderBy('name')->get();

        foreach ($divisis as $divisi) {
            $divisi->quota_summary = $divisi->getQuotaScheduleSummary();
        }

        $pendaftarans = InternshipApplication::with(['divisi', 'division', 'anggotas.user', 'members.user', 'ketua', 'leader'])
            ->latest()
            ->get();

        $pendingCount = InternshipApplication::where('status', 'pending')->count();

        $logbookReviewEnabled = Setting::where('key', 'logbook_review_enabled')->value('value');
        $logbookReviewEnabled = $logbookReviewEnabled === null || $logbookReviewEnabled === '1' || $logbookReviewEnabled === 'true';

        $pendaftaranDitutup = Setting::where('key', 'pendaftaran_ditutup')->value('value');
        $pendaftaranDitutup = $pendaftaranDitutup === '1' || $pendaftaranDitutup === 'true';

        $backupFrequency = Setting::where('key', 'db_backup_frequency')->value('value') ?? 'monthly';
        if (! in_array($backupFrequency, ['monthly', 'yearly'], true)) {
            $backupFrequency = 'monthly';
        }

        $backupConfig = [
            'enabled' => (Setting::where('key', 'db_backup_enabled')->value('value') ?? '1') !== '0',
            'frequency' => $backupFrequency,
            'month' => max(1, min(12, (int) (Setting::where('key', 'db_backup_month')->value('value') ?? 1))),
            'day' => max(1, min(28, (int) (Setting::where('key', 'db_backup_day')->value('value') ?? 1))),
            'time' => Setting::where('key', 'db_backup_time')->value('value') ?? '02:00',
            'max_files' => PruneOldBackups::configuredLimit(),
            'last_run_at' => Setting::where('key', 'db_backup_last_run_at')->value('value'),
            'last_status' => Setting::where('key', 'db_backup_last_status')->value('value'),
            'last_file' => Setting::where('key', 'db_backup_last_file')->value('value'),
        ];

        $backupFiles = $this->getBackupFiles();

        return view('admin.dashboard', compact(
            'siswaUsers', 'pegawaiUsers', 'allSiswas', 'adminUsers', 'allUsers',
            'gedungs', 'jamTelat', 'jenisIzin', 'divisis', 'pendaftarans', 'pendingCount',
            'logbookReviewEnabled', 'pendaftaranDitutup', 'backupConfig', 'backupFiles'
        ));
    }

    public function users()
    {
        $users = User::with(['siswaProfile', 'pegawaiProfile'])->get();
        return view('admin.users', compact('users'));
    }

    public function createUser()
    {
        $gedungs = Building::all();
        return view('admin.create-user', compact('gedungs'));
    }

    public function storeUser(Request $request)
    {
        // Support either direct 'nama_lengkap' / 'gedung_id' OR role-suffixed keys
        if (!$request->filled('nama_lengkap')) {
            if ($request->role === 'siswa' && $request->filled('nama_lengkap_siswa')) {
                $request->merge(['nama_lengkap' => $request->nama_lengkap_siswa]);
            } elseif ($request->role === 'pegawai' && $request->filled('nama_lengkap_pegawai')) {
                $request->merge(['nama_lengkap' => $request->nama_lengkap_pegawai]);
            }
        }
        if (!$request->filled('gedung_id')) {
            if ($request->role === 'siswa' && $request->filled('gedung_id_siswa')) {
                $request->merge(['gedung_id' => $request->gedung_id_siswa]);
            } elseif ($request->role === 'pegawai' && $request->filled('gedung_id_pegawai')) {
                $request->merge(['gedung_id' => $request->gedung_id_pegawai]);
            }
        }
        if (!$request->filled('divisi_id') && $request->filled('divisi_id_pegawai')) {
            $request->merge(['divisi_id' => $request->divisi_id_pegawai]);
        }

        $validator = Validator::make($request->all(), [
            'username' => 'required|string|max:255|unique:users',
            'password' => 'required|string|min:6',
            'role' => 'required|in:siswa,pegawai,admin',
            'nama_lengkap' => 'required_if:role,siswa,pegawai|nullable|string|max:255',
            'asal_pkl' => 'required_if:role,siswa|nullable|string|max:255',
            'jurusan' => 'nullable|string|max:255',
            'gedung_id' => 'required_if:role,siswa,pegawai|nullable|exists:buildings,id',
            'divisi_id' => 'required_if:role,pegawai|nullable|exists:divisions,id',
        ], [
            'nama_lengkap.required_if' => 'Nama lengkap wajib diisi untuk pengguna ini.',
            'asal_pkl.required_if' => 'Asal sekolah / instansi wajib diisi untuk siswa PKL.',
            'gedung_id.required_if' => 'Gedung penempatan wajib dipilih.',
            'gedung_id.exists' => 'Gedung yang dipilih tidak valid.',
            'divisi_id.required_if' => 'Divisi penugasan wajib dipilih untuk pegawai.',
            'divisi_id.exists' => 'Divisi yang dipilih tidak valid.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Tambah User (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $user = User::create([
            'username' => $request->username,
            'password' => Hash::make($request->password),
            'role' => $request->role,
        ]);

        $namaLengkap = $request->nama_lengkap;
        $gedungId = $request->gedung_id;

        if ($request->role === 'siswa') {
            StudentProfile::create([
                'user_id' => $user->id,
                'full_name' => $namaLengkap,
                'institution' => $request->asal_pkl,
                'major' => $request->jurusan,
                'building_id' => $gedungId,
            ]);
        } else if ($request->role === 'pegawai') {
            EmployeeProfile::create([
                'user_id' => $user->id,
                'full_name' => $namaLengkap,
                'building_id' => $gedungId,
                'division_id' => $request->filled('divisi_id') ? $request->divisi_id : null,
            ]);
        }

        LogHelper::success($request, 'Tambah User Berhasil', "Admin menambahkan user baru {$user->username} dengan role {$user->role}");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'User berhasil ditambahkan']);
        }

        return redirect()->route('admin.dashboard')->with('success', 'User berhasil ditambahkan');
    }

    public function updateUser(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if (!$request->filled('divisi_id') && $request->filled('divisi_id_pegawai')) {
            $request->merge(['divisi_id' => $request->divisi_id_pegawai]);
        }

        $validator = Validator::make($request->all(), [
            'username' => ['required', 'string', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:6'],
            'nama_lengkap' => ['required_if:role,siswa,pegawai', 'nullable', 'string', 'max:255'],
            'asal_pkl' => ['required_if:role,siswa', 'nullable', 'string', 'max:255'],
            'jurusan' => ['nullable', 'string', 'max:255'],
            'gedung_id' => ['required_if:role,siswa,pegawai', 'nullable', 'exists:buildings,id'],
            'divisi_id' => ['required_if:role,pegawai', 'nullable', 'exists:divisions,id'],
        ], [
            'nama_lengkap.required_if' => 'Nama lengkap wajib diisi.',
            'asal_pkl.required_if' => 'Asal sekolah / kampus wajib diisi untuk siswa PKL.',
            'gedung_id.required_if' => 'Gedung penempatan wajib dipilih.',
            'gedung_id.exists' => 'Gedung yang dipilih tidak valid.',
            'divisi_id.required_if' => 'Divisi penugasan wajib dipilih untuk pegawai.',
            'divisi_id.exists' => 'Divisi yang dipilih tidak valid.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Update User (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $user->username = $request->username;
        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
        }
        $user->save();

        if ($user->role === 'siswa') {
            $siswaData = [
                'full_name' => $request->nama_lengkap,
                'institution' => $request->asal_pkl,
                'major' => $request->jurusan,
                'building_id' => $request->gedung_id,
            ];
            if ($request->filled('tanggal_mulai')) {
                $siswaData['start_date'] = Carbon::parse($request->tanggal_mulai)->format('Y-m-d');
            }
            if ($request->filled('tanggal_selesai')) {
                $siswaData['end_date'] = Carbon::parse($request->tanggal_selesai)->format('Y-m-d');
            }

            if ($user->siswaProfile) {
                $user->siswaProfile->update($siswaData);
            } else {
                $siswaData['user_id'] = $user->id;
                StudentProfile::create($siswaData);
            }

            // Sinkronkan ke pendaftaran approved jika ada
            if ($request->filled('tanggal_selesai') || $request->filled('tanggal_mulai')) {
                $pendaftaran = InternshipApplication::where(function ($q) use ($user) {
                    $q->where('leader_user_id', $user->id)
                      ->orWhereHas('anggotas', fn($sub) => $sub->where('user_id', $user->id));
                })->where('status', 'approved')->first();

                if ($pendaftaran) {
                    $appUpdate = [];
                    if ($request->filled('tanggal_mulai')) $appUpdate['start_date'] = Carbon::parse($request->tanggal_mulai)->format('Y-m-d');
                    if ($request->filled('tanggal_selesai')) $appUpdate['end_date'] = Carbon::parse($request->tanggal_selesai)->format('Y-m-d');
                    $pendaftaran->update($appUpdate);
                }
            }
        } else if ($user->role === 'pegawai') {
            $divisiVal = $request->filled('divisi_id') ? $request->divisi_id : null;
            if ($user->pegawaiProfile) {
                $user->pegawaiProfile->update([
                    'full_name' => $request->nama_lengkap,
                    'building_id' => $request->gedung_id,
                    'division_id' => $divisiVal,
                ]);
            } else {
                EmployeeProfile::create([
                    'user_id' => $user->id,
                    'full_name' => $request->nama_lengkap,
                    'building_id' => $request->gedung_id,
                    'division_id' => $divisiVal,
                ]);
            }
        }

        LogHelper::success($request, 'Update User Berhasil', 'Admin memperbarui user: ' . $user->username);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'User berhasil diperbarui.']);
        }

        return redirect()->route('admin.dashboard')->with('success', 'User berhasil diperbarui.');
    }

    public function deleteUser($id)
    {
        $user = User::findOrFail($id);
        $user->delete();

        LogHelper::success(request(), 'Hapus User Berhasil', 'Admin menghapus user: ' . $user->username);

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'User berhasil dihapus.']);
        }

        return redirect()->route('admin.dashboard')->with('success', 'User berhasil dihapus.');
    }

    public function storeGedung(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama' => 'required|string|max:255',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'radius_meter' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Tambah Gedung (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $gedung = Building::create([
            'name' => $request->nama,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'radius_meter' => (int) $request->radius_meter,
        ]);

        LogHelper::success($request, 'Tambah Gedung Berhasil', 'Admin menambahkan gedung: ' . $request->nama);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Gedung berhasil ditambahkan']);
        }

        return redirect()->route('admin.dashboard')->with('success', 'Gedung berhasil ditambahkan');
    }

    public function updateGedung(Request $request, $id)
    {
        $gedung = Building::findOrFail($id);
        $validator = Validator::make($request->all(), [
            'nama' => 'required|string|max:255',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'radius_meter' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Update Gedung (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $gedung->update([
            'name' => $request->nama,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'radius_meter' => (int) $request->radius_meter,
        ]);

        LogHelper::success($request, 'Update Gedung Berhasil', 'Admin memperbarui gedung: ' . $gedung->nama);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Gedung berhasil diperbarui.']);
        }

        return redirect()->route('admin.dashboard')->with('success', 'Gedung berhasil diperbarui.');
    }

    public function destroyGedung($id)
    {
        $gedung = Building::findOrFail($id);
        $gedung->delete();

        LogHelper::success(request(), 'Hapus Gedung Berhasil', 'Admin menghapus gedung: ' . $gedung->nama);

        return redirect()->route('admin.dashboard')->with('success', 'Gedung berhasil dihapus.');
    }

    public function updateJamTelat(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'jam_telat' => 'required|date_format:H:i',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Update Jam Batas Masuk (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        Setting::updateOrCreate(
            ['key' => 'jam_telat'],
            ['value' => $request->jam_telat]
        );

        LogHelper::success($request, 'Update Jam Batas Masuk Berhasil', 'Admin memperbarui jam batas presensi menjadi: ' . $request->jam_telat);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Jam batas presensi berhasil diperbarui.']);
        }

        return back()->with('success', 'Jam telat berhasil diperbarui.');
    }

    public function toggleLogbook(Request $request)
    {
        $enabled = $request->has('enabled') ? '1' : '0';

        Setting::updateOrCreate(
            ['key' => 'logbook_review_enabled'],
            ['value' => $enabled]
        );

        LogHelper::success($request, 'Toggle Fitur Logbook', 'Fitur logbook ' . ($enabled === '1' ? 'diaktifkan' : 'dinonaktifkan') . '.');

        return back()->with('success', 'Fitur logbook berhasil ' . ($enabled === '1' ? 'diaktifkan' : 'dinonaktifkan') . '.');
    }

    public function togglePendaftaran(Request $request)
    {
        $closed = $request->has('closed') ? '1' : '0';

        Setting::updateOrCreate(
            ['key' => 'pendaftaran_ditutup'],
            ['value' => $closed]
        );

        LogHelper::success(
            $request,
            'Toggle Pendaftaran Magang',
            'Pendaftaran magang ' . ($closed === '1' ? 'ditutup sementara' : 'dibuka kembali') . '.'
        );

        return back()->with(
            'success',
            'Pendaftaran magang berhasil ' . ($closed === '1' ? 'ditutup.' : 'dibuka kembali.')
        );
    }

    public function storeDivisi(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_divisi' => 'required|string|max:150|unique:divisions,name',
            'deskripsi' => 'nullable|string',
            'kuota' => 'nullable|integer|min:1|max:100',
            'is_active' => 'nullable|boolean',
        ], [
            'nama_divisi.unique' => 'Nama divisi sudah ada.',
            'kuota.min' => 'Kuota minimal 1 orang.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Tambah Divisi (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $aktivitasInput = $request->input('aktivitas', []);
        $aktivitas = [];
        if (is_array($aktivitasInput)) {
            $aktivitas = array_values(array_filter(array_map('trim', $aktivitasInput)));
        }

        $divisi = Division::create([
            'name' => $request->nama_divisi,
            'description' => $request->deskripsi,
            'quota' => $request->filled('kuota') ? (int) $request->kuota : 4,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'activities' => $aktivitas,
        ]);

        LogHelper::success($request, 'Tambah Divisi Berhasil', "Admin menambahkan divisi baru: {$divisi->nama_divisi}");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Divisi '{$divisi->nama_divisi}' berhasil ditambahkan."]);
        }

        return back()->with('success', "Divisi '{$divisi->nama_divisi}' berhasil ditambahkan.");
    }

    public function updateDivisi(Request $request, $id)
    {
        $divisi = Division::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'nama_divisi' => ['required', 'string', 'max:150', Rule::unique('divisions', 'name')->ignore($divisi->id)],
            'deskripsi' => 'nullable|string',
            'kuota' => 'nullable|integer|min:1|max:100',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Update Divisi (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        // Admin mengelola master nama & status divisi; kuota, deskripsi, dan aktivitas dikelola pegawai divisi
        $payload = [
            'name' => $request->nama_divisi,
            'is_active' => $request->boolean('is_active'),
        ];
        if ($request->has('deskripsi')) {
            $payload['description'] = $request->deskripsi;
        }
        if ($request->filled('kuota')) {
            $payload['quota'] = (int) $request->kuota;
        }
        if ($request->has('aktivitas')) {
            $aktivitasInput = $request->input('aktivitas', []);
            $payload['activities'] = is_array($aktivitasInput)
                ? array_values(array_filter(array_map('trim', $aktivitasInput)))
                : [];
        }

        $divisi->update($payload);

        LogHelper::success($request, 'Update Divisi Berhasil', "Admin memperbarui divisi: {$divisi->nama_divisi}");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Divisi '{$divisi->nama_divisi}' berhasil diperbarui."]);
        }

        return back()->with('success', "Divisi '{$divisi->nama_divisi}' berhasil diperbarui.");
    }

    public function deleteDivisi($id)
    {
        $divisi = Division::withCount('pendaftarans')->findOrFail($id);

        if ($divisi->pendaftarans_count > 0) {
            LogHelper::fail(request(), 'Hapus Divisi Ditolak', "Divisi '{$divisi->nama_divisi}' tidak dapat dihapus karena sudah memiliki data riwayat pendaftaran.");
            return back()->with('error', "Divisi '{$divisi->nama_divisi}' tidak dapat dihapus karena sudah memiliki data riwayat pendaftaran. Anda dapat menonaktifkannya melalui Edit.");
        }

        $divisi->delete();

        LogHelper::success(request(), 'Hapus Divisi Berhasil', "Admin menghapus divisi: {$divisi->nama_divisi}");

        return back()->with('success', "Divisi berhasil dihapus.");
    }

    public function approvePendaftaran(Request $request, $id)
    {
        $pendaftaran = InternshipApplication::with(['divisi', 'anggotas.user'])->findOrFail($id);

        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->divisi_id && (int)$pendaftaran->divisi_id !== (int)$pegawaiProfile->divisi_id) {
                LogHelper::fail($request, 'Approve Pendaftaran Ditolak (Bukan Divisi Pegawai)', "Pegawai {$currentUser->username} mencoba menyetujui pendaftaran ID #{$id} di luar divisi tugasnya.");
                return back()->with('error', "Akses Ditolak: Anda bertugas pada Divisi " . ($pegawaiProfile->divisi->nama_divisi ?? 'Khusus') . " dan hanya berhak menyeleksi pendaftar untuk divisi tersebut.");
            }
        }

        if ($pendaftaran->status === 'approved') {
            LogHelper::fail($request, 'Approve Pendaftaran Gagal', "Pendaftaran ID #{$id} sudah disetujui sebelumnya.");
            return back()->with('info', 'Pendaftaran ini sudah disetujui sebelumnya.');
        }

        $defaultGedung = Building::first();
        if (!$defaultGedung) {
            $defaultGedung = Building::create([
                'name' => 'Kantor BPS',
                'latitude' => -6.1753924,
                'longitude' => 106.8271528,
                'radius_meter' => 100,
            ]);
        }

        $adminId = Auth::user() ? Auth::user()->id : null;
        $totalAnggota = $pendaftaran->anggotas->count() ?: 1;
        $forceOverQuota = $request->boolean('force_over_quota');
        $isOverQuota = false;

        DB::beginTransaction();
        try {
            // Lock divisi untuk mencegah over-capacity jika ada beberapa persetujuan bersamaan
            $lockedDivisi = Division::where('id', $pendaftaran->division_id ?? $pendaftaran->divisi_id)->lockForUpdate()->firstOrFail();
            $tglMulaiCarbon = Carbon::parse($pendaftaran->start_date ?? $pendaftaran->tanggal_mulai);
            $tglSelesaiCarbon = Carbon::parse($pendaftaran->end_date ?? $pendaftaran->tanggal_selesai);
            $ketersediaan = $lockedDivisi->cekKetersediaan(
                $tglMulaiCarbon->format('Y-m-d'),
                $tglSelesaiCarbon->format('Y-m-d'),
                $totalAnggota
            );

            if (!$ketersediaan['tersedia']) {
                if ($forceOverQuota) {
                    $isOverQuota = true;
                } else {
                    DB::rollBack();
                    LogHelper::fail($request, 'Approve Pendaftaran Gagal (Kuota Penuh)', "Kuota divisi {$lockedDivisi->nama_divisi} tidak mencukupi untuk pendaftaran ID #{$id} ({$totalAnggota} orang).");
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'needs_over_quota_confirmation' => true,
                            'message' => "Kuota Divisi {$lockedDivisi->nama_divisi} tidak mencukupi (Kapasitas: {$lockedDivisi->kuota}, Sisa Kursi: {$ketersediaan['sisa_kuota_minimal']}, Pendaftar: {$totalAnggota} orang).",
                            'ketersediaan' => $ketersediaan,
                        ], 422);
                    }
                    return back()->with('error', "Gagal menyetujui: Kuota Divisi {$lockedDivisi->nama_divisi} sudah penuh pada rentang tanggal tersebut. Anda dapat menggunakan opsi 'Terima Melebihi Kuota' jika tetap ingin menerima pemohon ini.");
                }
            }

            $catatan = $isOverQuota ? 'Disetujui Melebihi Kuota Resmi Divisi' : null;

            $pendaftaran->update([
                'status' => 'approved',
                'is_over_quota' => $isOverQuota,
                'admin_note' => $catatan,
                'approved_by' => $adminId,
                'approved_at' => now(),
            ]);

            // Ubah role seluruh anggota menjadi siswa dan buat profil siswa
            foreach ($pendaftaran->anggotas as $anggota) {
                $user = $anggota->user;
                if ($user) {
                    $user->update(['role' => 'siswa']);

                    StudentProfile::updateOrCreate(
                        ['user_id' => $user->id],
                        [
                            'full_name' => $anggota->full_name ?? $anggota->nama_lengkap,
                            'institution' => $anggota->institution ?? $anggota->asal_univ,
                            'major' => $anggota->major ?? null,
                            'building_id' => $defaultGedung ? $defaultGedung->id : 1,
                            'division_id' => $pendaftaran->division_id ?? $pendaftaran->divisi_id,
                            'start_date' => $pendaftaran->start_date ?? $pendaftaran->tanggal_mulai,
                            'end_date' => $pendaftaran->end_date ?? $pendaftaran->tanggal_selesai,
                        ]
                    );
                }
            }

            DB::commit();

            $logNote = $isOverQuota ? " DENGAN STATUS MELEBIHI KUOTA" : "";
            LogHelper::success($request, 'Approve Pendaftaran Magang Berhasil', "Pengguna " . Auth::user()->username . " menyetujui pendaftaran magang ID #{$pendaftaran->id}{$logNote} untuk divisi {$pendaftaran->divisi->nama_divisi} ({$totalAnggota} orang)");

            $msg = $isOverQuota
                ? "Pendaftaran magang berhasil disetujui dengan status MELEBIHI KUOTA! Kuota resmi divisi tetap tidak berubah ({$lockedDivisi->kuota} orang)."
                : "Pendaftaran magang berhasil disetujui! Akun peserta telah diaktifkan menjadi siswa dan kuota divisi periode {$tglMulaiCarbon->format('d/m/Y')} - {$tglSelesaiCarbon->format('d/m/Y')} resmi terkunci.";

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'is_over_quota' => $isOverQuota,
                ]);
            }

            return back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            LogHelper::fail($request, 'Approve Pendaftaran Error', 'Terjadi kesalahan saat memproses persetujuan: ' . $e->getMessage());
            return back()->with('error', 'Terjadi kesalahan saat memproses persetujuan: ' . $e->getMessage());
        }
    }

    public function rejectPendaftaran(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'catatan_admin' => 'required|string|min:3|max:500',
        ], [
            'catatan_admin.required' => 'Alasan penolakan wajib diisi.',
            'catatan_admin.min' => 'Alasan penolakan minimal 3 karakter.',
            'catatan_admin.max' => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Reject Pendaftaran (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput()->with('modal_error_target', 'pendaftaranRejectModal');
        }

        $pendaftaran = InternshipApplication::with('divisi')->findOrFail($id);

        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->divisi_id && (int)$pendaftaran->divisi_id !== (int)$pegawaiProfile->divisi_id) {
                LogHelper::fail($request, 'Reject Pendaftaran Ditolak (Bukan Divisi Pegawai)', "Pegawai {$currentUser->username} mencoba menolak pendaftaran ID #{$id} di luar divisinya.");
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => "Akses Ditolak: Anda bertugas pada Divisi " . ($pegawaiProfile->divisi->nama_divisi ?? 'Khusus') . " dan hanya berhak menyeleksi pendaftar untuk divisi tersebut."], 422);
                }
                return back()->with('error', "Akses Ditolak: Anda bertugas pada Divisi " . ($pegawaiProfile->divisi->nama_divisi ?? 'Khusus') . " dan hanya berhak menyeleksi pendaftar untuk divisi tersebut.")
                             ->with('modal_error_target', 'pendaftaranRejectModal');
            }
        }

        $adminId = Auth::user() ? Auth::user()->id : null;
        $reason = trim($request->input('catatan_admin'));

        $pendaftaran->update([
            'status' => 'rejected',
            'admin_note' => $reason,
            'approved_by' => $adminId,
            'approved_at' => now(),
        ]);

        LogHelper::success($request, 'Reject Pendaftaran Magang Berhasil', "Pengguna " . Auth::user()->username . " menolak pendaftaran magang ID #{$pendaftaran->id}. Catatan: {$reason}");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Pendaftaran magang telah ditolak dan kuota tidak terpakai.']);
        }

        return back()->with('success', 'Pendaftaran magang telah ditolak dan kuota tidak terpakai.');
    }

    public function cancelRejectPendaftaran(Request $request, $id)
    {
        $pendaftaran = InternshipApplication::with('divisi')->findOrFail($id);

        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->divisi_id && (int)$pendaftaran->divisi_id !== (int)$pegawaiProfile->divisi_id) {
                $errMsg = "Akses Ditolak: Anda bertugas pada Divisi " . ($pegawaiProfile->divisi->nama_divisi ?? 'Khusus') . " dan hanya berhak mengelola pendaftar untuk divisi tersebut.";
                LogHelper::fail($request, 'Batal Tolak Pendaftaran Ditolak (Bukan Divisi Pegawai)', "Pegawai {$currentUser->username} mencoba membatalkan penolakan pendaftaran ID #{$id} di luar divisinya.");
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg], 422);
                }
                return back()->with('error', $errMsg);
            }
        }

        if ($pendaftaran->status !== 'rejected') {
            $errMsg = 'Hanya pendaftaran berstatus ditolak yang penolakannya dapat dibatalkan.';
            LogHelper::fail($request, 'Batal Tolak Pendaftaran Gagal', "Pendaftaran ID #{$pendaftaran->id} berstatus {$pendaftaran->status}, bukan rejected.");
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }
            return back()->with('error', $errMsg);
        }

        $pendaftaran->update([
            'status' => 'pending',
            'admin_note' => null,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        $msg = 'Penolakan pendaftaran magang dibatalkan. Status pendaftaran kembali menjadi Menunggu.';
        LogHelper::success($request, 'Batal Tolak Pendaftaran Berhasil', "Pengguna " . ($currentUser?->username ?? 'system') . " membatalkan penolakan pendaftaran magang ID #{$pendaftaran->id}. Status kembali menjadi menunggu.");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return back()->with('success', $msg);
    }

    public function bulkApprovePendaftaran(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:internship_applications,id',
            'force_over_quota' => 'nullable|boolean',
        ], [
            'ids.required' => 'Pilih minimal satu pendaftaran untuk disetujui.',
            'ids.min' => 'Pilih minimal satu pendaftaran untuk disetujui.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Bulk Approve Pendaftaran (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator);
        }

        $currentUser = Auth::user();
        $pegawaiDivisionId = ($currentUser && $currentUser->role === 'pegawai')
            ? ($currentUser->pegawaiProfile?->divisi_id)
            : null;

        $ids = array_values(array_unique(array_map('intval', $request->input('ids', []))));
        $applications = InternshipApplication::with(['divisi', 'anggotas.user', 'ketua'])
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();

        $defaultGedung = Building::first();
        if (!$defaultGedung) {
            $defaultGedung = Building::create([
                'name' => 'Kantor BPS',
                'latitude' => -6.1753924,
                'longitude' => 106.8271528,
                'radius_meter' => 100,
            ]);
        }

        $adminId = $currentUser?->id;
        $forceOverQuota = $request->boolean('force_over_quota');
        $approvedCount = 0;
        $overQuotaCount = 0;
        $skippedQuota = [];
        $skippedOther = 0;

        foreach ($applications as $pendaftaran) {
            if ($pegawaiDivisionId && (int) $pendaftaran->divisi_id !== (int) $pegawaiDivisionId) {
                $skippedOther++;
                continue;
            }
            if (!in_array($pendaftaran->status, ['pending', 'rescheduled'], true)) {
                $skippedOther++;
                continue;
            }

            $totalAnggota = $pendaftaran->anggotas->count() ?: 1;
            $labelNama = $pendaftaran->tipe === 'kelompok'
                ? ($pendaftaran->nama_kelompok ?: 'Kelompok #' . $pendaftaran->id)
                : ($pendaftaran->anggotas->first()?->nama_lengkap ?? $pendaftaran->ketua?->username ?? '#' . $pendaftaran->id);

            DB::beginTransaction();
            try {
                $lockedDivisi = Division::where('id', $pendaftaran->division_id ?? $pendaftaran->divisi_id)->lockForUpdate()->firstOrFail();
                $tglMulaiCarbon = Carbon::parse($pendaftaran->start_date ?? $pendaftaran->tanggal_mulai);
                $tglSelesaiCarbon = Carbon::parse($pendaftaran->end_date ?? $pendaftaran->tanggal_selesai);
                $ketersediaan = $lockedDivisi->cekKetersediaan(
                    $tglMulaiCarbon->format('Y-m-d'),
                    $tglSelesaiCarbon->format('Y-m-d'),
                    $totalAnggota
                );

                $isOverQuota = false;
                if (!$ketersediaan['tersedia']) {
                    if ($forceOverQuota) {
                        $isOverQuota = true;
                    } else {
                        DB::rollBack();
                        $skippedQuota[] = "{$labelNama} ({$lockedDivisi->nama_divisi})";
                        continue;
                    }
                }

                $pendaftaran->update([
                    'status' => 'approved',
                    'is_over_quota' => $isOverQuota,
                    'admin_note' => $isOverQuota ? 'Disetujui Melebihi Kuota Resmi Divisi' : null,
                    'approved_by' => $adminId,
                    'approved_at' => now(),
                ]);

                foreach ($pendaftaran->anggotas as $anggota) {
                    $user = $anggota->user;
                    if ($user) {
                        $user->update(['role' => 'siswa']);
                        StudentProfile::updateOrCreate(
                            ['user_id' => $user->id],
                            [
                                'full_name' => $anggota->full_name ?? $anggota->nama_lengkap,
                                'institution' => $anggota->institution ?? $anggota->asal_univ,
                                'major' => $anggota->major ?? null,
                                'building_id' => $defaultGedung ? $defaultGedung->id : 1,
                                'division_id' => $pendaftaran->division_id ?? $pendaftaran->divisi_id,
                                'start_date' => $pendaftaran->start_date ?? $pendaftaran->tanggal_mulai,
                                'end_date' => $pendaftaran->end_date ?? $pendaftaran->tanggal_selesai,
                            ]
                        );
                    }
                }

                DB::commit();
                $approvedCount++;
                if ($isOverQuota) {
                    $overQuotaCount++;
                }
            } catch (\Exception $e) {
                DB::rollBack();
                $skippedOther++;
            }
        }

        if ($approvedCount === 0 && count($skippedQuota) > 0) {
            $errMsg = 'Tidak ada pendaftaran yang disetujui karena kuota penuh untuk: ' . implode(', ', $skippedQuota) . '.';
            LogHelper::fail($request, 'Bulk Approve Pendaftaran Gagal (Kuota Penuh)', $errMsg);
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'needs_over_quota_confirmation' => true,
                    'message' => $errMsg,
                ], 422);
            }
            return back()->with('error', $errMsg);
        }

        if ($approvedCount === 0) {
            $errMsg = 'Tidak ada pendaftaran berstatus menunggu yang dapat disetujui.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }
            return back()->with('error', $errMsg);
        }

        $msg = "{$approvedCount} pendaftaran magang berhasil disetujui.";
        if ($overQuotaCount > 0) {
            $msg .= " ({$overQuotaCount} disetujui melebihi kuota).";
        }
        if (count($skippedQuota) > 0) {
            $msg .= ' Dilewati karena kuota penuh: ' . implode(', ', $skippedQuota) . '.';
        }

        LogHelper::success($request, 'Bulk Approve Pendaftaran Berhasil', "Pengguna {$currentUser->username} menyetujui {$approvedCount} pendaftaran secara massal.");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return back()->with('success', $msg);
    }

    public function bulkRejectPendaftaran(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:internship_applications,id',
            'catatan_admin' => 'required|string|min:3|max:500',
        ], [
            'ids.required' => 'Pilih minimal satu pendaftaran untuk ditolak.',
            'ids.min' => 'Pilih minimal satu pendaftaran untuk ditolak.',
            'catatan_admin.required' => 'Alasan penolakan wajib diisi agar dikirim ke semua peserta yang ditolak.',
            'catatan_admin.min' => 'Alasan penolakan minimal 3 karakter.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Bulk Reject Pendaftaran (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $currentUser = Auth::user();
        $pegawaiDivisionId = ($currentUser && $currentUser->role === 'pegawai')
            ? ($currentUser->pegawaiProfile?->divisi_id)
            : null;

        $ids = array_values(array_unique(array_map('intval', $request->input('ids', []))));
        $reason = trim($request->input('catatan_admin'));
        $adminId = $currentUser?->id;

        $applications = InternshipApplication::whereIn('id', $ids)->get();
        $rejectedCount = 0;

        DB::transaction(function () use ($applications, $pegawaiDivisionId, $reason, $adminId, &$rejectedCount) {
            foreach ($applications as $pendaftaran) {
                if ($pegawaiDivisionId && (int) $pendaftaran->divisi_id !== (int) $pegawaiDivisionId) {
                    continue;
                }
                if (!in_array($pendaftaran->status, ['pending', 'rescheduled'], true)) {
                    continue;
                }

                $pendaftaran->update([
                    'status' => 'rejected',
                    'admin_note' => $reason,
                    'approved_by' => $adminId,
                    'approved_at' => now(),
                ]);
                $rejectedCount++;
            }
        });

        if ($rejectedCount === 0) {
            $errMsg = 'Tidak ada pendaftaran berstatus menunggu yang dapat ditolak.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }
            return back()->with('error', $errMsg);
        }

        $msg = "{$rejectedCount} pendaftaran magang berhasil ditolak dengan alasan yang sama.";
        LogHelper::success($request, 'Bulk Reject Pendaftaran Berhasil', "Pengguna {$currentUser->username} menolak {$rejectedCount} pendaftaran secara massal. Alasan: {$reason}");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return back()->with('success', $msg);
    }

    public function reschedulePendaftaran(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'tanggal_mulai_saran' => 'required|date|after_or_equal:today',
            'tanggal_selesai_saran' => 'required|date|after:tanggal_mulai_saran',
            'catatan_revisi_jadwal' => 'required|string|max:1000',
        ], [
            'tanggal_mulai_saran.required' => 'Tanggal mulai yang disarankan wajib diisi.',
            'tanggal_mulai_saran.after_or_equal' => 'Tanggal mulai minimal hari ini.',
            'tanggal_selesai_saran.required' => 'Tanggal selesai yang disarankan wajib diisi.',
            'tanggal_selesai_saran.after' => 'Tanggal selesai harus setelah tanggal mulai.',
            'catatan_revisi_jadwal.required' => 'Alasan atau catatan penyesuaian jadwal wajib disertakan.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Revisi Jadwal (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput()->with('modal_error_target', 'pendaftaranRescheduleModal');
        }

        $pendaftaran = InternshipApplication::with(['divisi', 'anggotas'])->findOrFail($id);

        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->divisi_id && (int)$pendaftaran->divisi_id !== (int)$pegawaiProfile->divisi_id) {
                LogHelper::fail($request, 'Revisi Jadwal Ditolak (Bukan Divisi Pegawai)', "Pegawai {$currentUser->username} mencoba merevisi pendaftaran ID #{$id} di luar divisinya.");
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => "Akses Ditolak: Anda bertugas pada Divisi " . ($pegawaiProfile->divisi->nama_divisi ?? 'Khusus') . " dan hanya berhak menyeleksi pendaftar untuk divisi tersebut."], 422);
                }
                return back()->with('error', "Akses Ditolak: Anda bertugas pada Divisi " . ($pegawaiProfile->divisi->nama_divisi ?? 'Khusus') . " dan hanya berhak menyeleksi pendaftar untuk divisi tersebut.")
                             ->with('modal_error_target', 'pendaftaranRescheduleModal');
            }
        }

        if ($pendaftaran->status === 'approved') {
            LogHelper::fail($request, 'Revisi Jadwal Gagal', "Pendaftaran ID #{$id} sudah disetujui sebelumnya.");
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Pendaftaran ini sudah berstatus disetujui dan tidak dapat direvisi jadwalnya.'], 422);
            }
            return back()->with('error', 'Pendaftaran ini sudah berstatus disetujui dan tidak dapat direvisi jadwalnya.')
                         ->with('modal_error_target', 'pendaftaranRescheduleModal');
        }

        // Cek ketersediaan kuota pada rentang tanggal saran baru
        $totalAnggota = $pendaftaran->anggotas->count() ?: 1;
        $ketersediaan = $pendaftaran->divisi->cekKetersediaan(
            $request->tanggal_mulai_saran,
            $request->tanggal_selesai_saran,
            $totalAnggota
        );

        $isOverQuota = false;
        if (!$ketersediaan['tersedia']) {
            if ($request->boolean('force_over_quota')) {
                $isOverQuota = true;
            } else {
                LogHelper::fail($request, 'Revisi Jadwal Gagal (Kuota Penuh)', "Kuota divisi {$pendaftaran->divisi->nama_divisi} penuh pada tanggal saran pendaftaran ID #{$id}.");
                $errMsg = "Peringatan: Kuota Divisi {$pendaftaran->divisi->nama_divisi} pada tanggal saran tersebut tidak mencukupi (Sisa kursi: {$ketersediaan['sisa_kuota_minimal']}, Pengajuan: {$totalAnggota} orang). Aktifkan persetujuan melebihi kuota jika ingin tetap mengusulkan jadwal ini.";
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg, 'needs_over_quota_confirmation' => true], 422);
                }
                return back()->with('error', $errMsg)->with('modal_error_target', 'pendaftaranRescheduleModal');
            }
        }

        $adminId = Auth::user() ? Auth::user()->id : null;

        $pendaftaran->update([
            'status' => 'rescheduled',
            'is_over_quota' => $isOverQuota,
            'suggested_start_date' => $request->tanggal_mulai_saran,
            'suggested_end_date' => $request->tanggal_selesai_saran,
            'reschedule_reason' => $request->catatan_revisi_jadwal,
            'rescheduled_by' => $adminId,
            'rescheduled_at' => now(),
            'applicant_rejection_reason' => null,
        ]);

        $logNote = $isOverQuota ? " (Status Melebihi Kuota)" : "";
        LogHelper::success($request, 'Revisi Jadwal Berhasil', "Pengguna " . Auth::user()->username . " merevisi jadwal pendaftaran ID #{$pendaftaran->id}{$logNote} menjadi {$request->tanggal_mulai_saran} s.d. {$request->tanggal_selesai_saran}");

        $msgSuccess = $isOverQuota
            ? "Usulan jadwal baru BERHASIL DIKIRIM dengan status MELEBIHI KUOTA! Kuota resmi divisi tetap tidak berubah. Peserta dapat meninjau tawaran ini di akun mereka."
            : "Usulan jadwal baru berhasil dikirim ke calon peserta! Peserta dapat menerima (langsung disetujui) atau menolak tawaran tersebut di portal pendaftaran mereka.";

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msgSuccess]);
        }

        return back()->with('success', $msgSuccess);
    }

    /**
     * Endpoint API Kalender Kuota Divisi (AJAX)
     * Mengembalikan data ketersediaan kuota per hari dalam bulan yang dipilih
     */
    public function getQuotaCalendar(Request $request, $id)
    {
        $divisi = Division::findOrFail($id);
        $year = (int)$request->input('year', now()->year);
        $month = (int)$request->input('month', now()->month);
        $excludeId = $request->input('exclude_pendaftaran_id') ? (int)$request->input('exclude_pendaftaran_id') : null;

        $calendar = $divisi->getKalenderKuota($year, $month, $excludeId);

        return response()->json($calendar);
    }

    /**
     * Setujui Pengunduran Diri Peserta Magang (Admin / Pegawai)
     * Mengubah status menjadi 'resigned', menghapus SiswaProfile agar kuota divisi langsung bebas kembali
     */
    public function approveResignation(Request $request, $id)
    {
        $pendaftaran = InternshipApplication::with(['divisi', 'anggotas'])->findOrFail($id);

        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->divisi_id && (int)$pendaftaran->divisi_id !== (int)$pegawaiProfile->divisi_id) {
                LogHelper::fail($request, 'Setujui Pengunduran Diri Ditolak (Bukan Divisi Pegawai)', "Pegawai {$currentUser->username} mencoba menyetujui pengunduran diri ID #{$id} di luar divisinya.");
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => "Akses Ditolak: Anda tidak berwenang memproses pengunduran diri pada divisi ini."], 422);
                }
                return back()->with('error', "Akses Ditolak: Anda tidak berwenang memproses pengunduran diri pada divisi ini.");
            }
        }

        if ($pendaftaran->status !== 'resignation_requested') {
            LogHelper::fail($request, 'Setujui Pengunduran Diri Gagal', "Pendaftaran ID #{$id} tidak sedang mengajukan pengunduran diri ({$pendaftaran->status}).");
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Pendaftaran ini tidak sedang mengajukan pengunduran diri.'], 422);
            }
            return back()->with('error', 'Pendaftaran ini tidak sedang mengajukan pengunduran diri.');
        }

        DB::beginTransaction();
        try {
            $catatan = $request->input('catatan') ?: $request->input('catatan_admin', 'Permohonan pengunduran diri telah diverifikasi dan disetujui.');
            $adminUserId = $currentUser ? $currentUser->id : null;

            $history = $pendaftaran->resignation_history ?? [];
            $history[] = [
                'action' => 'approved',
                'status_label' => 'Pengunduran Diri Disetujui (ACC)',
                'actor' => Auth::user()->username ?? 'Pegawai',
                'role' => Auth::user()->role ?? 'pegawai',
                'reason' => $pendaftaran->resignation_reason,
                'proof' => $pendaftaran->resignation_proof,
                'note' => $catatan,
                'created_at' => now()->translatedFormat('d F Y, H:i'),
            ];

            $pendaftaran->update([
                'status' => 'resigned',
                'resignation_approved_by' => $adminUserId,
                'resignation_approved_at' => now(),
                'resignation_admin_note' => $catatan,
                'resignation_history' => $history,
            ]);

            // Bebaskan kuota dengan menghapus SiswaProfile siswa terkait
            $allUserIds = [];
            if ($pendaftaran->leader_user_id) $allUserIds[] = $pendaftaran->leader_user_id;
            elseif ($pendaftaran->ketua_user_id) $allUserIds[] = $pendaftaran->ketua_user_id;
            foreach ($pendaftaran->anggotas as $ang) {
                if ($ang->user_id) $allUserIds[] = $ang->user_id;
            }

            foreach ($allUserIds as $uId) {
                StudentProfile::where('user_id', $uId)->delete();
                User::where('id', $uId)->update(['role' => 'calon_peserta']);
            }

            DB::commit();

            LogHelper::success($request, 'Setujui Pengunduran Diri Berhasil', "Pengguna " . Auth::user()->username . " menyetujui pengunduran diri peserta magang ID #{$pendaftaran->id}. Kuota divisi telah dibebaskan kembali.");

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Permohonan pengunduran diri telah DISETUJUI. Akun peserta telah dikembalikan ke status pemohon dan kuota divisi otomatis telah dibebaskan!']);
            }

            return back()->with('success', 'Permohonan pengunduran diri telah DISETUJUI. Akun peserta telah dikembalikan ke status pemohon dan kuota divisi otomatis telah dibebaskan!');
        } catch (\Exception $e) {
            DB::rollBack();
            LogHelper::fail($request, 'Setujui Pengunduran Diri Error', 'Gagal memproses pengunduran diri: ' . $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal memproses pengunduran diri: ' . $e->getMessage()], 422);
            }
            return back()->with('error', 'Gagal memproses pengunduran diri: ' . $e->getMessage());
        }
    }

    /**
     * Tolak Permohonan Pengunduran Diri Peserta Magang
     */
    public function rejectResignation(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'catatan' => 'required_without:catatan_admin|nullable|string|max:500',
            'catatan_admin' => 'required_without:catatan|nullable|string|max:500',
        ], [
            'catatan.required_without' => 'Catatan alasan penolakan pengunduran diri wajib diisi.',
            'catatan_admin.required_without' => 'Catatan alasan penolakan pengunduran diri wajib diisi.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Tolak Pengunduran Diri (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput()->with('modal_error_target', 'rejectResignationModal');
        }

        $catatan = $request->input('catatan_admin') ?: $request->input('catatan');

        $pendaftaran = InternshipApplication::findOrFail($id);

        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->divisi_id && (int)$pendaftaran->divisi_id !== (int)$pegawaiProfile->divisi_id) {
                LogHelper::fail($request, 'Tolak Pengunduran Diri Ditolak (Bukan Divisi Pegawai)', "Pegawai {$currentUser->username} mencoba menolak pengunduran diri ID #{$id} di luar divisinya.");
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => "Akses Ditolak: Anda tidak berwenang memproses pengunduran diri pada divisi ini."], 422);
                }
                return back()->with('error', "Akses Ditolak: Anda tidak berwenang memproses pengunduran diri pada divisi ini.")
                             ->with('modal_error_target', 'rejectResignationModal');
            }
        }

        if ($pendaftaran->status !== 'resignation_requested') {
            LogHelper::fail($request, 'Tolak Pengunduran Diri Gagal', "Pendaftaran ID #{$id} tidak sedang mengajukan pengunduran diri ({$pendaftaran->status}).");
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Pendaftaran ini tidak sedang mengajukan pengunduran diri.'], 422);
            }
            return back()->with('error', 'Pendaftaran ini tidak sedang mengajukan pengunduran diri.')
                         ->with('modal_error_target', 'rejectResignationModal');
        }

        $adminUserId = $currentUser ? $currentUser->id : null;

        $history = $pendaftaran->resignation_history ?? [];
        $history[] = [
            'action' => 'rejected',
            'status_label' => 'Pengunduran Diri Ditolak Pegawai',
            'actor' => Auth::user()->username ?? 'Pegawai',
            'role' => Auth::user()->role ?? 'pegawai',
            'reason' => $pendaftaran->resignation_reason,
            'proof' => $pendaftaran->resignation_proof,
            'note' => $catatan,
            'created_at' => now()->translatedFormat('d F Y, H:i'),
        ];

        $pendaftaran->update([
            'status' => 'approved',
            'resignation_approved_by' => $adminUserId,
            'resignation_approved_at' => now(),
            'resignation_admin_note' => $catatan,
            'resignation_history' => $history,
        ]);

        LogHelper::success($request, 'Tolak Pengunduran Diri Berhasil', "Pengguna " . Auth::user()->username . " menolak permohonan pengunduran diri ID #{$pendaftaran->id}. Status magang tetap disetujui.");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Permohonan pengunduran diri telah DITOLAK. Status magang peserta tetap disetujui.']);
        }

        return back()->with('success', 'Permohonan pengunduran diri telah DITOLAK. Status magang peserta tetap disetujui.');
    }

    /**
     * Berhentikan Peserta Magang di Tengah-tengah Masa Magang dengan Alasan Tertentu
     */
    public function berhentikanPeserta(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'alasan_pemberhentian' => 'required|string|min:5|max:1000',
        ], [
            'alasan_pemberhentian.required' => 'Alasan pemberhentian peserta magang wajib diisi.',
            'alasan_pemberhentian.min' => 'Alasan pemberhentian minimal 5 karakter.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Pemberhentian Siswa (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput()->with('error', $validator->errors()->first());
        }

        $pendaftaran = InternshipApplication::with(['division', 'anggotas', 'members'])->findOrFail($id);

        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->divisi_id && (int)$pendaftaran->divisi_id !== (int)$pegawaiProfile->divisi_id) {
                return back()->with('error', "Akses Ditolak: Anda tidak berwenang memberhentikan peserta di luar divisi Anda.");
            }
        }

        DB::beginTransaction();
        try {
            $alasan = $request->input('alasan_pemberhentian');
            $actorName = $currentUser ? ($currentUser->username ?? 'Pegawai/Admin') : 'Pegawai/Admin';
            $actorRole = $currentUser ? ucfirst($currentUser->role) : 'Pegawai';

            $history = $pendaftaran->resignation_history ?? [];
            $history[] = [
                'action' => 'terminated',
                'status_label' => 'Diberhentikan oleh ' . ($actorRole === 'Admin' ? 'Admin BPS' : 'Pegawai/Pembimbing BPS'),
                'actor' => "{$actorName} ({$actorRole})",
                'role' => $currentUser->role ?? 'pegawai',
                'reason' => $alasan,
                'note' => $alasan,
                'created_at' => now()->translatedFormat('d F Y, H:i'),
            ];

            $pendaftaran->update([
                'status' => 'terminated',
                'resignation_admin_note' => $alasan,
                'resignation_history' => $history,
                'end_date' => now()->toDateString(),
            ]);

            $allUserIds = [];
            if ($pendaftaran->leader_user_id) $allUserIds[] = $pendaftaran->leader_user_id;
            if ($pendaftaran->ketua_user_id) $allUserIds[] = $pendaftaran->ketua_user_id;
            foreach ($pendaftaran->members as $m) {
                if ($m->user_id) $allUserIds[] = $m->user_id;
            }
            foreach ($pendaftaran->anggotas as $ang) {
                if ($ang->user_id) $allUserIds[] = $ang->user_id;
            }
            $allUserIds = array_unique(array_filter($allUserIds));

            foreach ($allUserIds as $uId) {
                StudentProfile::where('user_id', $uId)->update([
                    'end_date' => now()->subDay()->toDateString(),
                ]);
                User::where('id', $uId)->update(['role' => 'calon_peserta']);
            }

            DB::commit();

            LogHelper::warning($request, 'Pemberhentian Siswa Magang', "{$actorName} ({$actorRole}) memberhentikan peserta magang ID #{$pendaftaran->id}. Alasan: {$alasan}");

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'message' => "Peserta magang telah resmi diberhentikan dari program magang. Alasan pemberhentian telah tercatat di riwayat."]);
            }

            return back()->with('success', "Peserta magang telah resmi diberhentikan dari program magang. Alasan pemberhentian telah tercatat di riwayat.");
        } catch (\Throwable $e) {
            DB::rollBack();
            LogHelper::fail($request, 'Pemberhentian Siswa Error', $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal memberhentikan peserta: ' . $e->getMessage()], 422);
            }
            return back()->with('error', 'Gagal memberhentikan peserta: ' . $e->getMessage());
        }
    }

    /**
     * Berhentikan Siswa berdasarkan StudentProfile ID
     */
    public function berhentikanSiswa(Request $request, $id)
    {
        $student = StudentProfile::findOrFail($id);
        $user = $student->user;
        $application = $user ? ($user->activeApplication() ?: $user->ledApplications()->latest()->first() ?: $user->memberApplications()->latest()->first()) : null;

        if ($application) {
            return $this->berhentikanPeserta($request, $application->id);
        }

        $student->update(['end_date' => now()->subDay()->toDateString()]);
        $user?->update(['role' => 'calon_peserta']);

        return back()->with('success', "Peserta magang {$student->full_name} telah resmi diberhentikan.");
    }

    /**
     * Ubah Tanggal Selesai (atau Mulai) Magang Peserta / Siswa (Dapat mempercepat atau memperpanjang masa magang)
     */
    public function updatePeriodeSiswa(Request $request, $id)
    {
        $siswa = StudentProfile::with(['user', 'divisi'])->find($id);
        if (!$siswa) {
            $user = User::find($id);
            if ($user && $user->siswaProfile) {
                $siswa = $user->siswaProfile;
            }
        }

        if (!$siswa) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Data profil siswa magang tidak ditemukan.'], 404);
            }
            return back()->with('error', 'Data profil siswa magang tidak ditemukan.');
        }

        $currentUser = Auth::user();
        if ($currentUser && $currentUser->role === 'pegawai') {
            $pegawaiProfile = $currentUser->pegawaiProfile;
            if ($pegawaiProfile && $pegawaiProfile->division_id && (int)$siswa->division_id !== (int)$pegawaiProfile->division_id) {
                LogHelper::fail($request, 'Ubah Periode Siswa Ditolak (Bukan Divisi Pegawai)', "Pegawai {$currentUser->username} mencoba mengubah periode siswa ID #{$siswa->id} di luar divisi binaannya.");
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Akses Ditolak: Anda hanya berwenang mengubah periode siswa pada divisi binaan Anda.'], 403);
                }
                return back()->with('error', 'Akses Ditolak: Anda hanya berwenang mengubah periode siswa pada divisi binaan Anda.');
            }
        }

        $validator = Validator::make($request->all(), [
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'required|date',
            'alasan' => 'nullable|string|max:500',
        ], [
            'tanggal_selesai.required' => 'Tanggal selesai magang wajib diisi.',
            'tanggal_selesai.date' => 'Format tanggal selesai tidak valid.',
        ]);

        $startVal = $request->filled('tanggal_mulai') 
            ? Carbon::parse($request->tanggal_mulai)->format('Y-m-d') 
            : ($siswa->start_date ? Carbon::parse($siswa->start_date)->format('Y-m-d') : null);
        $endVal = Carbon::parse($request->tanggal_selesai)->format('Y-m-d');

        if ($startVal && $endVal < $startVal) {
            $validator->after(function ($v) use ($startVal) {
                $v->errors()->add('tanggal_selesai', 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai (' . Carbon::parse($startVal)->format('d/m/Y') . ').');
            });
        }

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Ubah Periode Siswa (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            $oldEndRaw = $siswa->end_date ? Carbon::parse($siswa->end_date)->format('Y-m-d') : null;
            $oldEnd = $siswa->end_date ? Carbon::parse($siswa->end_date)->format('d/m/Y') : '-';
            $newEndFormatted = Carbon::parse($endVal)->format('d/m/Y');

            // 1. Update profil siswa
            $updateData = ['end_date' => $endVal];
            if ($request->filled('tanggal_mulai')) {
                $updateData['start_date'] = $startVal;
            }
            $siswa->update($updateData);

            // 2. Sinkronisasi pendaftaran approved terkait
            $pendaftaran = InternshipApplication::where(function ($q) use ($siswa) {
                $q->where('leader_user_id', $siswa->user_id)
                  ->orWhereHas('anggotas', fn($sub) => $sub->where('user_id', $siswa->user_id));
            })->where('status', 'approved')->first();

            if ($pendaftaran) {
                $appUpdate = ['end_date' => $endVal];
                if ($request->filled('tanggal_mulai')) {
                    $appUpdate['start_date'] = $startVal;
                }
                $pendaftaran->update($appUpdate);
            }

            // 3. Pastikan user role tetap siswa jika periode berakhir di masa depan/hari ini
            $user = $siswa->user;
            if ($user) {
                if (Carbon::parse($endVal)->endOfDay()->gte(today())) {
                    $user->update(['role' => 'siswa']);
                }
            }

            DB::commit();

            $perubahanType = ($oldEndRaw && $endVal > $oldEndRaw) ? 'diperpanjang' : 'dipercepat';
            $catatan = $request->input('alasan') ? " (Catatan: " . $request->input('alasan') . ")" : "";
            $msg = "Tanggal selesai magang untuk {$siswa->full_name} berhasil {$perubahanType} dari {$oldEnd} menjadi {$newEndFormatted}.{$catatan}";

            LogHelper::success($request, 'Ubah Periode Magang Berhasil', "{$currentUser->username} ({$currentUser->role}) mengubah tanggal selesai siswa {$siswa->full_name} dari {$oldEnd} menjadi {$newEndFormatted}.{$catatan}");

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'new_end_date' => $newEndFormatted,
                ]);
            }

            return back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            LogHelper::fail($request, 'Ubah Periode Siswa Error', $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan: ' . $e->getMessage()], 500);
            }
            return back()->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    private function getBackupFiles(): array
    {
        try {
            $disk = Storage::disk('backups');
            $files = [];

            foreach ($disk->allFiles() as $path) {
                if (! str_ends_with(strtolower($path), '.zip')) {
                    continue;
                }

                $sizeBytes = $disk->size($path);
                $lastModified = $disk->lastModified($path);

                $files[] = [
                    'name' => basename($path),
                    'path' => $path,
                    'size_bytes' => $sizeBytes,
                    'size_human' => $sizeBytes >= 1048576
                        ? number_format($sizeBytes / 1048576, 2) . ' MB'
                        : number_format(max(1, $sizeBytes) / 1024, 1) . ' KB',
                    'modified_at' => Carbon::createFromTimestamp($lastModified, 'Asia/Jakarta')->format('d M Y H:i'),
                    'timestamp' => $lastModified,
                ];
            }

            usort($files, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);

            return $files;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function runBackup(Request $request)
    {
        try {
            $exitCode = Artisan::call('backup:run', [
                '--only-db' => true,
                '--disable-notifications' => true,
            ]);

            $output = trim((string) Artisan::output());
            $now = Carbon::now('Asia/Jakarta')->format('d M Y H:i:s') . ' WIB';
            $latestFile = $this->getBackupFiles()[0]['name'] ?? null;

            if ($exitCode !== 0) {
                $errorMsg = $output !== '' ? $output : 'Proses backup gagal dijalankan (exit code ' . $exitCode . ').';
                Setting::updateOrCreate(['key' => 'db_backup_last_run_at'], ['value' => $now]);
                Setting::updateOrCreate(['key' => 'db_backup_last_status'], ['value' => 'failed']);
                LogHelper::fail($request, 'Backup Database Gagal', $errorMsg);

                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $errorMsg], 500);
                }

                return back()->with('error', 'Backup database gagal: ' . $errorMsg);
            }

            $maxFiles = PruneOldBackups::configuredLimit();
            $pruneResult = PruneOldBackups::prune($maxFiles);

            Setting::updateOrCreate(['key' => 'db_backup_last_run_at'], ['value' => $now]);
            Setting::updateOrCreate(['key' => 'db_backup_last_status'], ['value' => 'success']);
            if ($latestFile) {
                Setting::updateOrCreate(['key' => 'db_backup_last_file'], ['value' => $latestFile]);
            }

            $msg = $latestFile
                ? "Backup database berhasil dibuat ({$latestFile})."
                : 'Backup database berhasil dibuat.';
            if ($pruneResult['deleted'] > 0) {
                $msg .= " {$pruneResult['deleted']} file backup lama otomatis dihapus (maksimal {$maxFiles} file).";
            }
            LogHelper::success($request, 'Backup Database Berhasil', $msg);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'message' => $msg, 'file' => $latestFile]);
            }

            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            $now = Carbon::now('Asia/Jakarta')->format('d M Y H:i:s') . ' WIB';
            Setting::updateOrCreate(['key' => 'db_backup_last_run_at'], ['value' => $now]);
            Setting::updateOrCreate(['key' => 'db_backup_last_status'], ['value' => 'failed']);
            LogHelper::fail($request, 'Backup Database Error', $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Backup gagal: ' . $e->getMessage()], 500);
            }

            return back()->with('error', 'Backup gagal: ' . $e->getMessage());
        }
    }

    public function updateBackupSettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'db_backup_enabled' => ['nullable', 'boolean'],
            'db_backup_frequency' => ['nullable', 'in:monthly,yearly'],
            'db_backup_month' => ['required_if:db_backup_frequency,yearly', 'nullable', 'integer', 'min:1', 'max:12'],
            'db_backup_day' => ['required', 'integer', 'min:1', 'max:28'],
            'db_backup_time' => ['required', 'date_format:H:i'],
            'db_backup_max_files' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [
            'db_backup_frequency.in' => 'Frekuensi backup harus bulanan atau tahunan.',
            'db_backup_month.required_if' => 'Bulan backup tahunan wajib dipilih.',
            'db_backup_month.min' => 'Bulan backup minimal 1 (Januari).',
            'db_backup_month.max' => 'Bulan backup maksimal 12 (Desember).',
            'db_backup_day.required' => 'Tanggal backup wajib diisi.',
            'db_backup_day.min' => 'Tanggal backup minimal 1.',
            'db_backup_day.max' => 'Tanggal backup maksimal 28 agar valid di setiap bulan.',
            'db_backup_time.required' => 'Jam backup wajib diisi.',
            'db_backup_time.date_format' => 'Format jam backup harus HH:MM (contoh: 02:00).',
            'db_backup_max_files.integer' => 'Batas maksimal backup harus berupa angka.',
            'db_backup_max_files.min' => 'Batas maksimal backup minimal 1 file.',
            'db_backup_max_files.max' => 'Batas maksimal backup maksimal 100 file.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Update Jadwal Backup (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }

            return back()->withErrors($validator)->withInput();
        }

        $enabled = $request->boolean('db_backup_enabled') ? '1' : '0';
        $frequency = $request->input('db_backup_frequency') ?: 'monthly';
        $month = (string) max(1, min(12, (int) ($request->input('db_backup_month') ?? Setting::where('key', 'db_backup_month')->value('value') ?? 1)));
        $day = (string) (int) $request->db_backup_day;
        $time = $request->db_backup_time;
        $maxFiles = $request->filled('db_backup_max_files')
            ? (string) max(1, min(100, (int) $request->input('db_backup_max_files')))
            : (string) PruneOldBackups::configuredLimit();

        Setting::updateOrCreate(['key' => 'db_backup_enabled'], ['value' => $enabled]);
        Setting::updateOrCreate(['key' => 'db_backup_frequency'], ['value' => $frequency]);
        Setting::updateOrCreate(['key' => 'db_backup_month'], ['value' => $month]);
        Setting::updateOrCreate(['key' => 'db_backup_day'], ['value' => $day]);
        Setting::updateOrCreate(['key' => 'db_backup_time'], ['value' => $time]);
        Setting::updateOrCreate(['key' => 'db_backup_max_files'], ['value' => $maxFiles]);

        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        if ($enabled === '1') {
            $statusLabel = $frequency === 'yearly'
                ? "Aktif (Tahunan: setiap {$day} {$months[(int) $month]} pukul {$time} WIB)"
                : "Aktif (Bulanan: setiap tanggal {$day} pukul {$time} WIB)";
        } else {
            $statusLabel = 'Nonaktif';
        }
        LogHelper::success($request, 'Update Jadwal Backup Berhasil', "Admin mengatur auto-backup: {$statusLabel}");

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Pengaturan auto-backup berhasil disimpan.']);
        }

        return back()->with('success', "Pengaturan auto-backup berhasil disimpan ({$statusLabel}).");
    }

    public function deleteBackup(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'path' => ['required', 'string'],
        ], [
            'path.required' => 'Path file backup wajib diisi.',
        ]);

        if ($validator->fails()) {
            LogHelper::invalid($request, 'Hapus File Backup (Salah Isi)', $validator->errors());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors(), 'message' => $validator->errors()->first()], 422);
            }

            return back()->withErrors($validator);
        }

        $path = (string) $request->input('path');
        if (
            str_contains($path, '..')
            || str_starts_with($path, '/')
            || str_contains($path, '\\')
            || str_contains($path, "\0")
            || ! str_ends_with(strtolower($path), '.zip')
        ) {
            $msg = 'Path file backup tidak valid.';
            LogHelper::fail($request, 'Hapus File Backup Gagal', $msg);
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $allowedPaths = array_column($this->getBackupFiles(), 'path');
        if (! in_array($path, $allowedPaths, true)) {
            $msg = 'File backup tidak ditemukan.';
            LogHelper::fail($request, 'Hapus File Backup Gagal', $msg);
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 404);
            }

            return back()->with('error', $msg);
        }

        $disk = Storage::disk('backups');
        if (! $disk->delete($path)) {
            $msg = 'Gagal menghapus file backup.';
            LogHelper::fail($request, 'Hapus File Backup Gagal', $msg);
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 500);
            }

            return back()->with('error', $msg);
        }

        $fileName = basename($path);
        if (Setting::where('key', 'db_backup_last_file')->value('value') === $fileName) {
            $latestFile = $this->getBackupFiles()[0]['name'] ?? null;
            if ($latestFile) {
                Setting::updateOrCreate(['key' => 'db_backup_last_file'], ['value' => $latestFile]);
            } else {
                Setting::where('key', 'db_backup_last_file')->delete();
            }
        }

        $msg = "File backup ({$fileName}) berhasil dihapus.";
        LogHelper::success($request, 'Hapus File Backup Berhasil', $msg);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return back()->with('success', $msg);
    }

    public function pruneBackups(Request $request)
    {
        try {
            $maxFiles = PruneOldBackups::configuredLimit();
            $result = PruneOldBackups::prune($maxFiles);

            if ($result['deleted'] === 0) {
                $msg = "Jumlah backup ({$result['remaining']}) tidak melebihi batas {$maxFiles} file. Tidak ada file yang dihapus.";
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => true,
                        'deleted' => 0,
                        'remaining' => $result['remaining'],
                        'message' => $msg,
                    ]);
                }

                return back()->with('success', $msg);
            }

            $msg = "Berhasil menghapus {$result['deleted']} file backup lama (menyisakan {$result['remaining']} file terbaru).";
            LogHelper::success($request, 'Hapus Backup Lama Berhasil', $msg);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'deleted' => $result['deleted'],
                    'remaining' => $result['remaining'],
                    'message' => $msg,
                ]);
            }

            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            LogHelper::fail($request, 'Hapus Backup Lama Error', $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal menghapus backup lama: ' . $e->getMessage()], 500);
            }

            return back()->with('error', 'Gagal menghapus backup lama: ' . $e->getMessage());
        }
    }
}
