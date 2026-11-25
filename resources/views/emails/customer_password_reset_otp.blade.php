<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kode OTP Reset Password Pelanggan Setia</title>
  <style>
    body {
      margin: 0;
      padding: 0;
      background-color: #f8fafc;
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      color: #1e293b;
      line-height: 1.6;
    }
    .wrapper {
      width: 100%;
      background-color: #f8fafc;
      padding: 30px 10px;
    }
    .container {
      max-width: 560px;
      margin: 0 auto;
      background-color: #ffffff;
      border-radius: 14px;
      overflow: hidden;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.06);
      border: 1px solid #e2e8f0;
    }
    .header {
      background: linear-gradient(135deg, #881337 0%, #be123c 100%);
      padding: 28px 25px;
      text-align: center;
      color: #ffffff;
    }
    .brand-title {
      font-size: 22px;
      font-weight: 800;
      margin: 0;
      color: #ffffff;
    }
    .brand-subtitle {
      font-size: 12px;
      color: #fecdd3;
      margin: 4px 0 0 0;
      text-transform: uppercase;
      letter-spacing: 1px;
    }
    .content {
      padding: 30px 25px;
    }
    .otp-card {
      background: linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%);
      border: 2px dashed #fda4af;
      border-radius: 12px;
      padding: 22px 20px;
      text-align: center;
      margin: 22px 0;
    }
    .otp-code {
      font-family: 'Courier New', Courier, monospace;
      font-size: 38px;
      font-weight: 800;
      letter-spacing: 10px;
      color: #881337;
      margin: 10px 0;
    }
    .security-note {
      background-color: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 14px 16px;
      font-size: 13px;
      color: #475569;
      margin: 20px 0;
    }
    .footer {
      background-color: #f8fafc;
      padding: 20px 25px;
      text-align: center;
      font-size: 12px;
      color: #64748b;
      border-top: 1px solid #e2e8f0;
    }
  </style>
</head>
<body>
  <div class="wrapper">
    <div class="container">
      <div class="header">
        <h1 class="brand-title">Naumil Store</h1>
        <p class="brand-subtitle">Portal Pelanggan Setia</p>
      </div>

      <div class="content">
        <h2 style="font-size: 19px; font-weight: 700; color: #0f172a; margin-top: 0;">
          Permintaan Reset Password Akun
        </h2>
        <p style="font-size: 14px; color: #475569;">
          Halo <strong>{{ $client->name ?? 'Pelanggan Setia' }}</strong>,<br>
          Kami menerima permintaan untuk mengatur ulang password akun Pelanggan Setia Anda (<strong>{{ $client->email }}</strong>). Masukkan kode OTP 6 digit di bawah ini pada halaman Portal Pelanggan Setia:
        </p>

        <div class="otp-card">
          <small style="color: #881337; font-weight: 700; text-transform: uppercase; font-size: 11px; letter-spacing: 0.5px;">Kode OTP Reset Password</small>
          <div class="otp-code">{{ $otp }}</div>
          <small style="color: #be123c; font-size: 12px; font-weight: 600;">
            Berlaku selama 10 menit. Jangan bagikan kode ini kepada siapa pun.
          </small>
        </div>

        <div class="security-note">
          <strong>Tips Keamanan:</strong><br>
          Tim Naumil Store tidak pernah meminta kode OTP atau password Anda. Jika Anda tidak merasa meminta reset password, silakan abaikan email ini &mdash; password akun Anda tetap aman dan tidak berubah.
        </div>
      </div>

      <div class="footer">
        &copy; {{ date('Y') }} Naumil Store. Seluruh hak cipta dilindungi.<br>
        Email otomatis sistem &bull; Mohon tidak membalas email ini secara langsung.
      </div>
    </div>
  </div>
</body>
</html>
