<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function showForgotForm()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        try {
            $status = Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            LogHelper::fail($request, 'Kirim Email Reset Password Gagal', "Gagal mengirim email reset ke {$request->email}: {$e->getMessage()}");

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Gagal mengirim email reset password. Periksa konfigurasi SMTP di server atau hubungi administrator.']);
        }

        if ($status === Password::RESET_LINK_SENT) {
            LogHelper::success($request, 'Kirim Tautan Reset Password', "Tautan reset password dikirim ke email {$request->email}.");

            return back()->with('status', 'Tautan reset password telah dikirim ke email Anda. Silakan periksa kotak masuk atau folder spam.');
        }

        if ($status === Password::RESET_THROTTLED) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Mohon tunggu beberapa saat sebelum meminta tautan reset password lagi.']);
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'Alamat email tersebut tidak terdaftar pada sistem kami.']);
    }

    public function showResetForm(Request $request, string $token)
    {
        $email = (string) $request->query('email', '');
        $user = $email !== '' ? User::where('email', $email)->first() : null;

        if (!$user || !Password::tokenExists($user, $token)) {
            return redirect()->route('password.request')
                ->withErrors(['email' => 'Tautan reset password tidak valid atau sudah kedaluwarsa. Silakan ajukan permintaan reset baru.']);
        }

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $email,
        ]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:6|confirmed',
        ], [
            'token.required' => 'Token reset password tidak valid.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            LogHelper::success($request, 'Reset Password Berhasil', "Password untuk akun dengan email {$request->email} berhasil diperbarui.");

            return redirect()->route('login')
                ->with('status', 'Password berhasil diperbarui! Silakan masuk menggunakan password baru Anda.');
        }

        if ($status === Password::INVALID_TOKEN) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Tautan reset password tidak valid atau sudah kedaluwarsa. Silakan ajukan permintaan reset baru.']);
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'Alamat email tersebut tidak terdaftar pada sistem kami.']);
    }
}
