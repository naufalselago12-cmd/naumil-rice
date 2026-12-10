@extends('emails.layouts.naumil')

@section('title', 'Pesanan Anda Sudah Ready! - Naumil Store')
@section('preheader', 'Pesanan #' . $order->order_number . ' sudah selesai dimasak dan siap diambil / diantarkan.')
@section('header_subtitle', strtoupper($order->store->name ?? 'CABANG NAUMIL STORE'))

@section('badge')
  <span style="display: inline-block; padding: 5px 12px; border-radius: 999px; background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; font-size: 11px; font-weight: 800; letter-spacing: 0.6px; text-transform: uppercase;">
    ORDER READY &bull; SIAP SAJI
  </span>
@endsection

@section('content')
  <!-- Ready Announcement Banner -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 20px 0;">
    <tr>
      <td align="center" style="background-color: #ecfdf5; border: 1px solid #6ee7b7; border-radius: 14px; padding: 16px 18px; text-align: center;">
        <div style="font-size: 16px; font-weight: 800; color: #065f46; margin: 0 0 4px 0;">
          Menu Anda Telah Ready / Siap!
        </div>
        <div style="font-size: 13px; color: #047857;">
          Pesanan Anda telah selesai dimasak fresh dan dipacking oleh dapur cabang.
        </div>
      </td>
    </tr>
  </table>

  <h2 style="margin: 0 0 10px 0; font-size: 19px; font-weight: 800; color: #0f172a;">
    Halo, {{ $order->client->name ?? 'Pelanggan Setia' }}!
  </h2>

  <p style="margin: 0 0 18px 0; font-size: 14px; color: #475569; line-height: 1.65;">
    Kabar gembira! Pesanan Anda dengan nomor <strong style="color: #be123c;">#{{ $order->order_number }}</strong> di <strong style="color: #0f172a;">{{ $order->store->name }}</strong> saat ini telah berstatus <strong style="color: #047857;">ORDER READY</strong> dan siap untuk diambil / diantarkan sesuai instruksi pesanan.
  </p>

  <!-- Order Summary Card -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; margin: 18px 0 22px 0;">
    <tr>
      <td style="padding: 16px 18px;">
        <div style="font-size: 11.5px; font-weight: 800; color: #9f1239; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 10px;">
          Ringkasan Pesanan
        </div>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size: 13.5px; margin-bottom: 14px;">
          <tr>
            <td style="padding: 5px 0; color: #64748b; width: 38%;">Nomor Pesanan</td>
            <td style="padding: 5px 0; font-weight: 800; color: #be123c; text-align: right; font-family: 'Courier New', monospace;">{{ $order->order_number }}</td>
          </tr>
          <tr>
            <td style="padding: 5px 0; color: #64748b;">Cabang Dapur</td>
            <td style="padding: 5px 0; font-weight: 700; color: #0f172a; text-align: right;">{{ $order->store->name }}</td>
          </tr>
          <tr>
            <td style="padding: 5px 0; color: #64748b;">Metode Pembayaran</td>
            <td style="padding: 5px 0; font-weight: 600; color: #0f172a; text-align: right;">
              {{ $order->payment_method }}
              <span style="display: inline-block; font-size: 10.5px; font-weight: 700; padding: 2px 7px; border-radius: 999px; background-color: #e2e8f0; color: #334155; margin-left: 4px;">
                {{ strtoupper($order->payment_status) }}
              </span>
            </td>
          </tr>
          @if(!empty($order->client->address))
          <tr>
            <td style="padding: 5px 0; color: #64748b;">Alamat Pengiriman</td>
            <td style="padding: 5px 0; font-weight: 500; color: #0f172a; text-align: right;">{{ $order->client->address }}</td>
          </tr>
          @endif
        </table>

        <!-- Items Table -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; font-size: 13.5px;">
          <thead>
            <tr>
              <th align="left" style="padding: 8px 0; border-bottom: 2px solid #e2e8f0; color: #64748b; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Menu</th>
              <th align="center" style="padding: 8px 6px; border-bottom: 2px solid #e2e8f0; color: #64748b; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Qty</th>
              <th align="right" style="padding: 8px 0; border-bottom: 2px solid #e2e8f0; color: #64748b; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            @foreach($order->items as $item)
            <tr>
              <td style="padding: 10px 0; border-bottom: 1px dashed #e2e8f0; color: #0f172a;">
                <strong>{{ $item->menu_name }}</strong>
                @if(!empty($item->selected_options) && is_array($item->selected_options))
                  <div style="font-size: 12px; color: #64748b; margin-top: 2px;">
                    + {{ collect($item->selected_options)->pluck('name')->join(', ') }}
                  </div>
                @endif
                @if($item->special_notes)
                  <div style="font-size: 12px; color: #b45309; margin-top: 2px;">
                    Catatan: {{ $item->special_notes }}
                  </div>
                @endif
              </td>
              <td align="center" style="padding: 10px 6px; border-bottom: 1px dashed #e2e8f0; color: #334155; font-weight: 600;">{{ $item->quantity }}</td>
              <td align="right" style="padding: 10px 0; border-bottom: 1px dashed #e2e8f0; font-weight: 700; color: #0f172a; font-family: 'Courier New', monospace;">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
            </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr>
              <td colspan="2" style="padding: 12px 0 2px 0; font-size: 15px; font-weight: 800; color: #0f172a;">Total Akhir</td>
              <td align="right" style="padding: 12px 0 2px 0; font-size: 15px; font-weight: 800; color: #be123c; font-family: 'Courier New', monospace;">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</td>
            </tr>
          </tfoot>
        </table>
      </td>
    </tr>
  </table>

  <!-- Track Action Button -->
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 6px 0 18px 0;">
    <tr>
      <td align="center">
        <a href="{{ $traceUrl }}" target="_blank" style="display: inline-block; padding: 14px 28px; background-color: #e11d48; background-image: linear-gradient(135deg, #e11d48 0%, #be123c 100%); color: #ffffff !important; text-decoration: none; font-weight: 800; font-size: 14.5px; border-radius: 12px; box-shadow: 0 6px 18px rgba(225, 29, 72, 0.3);">
          Lacak Status Pesanan (Live Tracing)
        </a>
      </td>
    </tr>
  </table>

  @if($order->store && $order->store->phone)
  <p style="text-align: center; font-size: 13px; color: #64748b; margin: 0; line-height: 1.6;">
    Butuh konfirmasi langsung dengan pihak dapur? Hubungi WhatsApp Cabang:<br>
    <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $order->store->phone) }}" style="color: #059669; font-weight: 700; text-decoration: none;" target="_blank">
      WhatsApp {{ $order->store->name }} ({{ $order->store->phone }})
    </a>
  </p>
  @endif
@endsection

@section('footer_note')
  Notifikasi otomatis dari <strong>Naumil Store</strong> melalui domain <em>application@naumil.store</em>. Selamat menikmati hidangan kami!
@endsection
