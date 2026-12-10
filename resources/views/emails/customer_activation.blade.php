@extends('emails.layouts.naumil')

@section('title', 'Aktivasi Akun Pelanggan Setia - Naumil Store')
@section('preheader', 'Aktifkan akun Pelanggan Setia Naumil Store Anda untuk mulai mengumpulkan Credit Points & menikmati promo eksklusif.')
@section('header_subtitle', 'PORTAL PELANGGAN SETIA')

@section('badge')
  <span style="display: inline-block; padding: 5px 12px; border-radius: 999px; background-color: #fffbeb; border: 1px solid #fde68a; color: #b45309; font-size: 11px; font-weight: 800; letter-spacing: 0.6px; text-transform: uppercase;">
    KONFIRMASI PENDAFTARAN
  </span>
@endsection

@section('content')
  <h2 style="margin: 0 0 10px 0; font-size: 20px; font-weight: 800; color: #0f172a; line-height: 1.3;">
    Halo, {{ $client->name }}!
  </h2>

  <p style="margin: 0 0 12px 0; font-size: 14px; color: #475569; line-height: 1.65;">
    Terima kasih telah bergabung bersama <strong style="color: #0f172a;">Naumil Store</strong>.
  </p>
  <p style="margin: 0 0 18px 0; font-size: 14px; color: #475569; line-height: 1.65;">
    Untuk mengaktifkan akun Pelanggan Setia Anda, mengumpulkan <strong>Credit Point</strong>, serta mempermudah pemesanan berikutnya, silakan klik tombol aktivasi di bawah ini:
  </p>

  <!-- Profile Details Card -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; margin: 18px 0 24px 0;">
    <tr>
      <td style="padding: 16px 18px;">
        <div style="font-size: 11.5px; font-weight: 800; color: #9f1239; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 10px;">
          Data Akun Terdaftar
        </div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size: 13.5px;">
          <tr>
            <td style="padding: 6px 0; color: #64748b; width: 38%; border-bottom: 1px dashed #e2e8f0;">Nama Lengkap</td>
            <td style="padding: 6px 0; font-weight: 700; color: #0f172a; text-align: right; border-bottom: 1px dashed #e2e8f0;">{{ $client->name }}</td>
          </tr>
          <tr>
            <td style="padding: 6px 0; color: #64748b; border-bottom: 1px dashed #e2e8f0;">Email Terdaftar</td>
            <td style="padding: 6px 0; font-weight: 700; color: #0f172a; text-align: right; border-bottom: 1px dashed #e2e8f0;">{{ $client->email }}</td>
          </tr>
          @if(!empty($client->whatsapp))
          <tr>
            <td style="padding: 6px 0; color: #64748b; border-bottom: 1px dashed #e2e8f0;">No. HP / WhatsApp</td>
            <td style="padding: 6px 0; font-weight: 700; color: #0f172a; text-align: right; font-family: 'Courier New', monospace; border-bottom: 1px dashed #e2e8f0;">{{ $client->whatsapp }}</td>
          </tr>
          @endif
          @if(!empty($client->address))
          <tr>
            <td style="padding: 6px 0; color: #64748b;">Alamat Lengkap</td>
            <td style="padding: 6px 0; font-weight: 600; color: #0f172a; text-align: right;">{{ $client->address }}</td>
          </tr>
          @endif
        </table>
      </td>
    </tr>
  </table>

  <!-- Primary CTA Button -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 6px 0 22px 0;">
    <tr>
      <td align="center">
        <a href="{{ $activationUrl }}" target="_blank" style="display: inline-block; padding: 14px 30px; background-color: #e11d48; background-image: linear-gradient(135deg, #e11d48 0%, #be123c 100%); color: #ffffff !important; text-decoration: none; font-weight: 800; font-size: 14.5px; border-radius: 12px; box-shadow: 0 6px 18px rgba(225, 29, 72, 0.3);">
          &#10003; Aktifkan Akun Sekarang
        </a>
      </td>
    </tr>
  </table>

  <p style="margin: 0 0 14px 0; font-size: 13px; color: #475569; line-height: 1.6;">
    Setelah akun aktif, Anda juga akan otomatis menerima notifikasi setiap kali status pesanan Anda sudah <strong style="color: #0f172a;">READY / Siap Saji</strong>.
  </p>

  <p style="margin: 0; font-size: 12px; color: #64748b; word-break: break-all; line-height: 1.55;">
    Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:<br>
    <a href="{{ $activationUrl }}" style="color: #be123c; text-decoration: underline;">{{ $activationUrl }}</a>
  </p>
@endsection

@section('footer_note')
  Email ini dikirim otomatis oleh sistem <strong>Naumil Store</strong> melalui domain <em>application@naumil.store</em>.
@endsection
