<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Order;
use App\Models\Store;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Helper terpadu untuk format struk POS (Web & Mobile APK):
 *  1. Mapping lengkap Checklist Wajib Label Pengiriman KiriminAja (13 field + Barcode Code 128A SVG)
 *  2. Logika QR Point Pelanggan Setia (hitung poin dari setting menu / default 1 poin, token klaim sekali pakai, dan eksekusi klaim atomik)
 */
class OrderReceiptHelper
{
    private static ?bool $hasClaimColumns = null;

    protected const COURIER_LABELS = [
        'jne' => 'JNE Express',
        'sicepat' => 'SiCepat Ekspres',
        'jnt' => 'J&T Express',
        'jtcargo' => 'J&T Cargo',
        'anteraja' => 'AnterAja',
        'ninja' => 'Ninja Xpress',
        'lion' => 'Lion Parcel',
        'paxel' => 'Paxel',
        'idx' => 'ID Express',
        'sap' => 'SAP Express',
        'spx' => 'SPX Express',
        'tiki' => 'TIKI',
        'posindonesia' => 'Pos Indonesia',
        'ncs' => 'NCS',
        'rpx' => 'RPX',
        'sentral' => 'Sentral Cargo',
        'gosend' => 'GoSend',
        'gojek' => 'GoSend',
        'grab' => 'GrabExpress',
        'grab_express' => 'GrabExpress',
        'borzo' => 'Borzo',
    ];

    /**
     * Pola modul Code 128 (ISO/IEC 15417), index 0..106.
     */
    private const CODE128_PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    public static function hasClaimColumns(): bool
    {
        return self::$hasClaimColumns ??= Schema::hasColumn('orders', 'loyalty_claim_token');
    }

    /**
     * Hitung poin yang bisa diklaim dari struk:
     * - Jika menu pada pesanan memiliki setting `reward_points > 0`, jumlahkan (reward_points * qty).
     * - Jika tidak ada menu yang diset reward_points, default = 1 poin per transaksi.
     */
    public static function calculateClaimablePoints(Order $order): int
    {
        $order->loadMissing('items.menu');

        $menuPoints = 0;
        foreach ($order->items as $item) {
            $rp = (int) ($item->menu?->reward_points ?? 0);
            if ($rp > 0) {
                $menuPoints += $rp * max(1, (int) $item->quantity);
            }
        }

        return $menuPoints > 0 ? $menuPoints : 1;
    }

    /**
     * Apakah pesanan ini sudah mendapatkan poin loyalitas secara otomatis saat pesan
     * (pemesan sudah login sebagai Pelanggan Setia) atau sudah diklaim lewat QR?
     */
    public static function isAlreadyLoyaltyOrder(Order $order): bool
    {
        if (!empty($order->is_loyalty_order) || (int) ($order->points_earned ?? 0) > 0) {
            return true;
        }

        if (!$order->isCashierOrder()) {
            $order->loadMissing('client');
            if ($order->client && $order->client->is_loyalty_member && $order->client->is_active) {
                return true;
            }
        }

        return false;
    }

    public static function isAlreadyClaimed(Order $order): bool
    {
        return self::hasClaimColumns() && !empty($order->loyalty_claimed_at);
    }

    /**
     * Pastikan order memiliki token unik sekali pakai untuk QR Klaim Poin.
     */
    public static function ensureClaimToken(Order $order): string
    {
        if (self::hasClaimColumns()) {
            if (!empty($order->loyalty_claim_token)) {
                return (string) $order->loyalty_claim_token;
            }

            $token = strtoupper(Str::random(24));
            try {
                Order::where('id', $order->id)
                    ->whereNull('loyalty_claim_token')
                    ->update(['loyalty_claim_token' => $token]);
                $order->loyalty_claim_token = $token;
                return $token;
            } catch (\Throwable $e) {
                $fresh = Order::where('id', $order->id)->value('loyalty_claim_token');
                if (!empty($fresh)) {
                    $order->loyalty_claim_token = $fresh;
                    return (string) $fresh;
                }
            }
        }

        // Fallback deterministik jika migrasi belum dijalankan
        return strtoupper(substr(hash_hmac('sha256', 'naumil-qr-point|' . $order->id . '|' . $order->order_number, (string) config('app.key')), 0, 24));
    }

