@extends('emails.layouts.naumil')

@section('title', 'Konfirmasi Pembatalan & Pengembalian Dana - Naumil Store')
@section('preheader', 'Pesanan #' . $order->order_number . ' telah berhasil dibatalkan. Simak rincian pengembalian dana Anda.')
@section('header_subtitle', strtoupper($order->store->name ?? 'KULINER NUSANTARA & OPEN PO'))

@section('badge')
  <span style="display: inline-block; padding: 5px 12px; border-radius: 999px; background-color: #fee2e2; border: 1px solid #fecaca; color: #b91c1c; font-size: 11px; font-weight: 800; letter-spacing: 0.6px; text-transform: uppercase;">
    PESANAN BERHASIL DIBATALKAN
  </span>
@endsection

@section('content')
  <h2 style="margin: 0 0 10px 0; font-size: 20px; font-weight: 800; color: #0f172a; line-height: 1.3;">
    Permohonan Pembatalan Diterima
  </h2>

  <p style="margin: 0 0 16px 0; font-size: 14px; color: #475569; line-height: 1.65;">
    Halo <strong style="color: #0f172a;">{{ $order->client->name ?? 'Pelanggan' }}</strong>,<br>
    Pesanan Anda dengan nomor <strong style="color: #be123c;">#{{ $order->order_number }}</strong> telah berhasil dibatalkan.
  </p>

  @if($order->cancellation_reason)
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 14px 0;">
    <tr>
      <td style="background-color: #fff1f2; border: 1px solid #fecdd3; border-left: 4px solid #e11d48; border-radius: 10px; padding: 12px 15px; font-size: 13.5px; color: #334155;">
        <strong style="color: #9f1239;">Alasan Pembatalan:</strong> {{ $order->cancellation_reason }}
        @if($order->cancellation_remark)
          <br><span style="color: #64748b;">Catatan: {{ $order->cancellation_remark }}</span>
        @endif
      </td>
    </tr>
  </table>
  @endif

  @if($order->refund_bank_name || $order->refund_bank_account_number)
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 18px 0;">
    <tr>
      <td style="background-color: #ecfdf5; border: 1px solid #a7f3d0; border-left: 4px solid #10b981; border-radius: 12px; padding: 16px 18px; color: #065f46; font-size: 13.5px; line-height: 1.6;">
        <div style="font-size: 14px; font-weight: 800; color: #064e3b; margin-bottom: 6px;">
          Informasi Pengembalian Dana (Refund H+1)
        </div>
        Pengembalian dana sebesar <strong>Rp {{ number_format($order->total_amount, 0, ',', '.') }}</strong> akan diproses pada <strong>H+1 hari kerja</strong> ke rekening berikut:
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top: 10px; font-size: 13px;">
          <tr>
            <td style="padding: 3px 0; color: #047857; width: 40%;">Bank</td>
            <td style="padding: 3px 0; font-weight: 700; color: #064e3b; text-align: right;">{{ $order->refund_bank_name }}</td>
          </tr>
          <tr>
            <td style="padding: 3px 0; color: #047857;">Nomor Rekening</td>
            <td style="padding: 3px 0; font-weight: 700; color: #064e3b; text-align: right; font-family: 'Courier New', monospace;">{{ $order->refund_bank_account_number }}</td>
          </tr>
          <tr>
            <td style="padding: 3px 0; color: #047857;">Atas Nama</td>
            <td style="padding: 3px 0; font-weight: 700; color: #064e3b; text-align: right;">{{ $order->refund_bank_account_name }}</td>
          </tr>
        </table>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #047857;">
          Bukti transfer refund akan otomatis dikirimkan ke email ini setelah dana berhasil dikembalikan oleh admin.
        </p>
      </td>
    </tr>
  </table>
  @endif

  <!-- Cancelled Items Summary -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; margin: 18px 0;">
    <tr>
      <td style="padding: 16px 18px;">
        <div style="font-size: 11.5px; font-weight: 800; color: #9f1239; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 10px;">
          Ringkasan Pesanan yang Dibatalkan
        </div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size: 13px;">
          @foreach($order->items as $it)
          <tr>
            <td style="padding: 6px 0; color: #475569; border-bottom: 1px dashed #e2e8f0;">{{ $it->quantity }}x {{ $it->menu_name }}</td>
            <td style="padding: 6px 0; text-align: right; font-weight: 600; color: #0f172a; font-family: 'Courier New', monospace; border-bottom: 1px dashed #e2e8f0;">Rp {{ number_format($it->subtotal, 0, ',', '.') }}</td>
          </tr>
          @endforeach
          <tr>
            <td style="padding: 10px 0 2px 0; font-weight: 800; color: #0f172a; font-size: 14px;">Total Tagihan</td>
            <td style="padding: 10px 0 2px 0; text-align: right; font-weight: 800; color: #be123c; font-size: 14px; font-family: 'Courier New', monospace;">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</td>
          </tr>
        </table>
      </td>
    </tr>
  </table>

  <p style="margin: 0; font-size: 13px; color: #64748b; line-height: 1.6;">
    Terima kasih telah mengunjungi Naumil Store. Kami berharap dapat melayani pesanan Anda kembali di kesempatan berikutnya.
  </p>
@endsection

@section('footer_note')
  Email otomatis sistem Naumil Store &bull; Hubungi cabang toko jika Anda membutuhkan bantuan lebih lanjut.
@endsection
