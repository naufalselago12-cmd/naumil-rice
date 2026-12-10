@extends('emails.layouts.naumil')

@section('title', 'Kode OTP Pembatalan Pesanan - Naumil Store')
@section('preheader', 'Kode OTP verifikasi pembatalan & pengembalian dana untuk pesanan #' . $order->order_number)
@section('header_subtitle', strtoupper($order->store->name ?? 'KULINER NUSANTARA & OPEN PO'))

@section('badge')
  <span style="display: inline-block; padding: 5px 12px; border-radius: 999px; background-color: #fff1f2; border: 1px solid #fecdd3; color: #be123c; font-size: 11px; font-weight: 800; letter-spacing: 0.6px; text-transform: uppercase;">
    VERIFIKASI PEMBATALAN PESANAN
  </span>
@endsection

@section('content')
  <h2 style="margin: 0 0 10px 0; font-size: 20px; font-weight: 800; color: #0f172a; line-height: 1.3;">
    Verifikasi Pembatalan &amp; Pengembalian Dana
  </h2>

  <p style="margin: 0 0 16px 0; font-size: 14px; color: #475569; line-height: 1.65;">
    Halo <strong style="color: #0f172a;">{{ $order->client->name ?? 'Pelanggan' }}</strong>,<br>
    Kami menerima permohonan pembatalan untuk pesanan <strong style="color: #be123c;">#{{ $order->order_number }}</strong>. Masukkan kode OTP 6 digit di bawah ini pada halaman verifikasi pembatalan:
  </p>

  <!-- OTP Highlight Card -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 20px 0;">
    <tr>
      <td align="center" style="background-color: #fff1f2; background-image: linear-gradient(135deg, #fff1f2 0%, #ffe4e6 100%); border: 2px dashed #fda4af; border-radius: 14px; padding: 22px 18px; text-align: center;">
        <div style="font-size: 11px; font-weight: 800; letter-spacing: 1px; text-transform: uppercase; color: #9f1239; margin-bottom: 8px;">
          Kode OTP Verifikasi Anda
        </div>
        <div class="otp-code-text" style="font-family: 'Courier New', Courier, monospace; font-size: 38px; font-weight: 800; letter-spacing: 10px; color: #881337; margin: 6px 0 10px 0; line-height: 1.1;">
          {{ $otp }}
        </div>
        <div style="font-size: 12px; font-weight: 600; color: #be123c;">
          Berlaku selama 10 menit &bull; Jangan berikan kode ini kepada siapa pun.
        </div>
      </td>
    </tr>
  </table>

  <!-- Refund Notice -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 18px 0;">
    <tr>
      <td style="background-color: #fffbeb; border: 1px solid #fde68a; border-left: 4px solid #f59e0b; border-radius: 10px; padding: 14px 16px; font-size: 13px; color: #78350f; line-height: 1.55;">
        <strong style="color: #92400e;">Informasi Penting Pengembalian Dana (H+1):</strong><br>
        Pengembalian dana untuk transaksi Midtrans / pembayaran online akan diproses pada <strong>H+1 hari kerja</strong> ke rekening bank yang Anda cantumkan di bawah ini. Notifikasi status transfer refund akan dikirimkan ke email ini.
      </td>
    </tr>
  </table>

  <!-- Order & Refund Details -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; margin: 18px 0;">
    <tr>
      <td style="padding: 16px 18px;">
        <div style="font-size: 11.5px; font-weight: 800; color: #9f1239; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 10px;">
          Rincian Pesanan &amp; Rekening Refund
        </div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size: 13px;">
          <tr>
            <td style="padding: 6px 0; color: #64748b; border-bottom: 1px dashed #e2e8f0;">Nomor Pesanan</td>
            <td style="padding: 6px 0; font-weight: 700; text-align: right; color: #be123c; font-family: 'Courier New', monospace; border-bottom: 1px dashed #e2e8f0;">{{ $order->order_number }}</td>
          </tr>
          <tr>
            <td style="padding: 6px 0; color: #64748b; border-bottom: 1px dashed #e2e8f0;">Total Pembayaran</td>
            <td style="padding: 6px 0; font-weight: 800; text-align: right; color: #059669; font-family: 'Courier New', monospace; border-bottom: 1px dashed #e2e8f0;">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</td>
          </tr>
          <tr>
            <td style="padding: 6px 0; color: #64748b; border-bottom: 1px dashed #e2e8f0;">Metode Bayar</td>
            <td style="padding: 6px 0; font-weight: 600; text-align: right; color: #0f172a; border-bottom: 1px dashed #e2e8f0;">{{ $order->payment_method }}</td>
          </tr>
          @if(!empty($bankDetails['bank_name']))
          <tr>
            <td style="padding: 6px 0; color: #64748b; border-bottom: 1px dashed #e2e8f0;">Bank Tujuan</td>
            <td style="padding: 6px 0; font-weight: 600; text-align: right; color: #0f172a; border-bottom: 1px dashed #e2e8f0;">{{ $bankDetails['bank_name'] }}</td>
          </tr>
          @endif
          @if(!empty($bankDetails['account_number']))
          <tr>
            <td style="padding: 6px 0; color: #64748b; border-bottom: 1px dashed #e2e8f0;">Nomor Rekening</td>
            <td style="padding: 6px 0; font-weight: 700; font-family: 'Courier New', monospace; text-align: right; color: #0f172a; border-bottom: 1px dashed #e2e8f0;">{{ $bankDetails['account_number'] }}</td>
          </tr>
          @endif
          @if(!empty($bankDetails['account_name']))
          <tr>
            <td style="padding: 6px 0; color: #64748b;">Nama Pemilik Rekening</td>
            <td style="padding: 6px 0; font-weight: 600; text-align: right; color: #0f172a;">{{ $bankDetails['account_name'] }}</td>
          </tr>
          @endif
        </table>
      </td>
    </tr>
  </table>

  <p style="margin: 0; font-size: 13px; color: #64748b; line-height: 1.55;">
    Jika Anda tidak merasa melakukan pembatalan pesanan ini, abaikan email ini atau segera hubungi admin Naumil Store.
  </p>
@endsection