    /**
     * Metadata QR Point untuk dirender pada struk Web & dikirim ke Mobile APK.
     */
    public static function getLoyaltyQrMeta(Order $order): array
    {
        $isRejected = $order->status === Order::STATUS_REJECT;
        $alreadyClaimed = self::isAlreadyClaimed($order);
        $alreadyLoyalty = self::isAlreadyLoyaltyOrder($order);
        $claimablePoints = self::calculateClaimablePoints($order);
        $pointsEarned = (int) ($order->points_earned ?? 0);

        $showQr = !$isRejected && !$alreadyLoyalty && !$alreadyClaimed;
        $token = $showQr ? self::ensureClaimToken($order) : ($order->loyalty_claim_token ?? null);
        $claimUrl = ($showQr && $token) ? url('/loyalty/claim/' . $token) : null;

        return [
            'show_qr' => $showQr,
            'already_loyalty' => $alreadyLoyalty,
            'already_claimed' => $alreadyClaimed,
            'points_earned' => $pointsEarned,
            'claimable_points' => $claimablePoints,
            'claim_token' => $token,
            'claim_url' => $claimUrl,
            'headline' => 'AYO JADI PELANGGAN SETIA',
            'cta_text' => 'Ayo Jadi pelanggan setia, dan kumpulkan point nya dimulai dari scan QR ini',
        ];
    }

    /**
     * Eksekusi klaim poin dari QR struk secara atomik (hanya bisa diklaim 1x per order).
     */
    public static function claimOrderPointsByToken(string $token, Client $client): array
    {
        $token = trim($token);
        if ($token === '') {
            return [
                'success' => false,
                'status' => 'invalid',
                'message' => 'Kode QR poin tidak valid.',
            ];
        }

        return DB::transaction(function () use ($token, $client) {
            $query = Order::with(['items.menu', 'client', 'store']);
            if (self::hasClaimColumns()) {
                $order = $query->where('loyalty_claim_token', $token)->lockForUpdate()->first();
            } else {
                $order = null;
            }

            if (!$order) {
                return [
                    'success' => false,
                    'status' => 'not_found',
                    'message' => 'Struk pesanan untuk QR poin ini tidak ditemukan.',
                ];
            }

            if ($order->status === Order::STATUS_REJECT) {
                return [
                    'success' => false,
                    'status' => 'rejected',
                    'order_number' => $order->order_number,
                    'message' => "Pesanan #{$order->order_number} berstatus dibatalkan sehingga tidak dapat diklaim poinnya.",
                ];
            }

            if (self::isAlreadyClaimed($order)) {
                return [
                    'success' => false,
                    'status' => 'already_claimed',
                    'order_number' => $order->order_number,
                    'message' => "Poin dari pesanan #{$order->order_number} sudah pernah diklaim sebelumnya.",
                ];
            }

            if (self::isAlreadyLoyaltyOrder($order)) {
                return [
                    'success' => false,
                    'status' => 'already_loyalty',
                    'order_number' => $order->order_number,
                    'points' => (int) ($order->points_earned ?? 0),
                    'message' => "Pesanan #{$order->order_number} sudah otomatis mendapatkan poin Pelanggan Setia saat pemesanan.",
                ];
            }

            $points = self::calculateClaimablePoints($order);

            // Tambahkan poin ke saldo pelanggan & catat di histori mutasi poin
            $client->addPoints(
                $points,
                "Klaim QR Struk pesanan #{$order->order_number}",
                $order->store_id,
                $order->id
            );

            $updateData = [
                'is_loyalty_order' => true,
                'points_earned' => $points,
            ];
            if (self::hasClaimColumns()) {
                $updateData['loyalty_claimed_at'] = now();
                $updateData['loyalty_claimed_by_client_id'] = $client->id;
            }
            $order->update($updateData);

            return [
                'success' => true,
                'status' => 'claimed',
                'order_number' => $order->order_number,
                'store_name' => $order->store?->name,
                'points' => $points,
                'new_balance' => (int) $client->fresh()->loyalty_points,
                'message' => "Selamat! +{$points} Poin dari struk #{$order->order_number} berhasil ditambahkan ke akun Pelanggan Setia Anda!",
            ];
        });
    }

