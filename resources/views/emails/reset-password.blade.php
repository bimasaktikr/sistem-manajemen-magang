<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password Magang BPS Kota Malang</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#111827;-webkit-font-smoothing:antialiased;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f3f4f6;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e5e7eb;box-shadow:0 4px 20px rgba(15,23,42,0.06);">
                    <tr>
                        <td style="background-color:#1f3068;padding:28px 32px;text-align:left;">
                            <div style="font-size:19px;font-weight:800;color:#ffffff;line-height:1.3;letter-spacing:-0.01em;">
                                Badan Pusat Statistik Kota Malang
                            </div>
                        </td>
                    </tr>

                    <!-- Body Content -->
                    <tr>
                        <td style="padding:32px;">
                            <h1 style="margin:0 0 12px 0;font-size:20px;font-weight:800;color:#111827;line-height:1.3;">
                                Permintaan Reset Password
                            </h1>

                            <p style="margin:0 0 16px 0;font-size:14px;line-height:1.65;color:#374151;">
                                Halo <strong style="color:#111827;">{{ $userName }}</strong>,
                            </p>

                            <p style="margin:0 0 24px 0;font-size:14px;line-height:1.65;color:#374151;">
                                Kami menerima permintaan untuk mengatur ulang password akun Portal Magang BPS Kota Malang yang terdaftar dengan email <strong style="color:#111827;">{{ $email }}</strong>. Klik tombol di bawah ini untuk membuat password baru:
                            </p>

                            <!-- Primary CTA Button -->
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:0 0 24px 0;">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $resetUrl }}" target="_blank"
                                            style="display:inline-block;background-color:#ea580c;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;padding:14px 28px;border-radius:10px;letter-spacing:0.01em;">
                                            Reset Password Sekarang
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <!-- Expiry Notice Box -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 22px 0;background-color:#fffbeb;border:1px solid #fde68a;border-radius:10px;">
                                <tr>
                                    <td style="padding:14px 16px;font-size:12.5px;line-height:1.6;color:#92400e;">
                                        <strong>Masa berlaku tautan:</strong> Tautan reset password ini hanya aktif selama <strong>{{ $expireMinutes }} menit</strong>. Demi keamanan akun, jangan bagikan tautan ini kepada siapa pun.
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 24px 0;font-size:13px;line-height:1.65;color:#4b5563;">
                                Jika Anda tidak merasa mengajukan permintaan reset password, silakan abaikan email ini. Password akun Anda tetap aman dan tidak akan berubah.
                            </p>

                            <!-- Divider & Fallback Link -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-top:1px solid #e5e7eb;padding-top:18px;">
                                <tr>
                                    <td style="padding-top:16px;">
                                        <p style="margin:0 0 8px 0;font-size:11.5px;line-height:1.5;color:#6b7280;">
                                            Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:
                                        </p>
                                        <p style="margin:0;font-size:11.5px;line-height:1.5;word-break:break-all;background-color:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;">
                                            <a href="{{ $resetUrl }}" target="_blank" style="color:#1f3068;text-decoration:underline;">{{ $resetUrl }}</a>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#f9fafb;border-top:1px solid #e5e7eb;padding:18px 32px;text-align:center;">
                            <div style="font-size:12px;font-weight:700;color:#374151;margin-bottom:4px;">
                                Badan Pusat Statistik Kota Malang
                            </div>
                            <div style="font-size:11px;line-height:1.5;color:#6b7280;">
                                Email ini dikirim otomatis oleh sistem. Mohon tidak membalas email ini.
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
