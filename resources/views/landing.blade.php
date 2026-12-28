<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Magang BPS Kota Malang</title>
    <meta name="description"
        content="Bergabunglah dengan program magang eksklusif di BPS Kota Malang. Dapatkan pengalaman nyata mengolah data statistik nasional dan bangun portofolio profesional Anda.">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        bps: {
                            50: '#f0f7ff',
                            100: '#e0effe',
                            200: '#bae0fd',
                            500: '#0284c7',
                            600: '#0369a1',
                            700: '#075985',
                            800: '#0c4a6e',
                            900: '#0b2f5b',
                            dark: '#081f3d'
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    }
                }
            }
        }
    </script>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
    <style>
        [x-cloak] {
            display: none !important
        }
    </style>

    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
        }

        .hero-bg {
            background: radial-gradient(circle at top right, #f8fafc, #ffffff);
        }
    </style>
    @include('partials.pwa')
</head>

<body class="bg-slate-50 text-slate-800 antialiased selection:bg-bps-600 selection:text-white">

    <!-- ================= NAVBAR ================= -->
    <header class="fixed top-0 left-0 right-0 z-50 bg-white/90 backdrop-blur-md border-b border-slate-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16 sm:h-20">
                <a href="#beranda" class="flex items-center gap-3">
                    <img src="{{ asset('logo-bps-malang.png') }}" alt="Logo BPS Kota Malang"
                        class="h-8 sm:h-10 w-auto object-contain">
                </a>

                <nav class="hidden lg:flex items-center gap-8 text-xs font-bold text-slate-600 tracking-wide uppercase">
                    <a href="#beranda"
                        class="hover:text-bps-900 transition underline-offset-8 hover:underline">Beranda</a>
                    <a href="#keunggulan"
                        class="hover:text-bps-900 transition underline-offset-8 hover:underline">Mengapa BPS?</a>
                    <a href="#alur" class="hover:text-bps-900 transition underline-offset-8 hover:underline">Alur
                        Daftar</a>
                    <a href="#divisi"
                        class="hover:text-bps-900 transition underline-offset-8 hover:underline">Divisi</a>
                    <a href="#qa" class="hover:text-bps-900 transition underline-offset-8 hover:underline">Q&amp;A</a>
                    <a href="#testimoni" class="hover:text-bps-900 transition underline-offset-8 hover:underline">Kesan
                        Magang</a>
                </nav>

                <div class="hidden sm:flex items-center gap-3">
                    @auth
                        <a href="{{ $dashboardUrl ?? route('login') }}"
                            class="px-6 py-3 rounded-2xl bg-bps-900 hover:bg-black text-white text-sm font-bold shadow-lg transition flex items-center gap-2">
                            <i class="fa-solid fa-gauge"></i>
                            <span>Buka Dashboard</span>
                        </a>
                    @else
                        <a href="{{ route('login') }}"
                            class="text-slate-600 hover:text-bps-900 text-sm font-bold px-4">Masuk</a>
                        <a href="{{ route('register') }}"
                            class="px-6 py-3 rounded-2xl bg-bps-700 hover:bg-bps-800 text-white text-sm font-bold shadow-xl shadow-bps-700/20 transition active:scale-95">
                            Daftar Sekarang
                        </a>
                    @endauth
                </div>

                <button onclick="toggleMobileMenu()"
                    class="lg:hidden w-12 h-12 flex items-center justify-center rounded-2xl border border-slate-200 text-lg">
                    <i id="mobileMenuIcon" class="fa-solid fa-bars"></i>
                </button>
            </div>
        </div>
        <div id="mobileMenu" class="hidden lg:hidden border-t border-slate-200 bg-white px-6 py-8 space-y-6">
            <nav class="flex flex-col gap-6 text-base font-bold text-slate-600 uppercase">
                <a href="#beranda" onclick="toggleMobileMenu()">Beranda</a>
                <a href="#keunggulan" onclick="toggleMobileMenu()">Mengapa BPS?</a>
                <a href="#alur" onclick="toggleMobileMenu()">Cara Daftar</a>
                <a href="#divisi" onclick="toggleMobileMenu()">Pilihan Divisi</a>
                <a href="#qa" onclick="toggleMobileMenu()">Q&amp;A</a>
            </nav>
            <div class="pt-6 border-t border-slate-100">
                <a href="{{ route('register') }}"
                    class="block w-full py-4 rounded-2xl bg-bps-700 text-white text-center font-black text-base shadow-lg">Daftar
                    Magang Baru</a>
            </div>
        </div>
    </header>

    <!-- ================= HERO SECTION ================= -->
    <section id="beranda" class="pt-28 sm:pt-36 lg:pt-24 pb-16 lg:pb-12 lg:min-h-[100dvh] lg:flex lg:items-center hero-bg relative overflow-hidden">
        <div class="absolute top-0 right-0 w-1/3 h-full bg-bps-50/40 -skew-x-12 translate-x-1/4 -z-10"></div>
        <div class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                <div class="lg:col-span-6 space-y-6 text-center lg:text-left order-2 lg:order-1">
                    <h1 class="text-4xl sm:text-5xl lg:text-7xl font-black text-slate-900 leading-[1.1] tracking-tight">
                        BERKARYA DENGAN DATA BERTUMBUH DENGAN <span class="text-bps-600">MAKNA.</span>
                    </h1>

                    <div class="space-y-2 max-w-xl mx-auto lg:mx-0">
                        <p class="text-base sm:text-lg text-slate-600 leading-relaxed font-medium">
                            (Magang Asah Kompetensi, Inovatif, Nyata dalam Data)
                        </p>
                        <p class="text-base sm:text-lg text-slate-800 leading-relaxed font-extrabold">
                            Saatnya Cari #MAKNAmu bersama BPS Kota Malang disini.
                        </p>
                    </div>


                    <div class="flex flex-col sm:flex-row gap-4 justify-center lg:justify-start pt-2">
                        <a href="{{ route('register') }}"
                            class="px-8 py-4 rounded-2xl bg-bps-700 hover:bg-bps-800 text-white font-black text-sm shadow-2xl shadow-bps-700/40 transition-all hover:-translate-y-1 active:scale-95 flex items-center justify-center gap-2">
                            Mulai Magang Sekarang
                        </a>
                    </div>
        
                </div>
                <div class="lg:col-span-6 relative order-1 lg:order-2 flex items-center justify-center">
                    <img src="{{ asset('gedung-bps-sketch.png') }}" width="1136" height="914" fetchpriority="high"
                        alt="Sketsa Gedung BPS Kota Malang"
                        class="w-full max-w-md lg:max-w-xl h-auto object-contain transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:scale-[1.02]">
                </div>
            </div>
        </div>
    </section>

    <!-- ================= STATISTIK PENDAFTARAN ================= -->
    <section id="statistik" aria-labelledby="statistik-heading" class="py-12 sm:py-16 bg-bps-900 text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
                <div class="lg:col-span-4 space-y-2 text-center lg:text-left">
                    <h2 id="statistik-heading" class="text-2xl sm:text-3xl font-black tracking-tight text-white">
                        Statistik Pendaftaran
                    </h2>
                    <p class="text-sm text-slate-300 leading-relaxed font-medium">
                        Rekapitulasi jumlah peserta yang mendaftar, diterima, dan ditolak pada portal magang BPS Kota Malang.
                    </p>
                </div>

                <dl class="lg:col-span-8 grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-white/15 bg-white/5 rounded-2xl border border-white/10">
                    <div class="p-6 sm:px-8 text-center sm:text-left">
                        <dt class="text-xs font-bold uppercase tracking-wider text-bps-200">
                            Pendaftar
                        </dt>
                        <dd class="mt-2 flex items-baseline justify-center sm:justify-start gap-2">
                            <span class="text-3xl sm:text-4xl font-black tabular-nums text-white">
                                {{ number_format($totalPendaftar ?? 0, 0, ',', '.') }}
                            </span>
                            <span class="text-sm font-semibold text-slate-300">Orang</span>
                        </dd>
                        <p class="mt-1 text-xs text-slate-300">
                            Total peserta yang mengajukan magang
                        </p>
                    </div>

                    <div class="p-6 sm:px-8 text-center sm:text-left">
                        <dt class="text-xs font-bold uppercase tracking-wider text-bps-200">
                            Diterima
                        </dt>
                        <dd class="mt-2 flex items-baseline justify-center sm:justify-start gap-2">
                            <span class="text-3xl sm:text-4xl font-black tabular-nums text-white">
                                {{ number_format($totalDiterima ?? 0, 0, ',', '.') }}
                            </span>
                            <span class="text-sm font-semibold text-slate-300">Orang</span>
                        </dd>
                        <p class="mt-1 text-xs text-slate-300">
                            Peserta yang lolos seleksi divisi
                        </p>
                    </div>

                    <div class="p-6 sm:px-8 text-center sm:text-left">
                        <dt class="text-xs font-bold uppercase tracking-wider text-bps-200">
                            Ditolak
                        </dt>
                        <dd class="mt-2 flex items-baseline justify-center sm:justify-start gap-2">
                            <span class="text-3xl sm:text-4xl font-black tabular-nums text-white">
                                {{ number_format($totalDitolak ?? 0, 0, ',', '.') }}
                            </span>
                            <span class="text-sm font-semibold text-slate-300">Orang</span>
                        </dd>
                        <p class="mt-1 text-xs text-slate-300">
                            Pengajuan yang belum disetujui
                        </p>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <!-- ================= MENGAPA HARUS DI BPS? ================= -->
    <section id="keunggulan" class="py-20 sm:py-24 bg-white border-y border-slate-100">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-center">
                <div class="lg:col-span-5 flex justify-center">
                    <img src="{{ asset('makna-ilustrasi.png') }}" width="900" height="367"
                        class="w-full max-w-md lg:max-w-full h-auto object-contain"
                        alt="Ilustrasi Kolaborasi Peserta Magang">
                </div>
                <div class="lg:col-span-7 space-y-4 text-center lg:text-left">
                    <h2 class="text-3xl sm:text-5xl font-black text-slate-900 tracking-tight leading-tight">
                        MAKNA TERGAPAI<br><span class="text-bps-600">PENGALAMAN KERJA JADI BERMAKNA</span>
                    </h2>
                    <p class="text-slate-600 text-base sm:text-lg leading-relaxed font-medium max-w-2xl mx-auto lg:mx-0">
                        BPS Kota Malang membuka ruang untuk mengembangkan potensi, berkolaborasi, dan menciptakan pengalaman bermakna dalam data.
                    </p>
                </div>
            </div>

            <div class="mt-12 lg:mt-16 grid grid-cols-1 sm:grid-cols-3 gap-6">
                <div
                    class="p-6 rounded-2xl bg-slate-50 border border-slate-100 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:bg-white hover:shadow-xl hover:border-bps-200 group">
                    <div
                        class="w-12 h-12 rounded-2xl bg-bps-100 text-bps-700 flex items-center justify-center mb-4 group-hover:bg-bps-700 group-hover:text-white transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                        aria-hidden="true">
                        <i class="fa-solid fa-chart-simple text-xl"></i>
                    </div>
                    <h3 class="font-bold text-slate-900 mb-2">Portfolio</h3>
                    <p class="text-xs text-slate-600 leading-relaxed">Gunakan data asli nasional untuk proyek
                        akhir atau laporan magangmu.</p>
                </div>
                <div
                    class="p-6 rounded-2xl bg-slate-50 border border-slate-100 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:bg-white hover:shadow-xl hover:border-bps-200 group">
                    <div
                        class="w-12 h-12 rounded-2xl bg-teal-100 text-teal-700 flex items-center justify-center mb-4 group-hover:bg-teal-700 group-hover:text-white transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                        aria-hidden="true">
                        <i class="fa-solid fa-user-group text-xl"></i>
                    </div>
                    <h3 class="font-bold text-slate-900 mb-2">Networking Kuat</h3>
                    <p class="text-xs text-slate-600 leading-relaxed">Berinteraksi dengan para ahli statistik,
                        developer, dan pimpinan instansi.</p>
                </div>
                <div
                    class="p-6 rounded-2xl bg-slate-50 border border-slate-100 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:bg-white hover:shadow-xl hover:border-bps-200 group">
                    <div
                        class="w-12 h-12 rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center mb-4 group-hover:bg-rose-700 group-hover:text-white transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                        aria-hidden="true">
                        <i class="fa-solid fa-certificate text-xl"></i>
                    </div>
                    <h3 class="font-bold text-slate-900 mb-2">Sertifikat Resmi</h3>
                    <p class="text-xs text-slate-600 leading-relaxed">Validasi resmi dari instansi pemerintah
                        untuk CV masa depanmu.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ================= ALUR PENDAFTARAN ================= -->
    <section id="alur" class="py-20 sm:py-24 bg-slate-50 border-b border-slate-200/70">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-start">
                <div class="lg:col-span-4 lg:sticky lg:top-28 space-y-5 text-center lg:text-left">
                    <h2 class="text-3xl sm:text-4xl font-black text-slate-900 tracking-tight leading-tight">
                        Alur Pendaftaran <span class="text-bps-600">Magang.</span>
                    </h2>
                    <p class="text-sm sm:text-base text-slate-600 leading-relaxed font-medium">
                        Seluruh proses pendaftaran, pengecekan kuota, hingga penerbitan sertifikat dilakukan dalam satu portal.
                    </p>
                </div>

                <ol class="lg:col-span-8 space-y-4">
                    <li class="flex items-start gap-4 sm:gap-5 p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:border-bps-200 hover:shadow-md">
                        <span class="shrink-0 w-9 h-9 rounded-full bg-bps-600 text-white font-black text-sm flex items-center justify-center">01</span>
                        <div class="space-y-1">
                            <h3 class="text-base font-extrabold text-slate-900">Buat Akun &amp; Lengkapi Biodata</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Registrasi menggunakan username dan email, lalu isi data diri (asal kampus/sekolah, jurusan, nomor WhatsApp) beserta berkas CV, portofolio, dan surat pengantar.
                            </p>
                        </div>
                    </li>

                    <li class="flex items-start gap-4 sm:gap-5 p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:border-bps-200 hover:shadow-md">
                        <span class="shrink-0 w-9 h-9 rounded-full bg-bps-600 text-white font-black text-sm flex items-center justify-center">02</span>
                        <div class="space-y-1">
                            <h3 class="text-base font-extrabold text-slate-900">Pilih Divisi &amp; Cek Kuota Periode</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Pilih divisi penempatan sesuai jurusan atau minat, tentukan tanggal mulai dan selesai magang untuk mengecek sisa kuota, lalu ajukan secara mandiri maupun berkelompok.
                            </p>
                        </div>
                    </li>

                    <li class="flex items-start gap-4 sm:gap-5 p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:border-bps-200 hover:shadow-md">
                        <span class="shrink-0 w-9 h-9 rounded-full bg-bps-600 text-white font-black text-sm flex items-center justify-center">03</span>
                        <div class="space-y-1">
                            <h3 class="text-base font-extrabold text-slate-900">Seleksi &amp; Persetujuan Divisi</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Pegawai divisi tujuan meninjau berkas dan ketersediaan kuota. Status persetujuan atau usulan penyesuaian jadwal dapat dipantau langsung melalui portal pendaftaran.
                            </p>
                        </div>
                    </li>

                    <li class="flex items-start gap-4 sm:gap-5 p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:border-bps-200 hover:shadow-md">
                        <span class="shrink-0 w-9 h-9 rounded-full bg-bps-600 text-white font-black text-sm flex items-center justify-center">04</span>
                        <div class="space-y-1">
                            <h3 class="text-base font-extrabold text-slate-900">Pelaksanaan Magang</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Setelah disetujui, akunmu aktif sebagai peserta magang untuk melakukan presensi harian, mencatat logbook kegiatan, dan mengunggah progres bulanan.
                            </p>
                        </div>
                    </li>

                    <li class="flex items-start gap-4 sm:gap-5 p-5 sm:p-6 rounded-2xl bg-white border border-slate-200/80 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:border-bps-200 hover:shadow-md">
                        <span class="shrink-0 w-9 h-9 rounded-full bg-bps-600 text-white font-black text-sm flex items-center justify-center">05</span>
                        <div class="space-y-1">
                            <h3 class="text-base font-extrabold text-slate-900">Selesai &amp; Unduh Sertifikat Resmi</h3>
                            <p class="text-sm text-slate-600 leading-relaxed">
                                Setelah masa magang selesai dan progres disetujui pembimbing divisi, sertifikat resmi BPS Kota Malang tersedia untuk diunduh dari halaman riwayat akunmu.
                            </p>
                        </div>
                    </li>
                </ol>
            </div>
        </div>
    </section>

    <!-- ================= DIVISI SECTION ================= -->
    <section id="divisi" class="py-24 bg-slate-900 relative overflow-hidden">
        <div
            class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')] opacity-20">
        </div>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <div class="text-center max-w-3xl mx-auto mb-16 space-y-4">
                <h2 class="text-3xl sm:text-5xl font-black text-white tracking-tight">Temukan Area Fokusmu.</h2>
                <p class="text-slate-400 text-lg">Pilih penempatan divisi yang paling sesuai dengan passion dan jurusan
                    studimu.</p>
            </div>

            {{-- Kartu divisi berjejer dengan deskripsi & kuota dari database --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                @forelse($divisis as $divisi)
                    @php
                        $kuota = max(0, (int) $divisi->quota);
                    @endphp
                    <article
                        class="bg-white rounded-2xl border border-slate-200/80 p-6 sm:p-7 flex flex-col justify-between transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:-translate-y-1 hover:shadow-xl">
                        <div>
                            <h3 class="text-lg font-extrabold text-slate-900 leading-snug mb-3">
                                {{ $divisi->name }}
                            </h3>

                            <p class="text-sm text-slate-600 leading-relaxed mb-5">
                                {{ $divisi->description ?: 'Deskripsi tugas divisi belum diisi.' }}
                            </p>
                        </div>

                        <div class="pt-4 border-t border-slate-100 space-y-4">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-slate-500">Kuota</span>
                                <span
                                    class="inline-flex items-center px-3 py-1 rounded-full font-bold bg-bps-50 text-bps-700 border border-bps-200">
                                    {{ $kuota }} Orang
                                </span>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="col-span-full rounded-2xl border border-slate-700 bg-slate-800/60 p-10 text-center">
                        <p class="text-sm font-medium text-slate-300">Belum ada divisi aktif yang dibuka saat ini.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    <!-- ================= Q&A SECTION ================= -->
    <section id="qa" class="py-20 sm:py-24 bg-slate-50 border-b border-slate-200/70">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-2xl mx-auto mb-12 space-y-3">
                <h2 class="text-3xl sm:text-4xl font-black text-slate-900 tracking-tight">
                    Q&A
                </h2>
                <p class="text-sm sm:text-base text-slate-600 font-medium">
                    Jawaban singkat seputar pendaftaran, kuota divisi, dan pelaksanaan magang di BPS Kota Malang.
                </p>
            </div>

            @php
                $qaItems = [
                    [
                        'q' => 'Apakah pendaftaran magang bisa dilakukan secara berkelompok?',
                        'a' => 'Ya. Kamu bisa mendaftar mandiri maupun berkelompok dalam satu pengajuan. Pastikan setiap rekan sudah membuat akun dan melengkapi profil, lalu tambahkan akun rekan melalui username atau email saat menentukan periode magang selama sisa kuota divisi mencukupi.',
                    ],
                    [
                        'q' => 'Berkas apa saja yang perlu disiapkan sebelum mendaftar?',
                        'a' => 'Setelah registrasi akun, lengkapi biodata (asal kampus/sekolah, jurusan, nomor WhatsApp) lalu unggah CV, surat pengantar dari kampus atau sekolah, serta portofolio (opsional) melalui halaman profil pendaftaran.',
                    ],
                    [
                        'q' => 'Apa saja kegiatan wajib peserta selama masa magang?',
                        'a' => 'Peserta magang aktif melakukan presensi harian (masuk dan pulang di kantor BPS Kota Malang), mengisi logbook kegiatan harian, dan mengunggah berkas progres bulanan untuk ditinjau pembimbing.',
                    ],
                    [
                        'q' => 'Apakah magang di BPS Kota Malang berbayar atau mendapatkan uang saku?',
                        'a' => 'Program magang di BPS Kota Malang tidak dipungut biaya dan tidak disertai uang saku (unpaid). Peserta akan mendapatkan pengalaman kerja langsung bersama tim statistik, bimbingan dari pegawai divisi, serta sertifikat resmi dari BPS Kota Malang setelah menyelesaikan program.',
                    ],
                ];
            @endphp

            <div x-data="{ open: 0 }" class="space-y-3">
                @foreach($qaItems as $idx => $item)
                    <div class="rounded-2xl bg-white border border-slate-200/80 overflow-hidden transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                        :class="open === {{ $idx }} ? 'border-bps-200 shadow-sm' : ''">
                        <button type="button"
                            @click="open = open === {{ $idx }} ? null : {{ $idx }}"
                            :aria-expanded="open === {{ $idx }}"
                            aria-controls="qa-panel-{{ $idx }}"
                            class="cursor-pointer w-full px-5 sm:px-6 py-4 sm:py-5 text-left flex items-center justify-between gap-4 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-bps-600">
                            <span class="text-sm sm:text-base font-bold text-slate-900 leading-snug">
                                {{ $item['q'] }}
                            </span>
                            <span class="shrink-0 w-8 h-8 rounded-full bg-slate-100 text-slate-700 flex items-center justify-center transition-transform duration-300"
                                :class="open === {{ $idx }} ? 'rotate-180 bg-bps-50 text-bps-700' : ''"
                                aria-hidden="true">
                                <i class="fa-solid fa-chevron-down text-xs"></i>
                            </span>
                        </button>
                        <div id="qa-panel-{{ $idx }}" x-show="open === {{ $idx }}" x-cloak
                            class="px-5 sm:px-6 pb-5 pt-0 text-sm text-slate-600 leading-relaxed border-t border-slate-100">
                            <p class="pt-4">{{ $item['a'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ================= TESTIMONI ================= -->
    <section id="testimoni" class="py-24 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-16 items-center">
                <div class="lg:col-span-1 space-y-6 text-center lg:text-left">
                    <h2 class="text-3xl sm:text-4xl font-black text-slate-900 leading-tight tracking-tight">Kesan Magang di
                        <br>BPS Kota Malang</h2>
                    <p class="text-slate-500 font-medium">Bukan hanya kata kami, tapi kata mereka yang sudah
                        membuktikannya.</p>
                </div>
                <div class="lg:col-span-2 space-y-6">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                        <div
                            class="p-8 rounded-3xl bg-slate-50 border border-slate-100 hover:shadow-xl transition relative">
                            <i class="fa-solid fa-quote-right absolute top-8 right-8 text-4xl text-slate-200"></i>
                            <div class="flex text-amber-400 gap-1 mb-4"><i class="fa-solid fa-star"></i><i
                                    class="fa-solid fa-star"></i><i class="fa-solid fa-star"></i><i
                                    class="fa-solid fa-star"></i><i class="fa-solid fa-star"></i></div>
                            <p class="text-sm font-bold text-slate-700 leading-relaxed mb-6">"Saya belajar bagaimana
                                data mentah dari survei diolah dan sangat membuka wawasan saya
                                tentang dunia statistik pemerintah."</p>
                             <div class="flex items-center gap-4">
                                <div>
                                    <p class="text-sm font-bold text-black">Mikael</p>
                                    <p class="text-[10px] text-bps-300 font-bold uppercase">Universitas Brawijaya</p>
                                </div>
                            </div>
                        </div>
                        <div class="p-8 rounded-3xl bg-bps-900 text-white hover:shadow-xl transition relative">
                            <i class="fa-solid fa-quote-right absolute top-8 right-8 text-4xl text-bps-800"></i>
                            <div class="flex text-amber-400 gap-1 mb-4"><i class="fa-solid fa-star"></i><i
                                    class="fa-solid fa-star"></i><i class="fa-solid fa-star"></i><i
                                    class="fa-solid fa-star"></i><i class="fa-solid fa-star"></i></div>
                            <p class="text-sm font-bold text-slate-100 leading-relaxed mb-6">"Mengerti cara kerja di Badan Pusat Statistika, mendapatkan bimbingan dari mentor, pengalaman dan portofolio yang bagus"</p>
                            <div class="flex items-center gap-4">
                                <div>
                                    <p class="text-sm font-bold text-white">Zahra Nabilah</p>
                                    <p class="text-[10px] text-bps-300 font-bold uppercase">SMKN 4 Malang</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ================= CTA SECTION ================= -->
    <section class="py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="rounded-[4rem] bg-bps-700 py-16 px-8 sm:px-24 text-center text-white relative overflow-hidden shadow-2xl">
                <div
                    class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/circuit-board.png')] opacity-10">
                </div>
                <div class="relative z-10 max-w-3xl mx-auto space-y-10">
                    <h2 class="text-4xl sm:text-6xl font-black tracking-tight leading-tight">Kursi Terbatas. <br>Amankan
                        Posisimu Sekarang!</h2>
                    <p class="text-bps-100 text-lg sm:text-xl font-medium">Jangan lewatkan kesempatan emas untuk
                        membangun karirmu di BPS Kota Malang batch ini.</p>
                    <div class="flex flex-col sm:flex-row gap-6 justify-center">
                        <a href="{{ route('register') }}"
                            class="px-12 py-5 rounded-[2rem] bg-white text-bps-900 font-black text-sm hover:scale-105 active:scale-95 transition shadow-[0_15px_30px_rgba(255,255,255,0.3)]">Daftar
                            Magang Baru</a>
                        <a href="#alur"
                            class="px-12 py-5 rounded-[2rem] border-2 border-white/40 text-white font-bold text-sm hover:bg-white/10 transition">Lihat
                            Alur Pendaftaran</a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ================= FOOTER ================= -->
    <footer class="bg-white border-t border-slate-200 pt-20 pb-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-16 mb-20">
                <div class="md:col-span-6 space-y-8">
                    <img src="{{ asset('logo-bps-malang.png') }}" alt="Logo BPS" class="h-12">
                    <p class="text-sm text-slate-500 max-w-md leading-relaxed font-medium">BPS Kota Malang berkomitmen
                        melahirkan talenta data berkualitas yang mampu bersaing di era industri 4.0 melalui program
                        bimbingan magang profesional.</p>
                    <div class="flex gap-4">
                        <a href="#"
                            class="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center text-slate-400 hover:bg-bps-600 hover:text-white transition"><i
                                class="fa-brands fa-instagram"></i></a>
                        <a href="#"
                            class="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center text-slate-400 hover:bg-bps-600 hover:text-white transition"><i
                                class="fa-brands fa-facebook"></i></a>
                        <a href="#"
                            class="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center text-slate-400 hover:bg-bps-600 hover:text-white transition"><i
                                class="fa-brands fa-youtube"></i></a>
                    </div>
                </div>
                <div class="md:col-span-3 space-y-6">
                    <h4 class="text-[10px] font-black uppercase text-slate-400 tracking-[0.2em]">Navigasi Utama</h4>
                    <ul class="space-y-4 text-sm font-bold text-slate-700">
                        <li><a href="#beranda" class="hover:text-bps-600 transition">Beranda</a></li>
                        <li><a href="#keunggulan" class="hover:text-bps-600 transition">Mengapa Memilih Kami?</a></li>
                        <li><a href="#divisi" class="hover:text-bps-600 transition">Pilihan Divisi</a></li>
                        <li><a href="#testimoni" class="hover:text-bps-600 transition">Kesan Peserta</a></li>
                    </ul>
                </div>
                <div class="md:col-span-3 space-y-6">
                    <h4 class="text-[10px] font-black uppercase text-slate-400 tracking-[0.2em]">Hubungi Kami</h4>
                    <div class="space-y-4">
                        <p class="text-sm text-slate-600 leading-relaxed">Jl. Jend. A. Yani No. 5, Blimbing, Kota Malang
                        </p>
                        <p class="text-sm font-black text-bps-700">bps3573@bps.go.id</p>
                        <p class="text-sm font-black text-slate-900">+62 341 491325</p>
                    </div>
                </div>
            </div>
            <div class="pt-10 border-t border-slate-100 text-center">
                <p class="text-xs font-bold text-slate-400 uppercase tracking-widest">&copy; {{ date('Y') }} Badan Pusat
                    Statistik Kota Malang. Terus Melayani dengan Data.</p>
            </div>
        </div>
    </footer>

    <script>
        function toggleMobileMenu() {
            const menu = document.getElementById('mobileMenu');
            const icon = document.getElementById('mobileMenuIcon');
            menu.classList.toggle('hidden');
            icon.className = menu.classList.contains('hidden') ? 'fa-solid fa-bars' : 'fa-solid fa-xmark';
        }
    </script>
</body>

</html>