    /**
     * Ringkasan info token QR (untuk ditampilkan di halaman login/daftar sebelum klaim).
     */
    public static function previewClaimToken(string $token): ?array
    {
        if (!self::hasClaimColumns() || trim($token) === '') {
            return null;
        }

        $order = Order::with(['items.menu', 'client', 'store'])
            ->where('loyalty_claim_token', trim($token))
            ->first();

        if (!$order) {
            return null;
        }

        $alreadyClaimed = self::isAlreadyClaimed($order);
        $alreadyLoyalty = self::isAlreadyLoyaltyOrder($order);
        $isRejected = $order->status === Order::STATUS_REJECT;

        return [
            'token' => $order->loyalty_claim_token,
            'order_number' => $order->order_number,
            'store_id' => $order->store_id,
            'store_name' => $order->store?->name ?? 'Naumil Store',
            'claimable_points' => self::calculateClaimablePoints($order),
            'already_claimed' => $alreadyClaimed,
            'already_loyalty' => $alreadyLoyalty,
            'is_rejected' => $isRejected,
            'can_claim' => !$alreadyClaimed && !$alreadyLoyalty && !$isRejected,
        ];
    }

    /**
     * Susun data lengkap Checklist Wajib Label Pengiriman KiriminAja
     * (13 field wajib UAT KiriminAja) untuk ditampilkan di struk Web & Mobile APK.
     */
    public static function buildKiriminAjaLabelData(Order $order, ?Store $store = null): ?array
    {
        if (($order->fulfillment_type ?? Order::FULFILLMENT_PICKUP) !== Order::FULFILLMENT_DELIVERY) {
            return null;
        }

        $order->loadMissing(['store', 'client', 'items']);
        $store = $store ?? $order->store;
        $dest = is_array($order->shipping_address) ? $order->shipping_address : [];
        $kaPayload = is_array($order->ka_payload) ? $order->ka_payload : [];

        $details = $kaPayload['details'] ?? null;
        $pkg = (is_array($details) && array_is_list($details) ? ($details[0] ?? []) : (is_array($details) ? $details : []))
            ?: Arr::get($kaPayload, 'results.0', [])
            ?: Arr::get($kaPayload, 'result.packages.0', []);
        if (!is_array($pkg)) {
            $pkg = [];
        }

        $costs = is_array($pkg['costs'] ?? null) ? $pkg['costs'] : [];
        $originNode = is_array($pkg['origin'] ?? null) ? $pkg['origin'] : [];
        $destNode = is_array($pkg['destination'] ?? null) ? $pkg['destination'] : [];

        $courierRaw = strtolower(trim((string) ($order->shipping_courier ?? ($pkg['courier'] ?? 'kiriminaja'))));
        $courierLabel = self::COURIER_LABELS[$courierRaw] ?? strtoupper($courierRaw ?: 'KIRIMINAJA');
        $courierCode = strtoupper($courierRaw ?: 'KIRIMINAJA');

        $serviceName = trim((string) ($order->shipping_service_name ?: ($pkg['service'] ?? '')));
        $serviceType = strtoupper(trim((string) ($order->shipping_service_type ?: ($pkg['service_name'] ?? ''))));
        if ($serviceName !== '' && $serviceType !== '' && !str_contains(strtoupper($serviceName), $serviceType)) {
            $serviceTypeLabel = "{$serviceName} ({$serviceType})";
        } else {
            $serviceTypeLabel = $serviceName ?: ($serviceType ?: strtoupper((string) ($order->shipping_type ?? 'REG')));
        }

        $awbNumber = trim((string) ($order->ka_awb ?: ($pkg['awb'] ?? $pkg['waybill'] ?? '')));
        $orderRef = trim((string) ($order->ka_order_id ?: ($pkg['order_id'] ?? $order->order_number)));

        // Shipping Type (COD / Non-COD) & COD Value
        $codValue = (float) ($costs['cod'] ?? $pkg['cod'] ?? 0);
        $isCodShipping = $codValue > 0;
        $shippingTypeLabel = $isCodShipping ? 'COD' : 'Non-COD';

        // Insurance Information
        $insuranceAmount = (float) ($costs['insurance_amount'] ?? $pkg['insurance_amount'] ?? 0);

        // Sorting Code
        $sortingCode = trim((string) (
            $pkg['sorting_code']
            ?? $pkg['routing_code']
            ?? $pkg['destination_code']
            ?? Arr::get($kaPayload, 'sorting_code', '')
        ));
        if ($sortingCode === '') {
            $sortingCode = '-';
        }

        // Weight (gram) & Item Quantity
        $itemQty = max(1, (int) $order->items->sum('quantity'));
        $perItemWeight = max(1, (int) ($store?->delivery_weight_per_item ?: config('kiriminaja.package.weight_per_item', 500)));
        $weightGr = (int) ($pkg['weight'] ?? ($perItemWeight * $itemQty));
        if ($weightGr <= 0) {
            $weightGr = $perItemWeight * $itemQty;
        }

        // Origin & Destination City
        $originCity = trim((string) ($originNode['city'] ?? $store?->ka_city_name ?? ''));
        $destinationCity = trim((string) ($destNode['city'] ?? $dest['city_name'] ?? ''));

        // Sender Details
        $senderAddress = trim((string) (
            $originNode['address']
            ?? ($store?->delivery_origin_full_address ?: ($store?->address ?? ''))
        ));
        $senderPostal = trim((string) ($originNode['zip_code'] ?? $store?->ka_postal_code ?? ''));
        $senderName = trim((string) ($originNode['name'] ?? $store?->name ?? 'Naumil Rice'));
        $senderPhone = trim((string) ($originNode['phone'] ?? $store?->phone ?? '-'));

        // Recipient Details
        $recipientName = trim((string) ($destNode['name'] ?? $dest['recipient_name'] ?? $order->client?->name ?? '-'));
        $recipientPhone = trim((string) ($destNode['phone'] ?? $dest['phone'] ?? $order->client?->whatsapp ?? '-'));
        $recipientPostal = trim((string) ($destNode['zip_code'] ?? $dest['postal_code'] ?? ''));

        $recipientAddrParts = array_filter([
            $dest['address'] ?? null,
            !empty($dest['subdistrict_name']) ? 'Kel. ' . $dest['subdistrict_name'] : null,
            !empty($dest['district_name']) ? 'Kec. ' . $dest['district_name'] : null,
            $dest['city_name'] ?? null,
            $dest['province_name'] ?? null,
        ], fn ($v) => $v !== null && trim((string) $v) !== '');
        $recipientAddress = !empty($recipientAddrParts)
            ? implode(', ', $recipientAddrParts)
            : trim((string) ($destNode['address'] ?? $order->client?->address ?? '-'));
        $recipientNote = trim((string) ($dest['address_note'] ?? ''));

        $itemsSummary = $order->items->map(fn ($it) => [
            'name' => (string) $it->menu_name,
            'qty' => (int) $it->quantity,
            'price' => (float) $it->price,
            'subtotal' => (float) $it->subtotal,
        ])->values()->all();

        return [
            'logistic_logo_label' => $courierLabel,
            'courier_code' => $courierCode,
            'service_type_label' => $serviceTypeLabel,
            'service_code' => $serviceType !== '' ? $serviceType : strtoupper((string) ($order->shipping_type ?? 'REG')),
            'awb_barcode_format' => 'Code 128A',
            'awb_number' => $awbNumber,
            'order_ref_label' => $orderRef,
            'platform_order_number' => $order->order_number,
            'pickup_number' => $order->ka_pickup_number,
            'shipping_type' => $shippingTypeLabel,
            'is_cod' => $isCodShipping,
            'cod_value' => $codValue,
            'shipping_cost' => (float) ($order->shipping_cost ?? 0),
            'insurance_amount' => $insuranceAmount,
            'has_insurance' => $insuranceAmount > 0,
            'sorting_code' => $sortingCode,
            'shipment_weight_gr' => $weightGr,
            'item_quantity' => $itemQty,
            'origin_city' => $originCity !== '' ? $originCity : '-',
            'destination_city' => $destinationCity !== '' ? $destinationCity : '-',
            'sender' => [
                'name' => $senderName,
                'phone' => $senderPhone !== '' ? $senderPhone : '-',
                'address' => $senderAddress !== '' ? $senderAddress : '-',
                'postal_code' => $senderPostal !== '' ? $senderPostal : '-',
                'city' => $originCity !== '' ? $originCity : '-',
            ],
            'recipient' => [
                'name' => $recipientName,
                'phone' => $recipientPhone !== '' ? $recipientPhone : '-',
                'address' => $recipientAddress !== '' ? $recipientAddress : '-',
                'postal_code' => $recipientPostal !== '' ? $recipientPostal : '-',
                'address_note' => $recipientNote !== '' ? $recipientNote : null,
                'city' => $destinationCity !== '' ? $destinationCity : '-',
            ],
            'items_summary' => $itemsSummary,
        ];
    }

