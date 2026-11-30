<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak QR Code Cabang - {{ $store->name }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/qr-branch-logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 24px 16px 40px;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            display: flex;
            flex-direction: column;
            align-items: center;
            min-height: 100vh;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            width: 100%;
            max-width: 520px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 18px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .btn:hover {
            transform: translateY(-1px);
        }
        .btn-primary {
            background: #dc2626;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.25);
        }
        .btn-outline {
            background: #ffffff;
            color: #0f172a;
            border-color: #cbd5e1;
        }
        .poster-card {
            width: 100%;
            max-width: 520px;
            background: #ffffff;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.12);
            border: 2px solid #e2e8f0;
        }
        .poster-header {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            color: #ffffff;
            padding: 26px 24px 22px;
            text-align: center;
        }
        .poster-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: rgba(255, 255, 255, 0.16);
            padding: 6px 14px 6px 8px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 12px;
        }
        .poster-brand img {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #ffffff;
            padding: 1px;
        }
        .poster-title {
            margin: 0 0 6px;
            font-size: 26px;
            font-weight: 800;
            line-height: 1.2;
        }
        .poster-subtitle {
            margin: 0;
            font-size: 14px;
            opacity: 0.92;
            font-weight: 500;
        }
        .poster-body {
            padding: 28px 28px 24px;
            text-align: center;
        }
        .scan-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            padding: 6px 16px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            margin-bottom: 18px;
        }
        .qr-frame {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background: #ffffff;
            border: 3px solid #0f172a;
            border-radius: 20px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
            max-width: 100%;
        }
        .qr-frame svg {
            display: block;
            width: 100%;
            max-width: 340px;
            height: auto;
        }
        .store-url-pill {
            margin-top: 18px;
            display: inline-block;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 8px 14px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 13px;
            font-weight: 600;
            color: #0f172a;
            word-break: break-all;
        }
        .poster-footer {
            background: #f8fafc;
            border-top: 1px dashed #cbd5e1;
            padding: 16px 24px;
            text-align: center;
            font-size: 12.5px;
            color: #475569;
            line-height: 1.5;
        }
        .poster-footer strong {
            color: #0f172a;
        }
        .store-meta {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 6px;
            font-size: 12px;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .toolbar {
                display: none !important;
            }
            .poster-card {
                box-shadow: none;
                border: 2px solid #cbd5e1;
                max-width: 100%;
                width: 135mm;
                margin: 8mm auto;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('store.backend.settings', $store->slug) }}" class="btn btn-outline">
            <i class="fa-solid fa-arrow-left"></i> Kembali ke Profil Cabang
        </a>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="{{ route('store.backend.settings.branchQr', ['store_slug' => $store->slug, 'format' => 'png', 'download' => 1]) }}" class="btn btn-outline">
                <i class="fa-solid fa-download"></i> Download PNG
            </a>
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Cetak Sekarang
            </button>
        </div>
    </div>

    <main class="poster-card">
        <header class="poster-header">
            <div class="poster-brand">
                <img src="{{ asset('images/qr-branch-logo.png') }}" alt="Naumil Rice Bowl">
                <span>Naumil Rice Bowl &middot; {{ $store->code }}</span>
            </div>
            <h1 class="poster-title">{{ $store->name }}</h1>
            <p class="poster-subtitle">Pesan Menu Favorit Langsung dari HP Anda</p>
        </header>

        <section class="poster-body">
            <div class="scan-badge">
                <i class="fa-solid fa-camera"></i> Scan QR Untuk Buka Menu Toko
            </div>
            <div>
                <div class="qr-frame" aria-label="QR Code Frontend {{ $store->name }}">
                    {!! $qrSvg !!}
                </div>
            </div>
            <div class="store-url-pill">{{ $branchFrontendUrl }}</div>
        </section>

        <footer class="poster-footer">
            @if($store->address)
                <div><strong>Alamat Outlet:</strong> {{ $store->address }}</div>
            @endif
            <div class="store-meta">
                @if($store->phone)
                    <span><i class="fa-brands fa-whatsapp" style="color:#16a34a;"></i> {{ $store->phone }}</span>
                @endif
                <span><i class="fa-solid fa-qrcode" style="color:#dc2626;"></i> Arahkan kamera HP ke QR Code di atas</span>
            </div>
        </footer>
    </main>
</body>
</html>
