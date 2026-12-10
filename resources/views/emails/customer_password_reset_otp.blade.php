@extends('emails.layouts.naumil')

@section('title', 'Kode OTP Reset Password - Naumil Store')
@section('preheader', 'Kode OTP 6 digit untuk mengatur ulang password akun Pelanggan Setia Naumil Store Anda.')
@section('header_subtitle', 'PORTAL PELANGGAN SETIA')

@section('badge')
  <span style="display: inline-block; padding: 5px 12px; border-radius: 999px; background-color: #fff1f2; border: 1px solid #fecdd3; color: #be123c; font-size: 11px; font-weight: 800; letter-spacing: 0.6px; text-transform: uppercase;">
    RESET PASSWORD AKUN
  </span>
@endsection

@section('content')
  <h2 style="margin: 0 0 10px 0; font-size: 20px; font-weight: 800; color: #0f172a; line-height: 1.3;">
    Permintaan Reset Password Akun
  </h2>

  <p style="margin: 0 0 16px 0; font-size: 14px; color: #475569; line-height: 1.65;">
    Halo <strong style="color: #0f172a;">{{ $client->name ?? 'Pelanggan Setia' }}</strong>,<br>
    Kami menerima permintaan untuk mengatur ulang password akun Pelanggan Setia Anda (<strong style="color: #0f172a;">{{ $client->email }}</strong>). Masukkan kode OTP 6 digit di bawah ini pada halaman Portal Pelanggan Setia:
  </p>

  <!-- OTP Highlight Card -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 22px 0;">
    <tr>
      <td align="center" style="background-color: #fff1f2; background-image: linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%); border: 2px dashed #fda4af; border-radius: 14px; padding: 22px 18px; text-align: center;">
        <div style="font-size: 11px; font-weight: 800; letter-spacing: 1px; text-transform: uppercase; color: #9f1239; margin-bottom: 8px;">
          Kode OTP Reset Password
        </div>
        <div class="otp-code-text" style="font-family: 'Courier New', Courier, monospace; font-size: 38px; font-weight: 800; letter-spacing: 10px; color: #881337; margin: 6px 0 10px 0; line-height: 1.1;">
          {{ $otp }}
        </div>
        <div style="font-size: 12px; font-weight: 600; color: #be123c;">
          Berlaku selama 10 menit &bull; Jangan bagikan kode ini kepada siapa pun.
        </div>
      </td>
    </tr>
  </table>

  <!-- Security Info Box -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 18px 0 0 0;">
    <tr>
      <td style="background-color: #fffbeb; border: 1px solid #fde68a; border-left: 4px solid #f59e0b; border-radius: 10px; padding: 14px 16px; font-size: 13px; color: #78350f; line-height: 1.55;">
        <strong style="color: #92400e;">Tips Keamanan:</strong><br>
        Tim Naumil Store tidak pernah meminta kode OTP atau password Anda. Jika Anda tidak merasa meminta reset password, silakan abaikan email ini &mdash; password akun Anda tetap aman dan tidak berubah.
      </td>
    </tr>
  </table>
@endsection