    /**
     * Generate inline SVG Barcode Format Code 128A (ISO/IEC 15417) secara offline.
     * Jika teks mengandung huruf kecil (di luar Code 128A), otomatis menggunakan Code 128B
     * atau konversi ke uppercase bila ASCII standar agar valid Code 128A.
     */
    public static function generateCode128ASvg(string $rawText, int $height = 46): string
    {
        $text = preg_replace('/[^\x20-\x7E]/', '', trim($rawText));
        if ($text === '') {
            return '';
        }

        // Code 128A mendukung ASCII 0..95 (spasi hingga '_', termasuk A-Z, 0-9, '-', '/', dll)
        $hasLowercase = preg_match('/[a-z]/', $text) === 1;
        $startCode = $hasLowercase ? 104 : 103; // 103 = Start Code A, 104 = Start Code B

        $codes = [$startCode];
        $checksum = $startCode;
        $len = strlen($text);

        for ($i = 0; $i < $len; $i++) {
            $ord = ord($text[$i]);
            $val = $ord - 32; // sama untuk ASCII 32..95 di Code A & 32..126 di Code B
            if ($val < 0 || $val > 94) {
                $val = 0; // spasi fallback
            }
            $codes[] = $val;
            $checksum += $val * ($i + 1);
        }

        $codes[] = $checksum % 103;
        $codes[] = 106; // Stop code

        $quietZone = 10;
        $x = $quietZone;
        $rects = [];

        foreach ($codes as $code) {
            $pattern = self::CODE128_PATTERNS[$code] ?? self::CODE128_PATTERNS[0];
            $pLen = strlen($pattern);
            for ($j = 0; $j < $pLen; $j++) {
                $w = (int) $pattern[$j];
                if ($j % 2 === 0) {
                    $rects[] = "<rect x=\"{$x}\" y=\"0\" width=\"{$w}\" height=\"{$height}\" fill=\"#000\"/>";
                }
                $x += $w;
            }
        }

        $totalWidth = $x + $quietZone;
        $rectsStr = implode('', $rects);

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$totalWidth} {$height}\" width=\"100%\" height=\"{$height}\" preserveAspectRatio=\"none\" style=\"display:block;max-width:100%;height:{$height}px;background:#fff;\">{$rectsStr}</svg>";
    }

    /**
     * Sisipkan field `kiriminaja_label` & `loyalty_qr` ke model Order untuk respons API.
     */
    public static function attachReceiptMeta(Order $order, ?Store $store = null): Order
    {
        $order->setAttribute('kiriminaja_label', self::buildKiriminAjaLabelData($order, $store));
        $order->setAttribute('loyalty_qr', self::getLoyaltyQrMeta($order));
        return $order;
    }
}
