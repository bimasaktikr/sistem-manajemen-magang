<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Portal Magang BPS Kota Malang</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
    @include('partials.pwa')
</head>

<body class="bg-gradient-to-br from-orange-50/40 via-gray-50 to-orange-50/30 min-h-screen text-gray-800 flex items-center justify-center p-4">

    <main class="w-full max-w-md bg-white p-7 sm:p-9 rounded-2xl shadow-xl border border-gray-100">
        <div class="mb-4">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 text-xs text-gray-500 hover:text-gray-800 font-medium transition">
                <i class="fa-solid fa-arrow-left text-[10px]" aria-hidden="true"></i>
                <span>Kembali ke Halaman Login</span>
            </a>
        </div>

        <div class="text-center mb-7">
            <img src="{{ asset('logo-bps-malang.png') }}" alt="Badan Pusat Statistik Kota Malang" class="h-12 sm:h-14 w-auto mx-auto mb-4 object-contain">
            <h1 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight">Buat Password Baru</h1>
            <p class="text-xs text-gray-500 mt-1.5">Masukkan password baru untuk akun Portal Magang BPS Anda</p>
        </div>

        @if($errors->any())
        <div class="bg-rose-50 border-l-4 border-rose-500 text-rose-700 px-4 py-3 rounded-xl text-xs font-medium mb-6 shadow-xs flex items-start gap-2.5" role="alert">
            <i class="fa-solid fa-circle-exclamation text-rose-600 text-sm mt-0.5 shrink-0" aria-hidden="true"></i>
            <span>{{ $errors->first() }}</span>
        </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="space-y-4" id="resetPasswordForm">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ old('email', $email) }}">

            <div>
                <span class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                    Email Akun
                </span>
                <div class="flex items-center justify-between gap-2 px-3.5 py-2.5 bg-gray-100 border border-gray-200 rounded-xl text-xs text-gray-700 select-none">
                    <div class="flex items-center gap-2 min-w-0">
                        <i class="fa-solid fa-envelope text-gray-400 shrink-0" aria-hidden="true"></i>
                        <span class="font-semibold truncate">{{ old('email', $email) }}</span>
                    </div>
                </div>
            </div>

            <div>
                <label for="password" class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                    Password Baru
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-gray-400 text-xs" aria-hidden="true">
                        <i class="fa-solid fa-lock"></i>
                    </span>
                    <input type="password" id="password" name="password"
                        class="block w-full pl-9 pr-11 py-2.5 bg-gray-50/70 border border-gray-200 rounded-xl text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500 focus:bg-white transition"
                        placeholder="Minimal 6 karakter"
                        minlength="6" required autofocus autocomplete="new-password">
                    <button type="button" onclick="toggleFieldVisibility('password', this)" aria-label="Tampilkan password baru"
                        class="cursor-pointer absolute inset-y-0 right-0 px-3.5 flex items-center text-gray-400 hover:text-gray-700 focus-visible:outline-2 focus-visible:outline-orange-500 rounded-r-xl">
                        <i class="fa-solid fa-eye text-xs" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div>
                <label for="password_confirmation" class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                    Konfirmasi Password Baru
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-gray-400 text-xs" aria-hidden="true">
                        <i class="fa-solid fa-lock"></i>
                    </span>
                    <input type="password" id="password_confirmation" name="password_confirmation"
                        class="block w-full pl-9 pr-11 py-2.5 bg-gray-50/70 border border-gray-200 rounded-xl text-xs text-gray-900 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-orange-500 focus:bg-white transition"
                        placeholder="Ulangi password baru"
                        minlength="6" required autocomplete="new-password">
                    <button type="button" onclick="toggleFieldVisibility('password_confirmation', this)" aria-label="Tampilkan konfirmasi password"
                        class="cursor-pointer absolute inset-y-0 right-0 px-3.5 flex items-center text-gray-400 hover:text-gray-700 focus-visible:outline-2 focus-visible:outline-orange-500 rounded-r-xl">
                        <i class="fa-solid fa-eye text-xs" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <button type="submit" id="btnSaveReset"
                class="cursor-pointer w-full min-h-[44px] py-3 px-4 rounded-xl shadow-md shadow-orange-200 font-bold text-xs text-white bg-orange-600 hover:bg-orange-700 disabled:opacity-70 disabled:cursor-not-allowed focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-600 transition active:scale-95 flex items-center justify-center gap-2">
                <i class="fa-solid fa-key text-xs" aria-hidden="true"></i>
                <span>Simpan Password Baru</span>
            </button>
        </form>
    </main>

    <script>
        function toggleFieldVisibility(inputId, btn) {
            const input = document.getElementById(inputId);
            const icon = btn?.querySelector('i');
            if (!input || !icon) return;
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            icon.classList.toggle('fa-eye', !isPassword);
            icon.classList.toggle('fa-eye-slash', isPassword);
        }

        const resetForm = document.getElementById('resetPasswordForm');
        const btnSave = document.getElementById('btnSaveReset');
        if (resetForm && btnSave) {
            resetForm.addEventListener('submit', function () {
                btnSave.disabled = true;
                btnSave.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-xs" aria-hidden="true"></i><span>Menyimpan...</span>';
            });
        }
    </script>

</body>
</html>
