<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Store;
use App\Models\StoreNotification;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Membuat riwayat notifikasi pesanan untuk cabang toko (Admin Toko & Kasir)
 * dan mengirimnya sebagai Web/Mobile Push lewat OneSignal.
 *
 * Aturan Jingle & TTS:
 * - COD (Bayar Terima Makanan) / Cancel          -> notif_pembelian.wav  (channel COD)
 * - Pembayaran Tunai (Cash Kasir) / QRIS / Online -> notif_pembayaran.wav (channel Direct)
 * - Penerima Push: SELURUH akun aktif cabang (Admin Toko & Kasir), baik pesanan online maupun kasir.
 * - TTS Rincian Menu: HANYA untuk akun Kasir; akun Admin hanya menerima TTS nominal tanpa rincian menu.
 */
class StoreNotificationService
{
    public const COD_METHOD = 'Bayar Terima Makanan';

    public static function isCod(?string $paymentMethod): bool
    {
        return $paymentMethod === self::COD_METHOD;
    }

    public static function paymentLabel(?string $paymentMethod): string
    {
        if (self::isCod($paymentMethod)) {
            return 'Bayar Setelah Makanan Jadi (COD)';
        }

        if ($paymentMethod === Order::PAYMENT_CASHIER_CASH) {
            return 'Kasir - Tunai (Cash)';
        }

        if ($paymentMethod === Order::PAYMENT_CASHIER_QRIS) {
            return 'Kasir - QRIS Midtrans';
        }

        return $paymentMethod ?: 'Pembayaran Langsung';
    }

    /**
     * Pesanan baru masuk (Online). Hanya COD yang dinotifikasi di sini;
     * metode bayar langsung baru dinotifikasi ketika pembayarannya masuk.
     */
    public function notifyOrderPlaced(Order $order): ?StoreNotification
    {
        if ($order->isCashierOrder() || !self::isCod($order->payment_method)) {
            return null;
        }

        return $this->record($order, StoreNotification::TYPE_COD, 'order_placed');
    }

    /**
     * Pembayaran langsung masuk (Online: lunas / bukti bayar diunggah).
     */
    public function notifyDirectPayment(Order $order): ?StoreNotification
    {
        if ($order->isCashierOrder() || self::isCod($order->payment_method)) {
            return null;
        }

        $event = $order->payment_status === 'paid' ? 'payment_received' : 'payment_review';

        return $this->record($order, StoreNotification::TYPE_DIRECT, $event);
    }

    /**
     * Pembayaran pesanan dari Kasir (POS) lunas (Cash/Tunai klik Lunas atau QRIS Midtrans settled).
     * Dikirim ke SELURUH akun aktif cabang (Admin Toko & Kasir) agar pembayaran masuk terdengar jelas.
     * - Cash (Tunai) -> notif_pembayaran.wav (channel Direct)
     * - QRIS         -> notif_pembayaran.wav (channel Direct)
     * - TTS rincian menu hanya untuk akun Kasir; akun Admin hanya nominal pembayaran berhasil.
     */
    public function notifyCashierPayment(Order $order, ?string $mode = null): ?StoreNotification
    {
        $isCash = $mode === 'cash' || ($mode === null && $order->isCashierCash());
        $event = $isCash ? 'cashier_cash_paid' : 'cashier_qris_paid';

        return $this->record($order, StoreNotification::TYPE_CASHIER, $event, [
            'cashier_payment_mode' => $isCash ? 'cash' : 'qris',
        ]);
    }

    /**
     * Pembayaran masuk melalui QR Static Midtrans (GoPay Static QRIS) tanpa order transaksi.
     * Dikirim ke SELURUH akun aktif cabang (Admin Toko & Kasir) menggunakan jingle notif_pembayaran.wav.
     * Karena tidak terhubung ke order transaksi, TTS HANYA menyebutkan nominal pembayaran berhasil
     * tanpa rincian menu (baik untuk akun Admin maupun akun Kasir).
     */
    public function notifyStaticQrisPayment(Store $store, array $payload): ?StoreNotification
    {
        try {
            $orderId = trim((string) ($payload['order_id'] ?? ''));
            $transactionId = trim((string) ($payload['transaction_id'] ?? ''));
            $merchantId = trim((string) ($payload['merchant_id'] ?? ''));
            $issuer = trim((string) ($payload['issuer'] ?? ''));
            $acquirer = trim((string) ($payload['acquirer'] ?? ''));
            $settlementTime = trim((string) ($payload['settlement_time'] ?? ($payload['transaction_time'] ?? '')));
            $amount = (float) ($payload['gross_amount'] ?? 0);

            if ($amount <= 0) {
                return null;
            }

            $uniqueKey = $transactionId !== '' ? $transactionId : $orderId;
            if ($uniqueKey === '') {
                $uniqueKey = sha1(json_encode($payload) ?: uniqid('qris_static_', true));
            }
            $externalRef = 'midtrans_qris_static:' . mb_substr($uniqueKey, 0, 95);

            $existing = StoreNotification::where('store_id', $store->id)
                ->where('external_ref', $externalRef)
                ->first();
            if ($existing) {
                return $existing;
            }

            $issuerLabel = $issuer !== ''
                ? strtoupper($issuer)
                : ($acquirer !== '' ? strtoupper($acquirer) : '');
            $paymentLabel = 'QR Static Midtrans' . ($issuerLabel !== '' ? " ({$issuerLabel})" : '');
            $totalFormatted = 'Rp ' . number_format($amount, 0, ',', '.');
            $refDisplay = $orderId !== '' ? $orderId : $transactionId;

            $title = 'Pembayaran QR Static Lunas' . ($issuerLabel !== '' ? " - {$issuerLabel}" : '');
            // Baris pertama diawali "Total Rp ..." agar ekstraktor body fallback tidak membacanya sebagai rincian menu
            $body = "Total {$totalFormatted} - {$paymentLabel}\nRef #{$refDisplay} · Pembayaran QR Static";

            $data = [
                'order_number' => $refDisplay ?: 'QRIS-STATIC',
                'order_source' => 'qris_static',
                'is_cashier' => false,
                'is_qris_static' => true,
                'has_linked_order' => false,
                'cashier_name' => null,
                'customer_name' => 'Pembayaran QR Static' . ($issuerLabel !== '' ? " · {$issuerLabel}" : ''),
                'customer_whatsapp' => null,
                'items' => [],
                'items_tts_summary' => '',
                'include_items_tts' => false,
                'subtotal' => $amount,
                'discount' => 0.0,
                'shipping_cost' => 0.0,
                'fulfillment_type' => 'pickup',
                'shipping_courier' => null,
                'shipping_service_name' => null,
                'shipping_address' => null,
                'ka_awb' => null,
                'total' => $amount,
                'payment_method' => 'QR Static Midtrans',
                'payment_label' => $paymentLabel,
                'payment_status' => 'paid',
                'order_status' => 'settlement',
                'notes' => 'Pembayaran diterima via QR Static Midtrans (tidak terhubung ke order transaksi).',
                'midtrans_order_id' => $orderId,
                'midtrans_transaction_id' => $transactionId,
                'midtrans_merchant_id' => $merchantId,
                'issuer' => $issuer,
                'acquirer' => $acquirer,
                'settlement_time' => $settlementTime,
            ];

            try {
                $notification = StoreNotification::create([
                    'store_id' => $store->id,
                    'order_id' => null,
                    'external_ref' => $externalRef,
                    'type' => StoreNotification::TYPE_QRIS_STATIC,
                    'event' => 'qris_static_paid',
                    'title' => $title,
                    'body' => $body,
                    'data' => $data,
                ]);
            } catch (QueryException $e) {
                // Race condition: webhook retry sudah diproses request lain
                return StoreNotification::where('store_id', $store->id)
                    ->where('external_ref', $externalRef)
                    ->first();
            }

            $id = $notification->id;
            app()->terminating(function () use ($id) {
                $this->sendPush($id);
            });

            return $notification;
        } catch (\Throwable $e) {
            Log::error('StoreNotification QR Static gagal dibuat: ' . $e->getMessage(), [
                'store_id' => $store->id,
                'order_id' => $payload['order_id'] ?? null,
            ]);
            return null;
        }
    }

    /**
     * Pesanan dibatalkan (oleh pelanggan atau admin).
     */
    public function notifyOrderCancelled(Order $order, string $cancelledBy = 'customer', ?string $reason = null): ?StoreNotification
    {
        return $this->record($order, StoreNotification::TYPE_CANCEL, 'order_cancelled', [
            'cancelled_by' => $cancelledBy,
            'cancellation_reason' => $reason,
        ]);
    }

    /**
     * Notifikasi seluruh perubahan status pengiriman KiriminAja:
     * - shipping_order_created  (Pesanan KiriminAja dibuat)
     * - shipping_waiting        (Menunggu Pickup Kurir)
     * - shipping_booked         (Pickup Dibuat / Booked)
     * - shipping_intransit      (Dalam Perjalanan / In Transit / Shipped)
     * - shipping_delivered      (Pesanan Tiba / Delivered)
     * - shipping_cancelled      (Pengiriman Dibatalkan)
     * - shipping_returned       (Pengiriman Dikembalikan / Returned)
     * - shipping_problem        (Kendala Pengiriman / Ganti Layanan)
     * - shipping_service_changed(Layanan Kurir Diganti)
     * - shipping_topup_paid     (Kekurangan Ongkir Lunas)
     *
     * Mengirim push ke:
     * 1. Admin Toko & Kasir (Android naumil_rice_apps + Web Store Backend via OneSignal)
     * 2. Pembeli (Web Storefront via OneSignal Web Push + CustomerNotification realtime toast)
     */
    public function notifyKiriminAjaStatus(Order $order, string $event, array $extraData = []): ?StoreNotification
    {
        try {
            if (!$order->isDelivery()) {
                return null;
            }

            $order->loadMissing(['client', 'items', 'cashier', 'store']);

            $statusMeta = self::kiriminAjaEventMeta($event);
            $shippingStatus = $extraData['shipping_status']
                ?? $order->shipping_status
                ?? $statusMeta['status'];

            $courierLabel = strtoupper((string) ($order->shipping_courier ?: 'Kurir'));
            $serviceLabel = (string) ($order->shipping_service_name ?: $order->shipping_service_type ?: '');
            $courierFull = trim($courierLabel . ($serviceLabel !== '' ? " - {$serviceLabel}" : ''));
            $awb = (string) ($extraData['ka_awb'] ?? $order->ka_awb ?? '');
            $kaOrderId = (string) ($extraData['ka_order_id'] ?? $order->ka_order_id ?? '');
            $note = trim((string) ($extraData['shipping_note'] ?? $extraData['reason'] ?? ''));

            $data = array_merge($this->snapshot($order), [
                'shipping_status' => $shippingStatus,
                'shipping_status_label' => $statusMeta['label'],
                'shipping_event' => $event,
                'shipping_courier' => $order->shipping_courier,
                'shipping_service_name' => $order->shipping_service_name,
                'shipping_type' => $order->shipping_type,
                'ka_order_id' => $kaOrderId,
                'ka_awb' => $awb,
                'shipping_note' => $note,
                'include_items_tts' => false,
                'tts_message' => $this->buildKiriminAjaTtsMessage($order, $event, $statusMeta, $courierLabel),
            ], $extraData);

            [$storeTitle, $storeBody] = $this->composeKiriminAjaMessage($order, $event, $statusMeta, $courierFull, $awb, $note, false);
            [$custTitle, $custBody] = $this->composeKiriminAjaMessage($order, $event, $statusMeta, $courierFull, $awb, $note, true);

            // External ref unik per transisi agar tidak duplikat namun tetap bisa re-book setelah batal
            $refSeed = json_encode([
                $event,
                $shippingStatus,
                $kaOrderId,
                $awb,
                $order->shipping_courier,
                $order->shipping_service_type,
                $note !== '' ? mb_substr($note, 0, 60) : '',
            ]);
            $storeExternalRef = sprintf('ka:%d:%s:%s', $order->id, $event, substr(md5((string) $refSeed), 0, 12));
            $custExternalRef = sprintf('cust_ka:%d:%s:%s', $order->id, $event, substr(md5((string) $refSeed), 0, 12));

            // 1. Kirim ke Web Storefront Pelanggan (CustomerNotification + OneSignal Web Push)
            app(CustomerNotificationService::class)->notifyKiriminAjaStatus(
                $order,
                $event,
                $custTitle,
                $custBody,
                $data,
                $custExternalRef
            );

            // 2. Simpan & kirim ke Admin Toko + Kasir (Android naumil_rice_apps + Web Store Backend)
            $existing = StoreNotification::where('store_id', $order->store_id)
                ->where('external_ref', $storeExternalRef)
                ->first();
            if ($existing) {
                return $existing;
            }

            try {
                $notification = StoreNotification::create([
                    'store_id' => $order->store_id,
                    'order_id' => $order->id,
                    'external_ref' => mb_substr($storeExternalRef, 0, 120),
                    'type' => StoreNotification::TYPE_SHIPPING,
                    'event' => $event,
                    'title' => $storeTitle,
                    'body' => $storeBody,
                    'data' => $data,
                ]);
            } catch (QueryException $e) {
                return StoreNotification::where('store_id', $order->store_id)
                    ->where('external_ref', $storeExternalRef)
                    ->first();
            }

            $id = $notification->id;
            app()->terminating(function () use ($id) {
                $this->sendPush($id);
            });

            return $notification;
        } catch (\Throwable $e) {
            Log::error('StoreNotification KiriminAja gagal dibuat: ' . $e->getMessage(), [
                'order_id' => $order->id,
                'event' => $event,
            ]);
            return null;
        }
    }

    public static function kiriminAjaEventMeta(string $event): array
    {
        return match ($event) {
            'shipping_order_created' => [
                'status' => 'order_created',
                'label' => 'Order KiriminAja Dibuat',
                'store_prefix' => 'Order KiriminAja Masuk',
                'customer_prefix' => 'Pesanan Pengiriman Dibuat',
                'tts' => 'Order pengiriman KiriminAja baru masuk',
            ],
            'shipping_waiting' => [
                'status' => 'waiting_shipment',
                'label' => 'Menunggu Pickup Kurir',
                'store_prefix' => 'Siap Pickup KiriminAja',
                'customer_prefix' => 'Menunggu Pickup Kurir',
                'tts' => 'Pesanan KiriminAja menunggu pickup kurir',
            ],
            'shipping_booked' => [
                'status' => 'booked',
                'label' => 'Pickup Dibuat (Booked)',
                'store_prefix' => 'Pickup KiriminAja Dibook',
                'customer_prefix' => 'Kurir Sudah Dipesan (Booked)',
                'tts' => 'Pickup KiriminAja berhasil dibooking',
            ],
            'shipping_intransit' => [
                'status' => 'shipped',
                'label' => 'Dalam Perjalanan (In Transit)',
                'store_prefix' => 'Kurir Dalam Perjalanan',
                'customer_prefix' => 'Pesanan Sedang Dikirim Kurir',
                'tts' => 'Pesanan KiriminAja sedang dalam perjalanan pengiriman',
            ],
            'shipping_delivered' => [
                'status' => 'delivered',
                'label' => 'Pesanan Tiba (Delivered)',
                'store_prefix' => 'Pesanan Terkirim (Delivered)',
                'customer_prefix' => 'Pesanan Telah Tiba!',
                'tts' => 'Pesanan KiriminAja telah diterima pelanggan',
            ],
            'shipping_cancelled' => [
                'status' => 'cancelled',
                'label' => 'Pengiriman Dibatalkan',
                'store_prefix' => 'Pickup KiriminAja Dibatalkan',
                'customer_prefix' => 'Pengiriman Dibatalkan',
                'tts' => 'Pengiriman KiriminAja dibatalkan',
            ],
            'shipping_returned' => [
                'status' => 'returned',
                'label' => 'Paket Dikembalikan (Returned)',
                'store_prefix' => 'Paket KiriminAja Dikembalikan',
                'customer_prefix' => 'Pengiriman Dikembalikan',
                'tts' => 'Perhatian, paket KiriminAja dikembalikan',
            ],
            'shipping_problem' => [
                'status' => 'problem',
                'label' => 'Kendala Pengiriman',
                'store_prefix' => 'Kendala KiriminAja',
                'customer_prefix' => 'Perlu Ganti Layanan Kurir',
                'tts' => 'Perhatian, terdapat kendala pengiriman KiriminAja',
            ],
            'shipping_service_changed' => [
                'status' => 'waiting_shipment',
                'label' => 'Layanan Kurir Diganti',
                'store_prefix' => 'Kurir KiriminAja Diganti',
                'customer_prefix' => 'Layanan Kurir Diperbarui',
                'tts' => 'Layanan kurir KiriminAja telah diganti',
            ],
            'shipping_topup_paid' => [
                'status' => 'waiting_shipment',
                'label' => 'Selisih Ongkir Lunas',
                'store_prefix' => 'Selisih Ongkir Lunas',
                'customer_prefix' => 'Selisih Ongkir Lunas',
                'tts' => 'Kekurangan ongkos kirim KiriminAja sudah lunas',
            ],
            default => [
                'status' => $event,
                'label' => 'Update Pengiriman',
                'store_prefix' => 'Update KiriminAja',
                'customer_prefix' => 'Update Pengiriman',
                'tts' => 'Update status pengiriman KiriminAja',
            ],
        };
    }

    protected function composeKiriminAjaMessage(
        Order $order,
        string $event,
        array $meta,
        string $courierFull,
        string $awb,
        string $note,
        bool $forCustomer
    ): array {
        $orderNo = $order->order_number;
        $customerName = $order->client?->name ?? 'Pelanggan';
        $awbPart = $awb !== '' ? " · Resi: {$awb}" : '';
        $notePart = $note !== '' ? "\n{$note}" : '';

        if ($forCustomer) {
            $title = "{$meta['customer_prefix']} (#{$orderNo})";
            $body = "Kurir: {$courierFull}{$awbPart}{$notePart}";
            return [$title, trim($body)];
        }

        $title = "{$meta['store_prefix']} - {$customerName}";
        $body = "Order #{$orderNo} · {$courierFull}{$awbPart}{$notePart}";
        return [$title, trim($body)];
    }

    protected function buildKiriminAjaTtsMessage(Order $order, string $event, array $meta, string $courierLabel): string
    {
        $customerName = trim((string) ($order->client?->name ?? ''));
        $namePart = $customerName !== '' ? " atas nama {$customerName}" : '';
        $courierPart = $courierLabel !== '' && $courierLabel !== 'KURIR' ? " via {$courierLabel}" : '';
        return "{$meta['tts']}{$namePart}{$courierPart}";
    }

    protected function record(Order $order, string $type, string $event, array $extraData = []): ?StoreNotification
    {
        try {
            if (StoreNotification::where('order_id', $order->id)->where('type', $type)->where('event', $event)->exists()) {
                return null;
            }

            $order->loadMissing(['client', 'items', 'cashier']);
            $data = array_merge($this->snapshot($order), $extraData);

            [$title, $body] = $this->compose($type, $event, $data);

            try {
                $notification = StoreNotification::create([
                    'store_id' => $order->store_id,
                    'order_id' => $order->id,
                    'type' => $type,
                    'event' => $event,
                    'title' => $title,
                    'body' => $body,
                    'data' => $data,
                ]);
            } catch (QueryException $e) {
                // Race condition: notifikasi yang sama sudah dibuat proses lain
                return null;
            }

            // Kirim push setelah respons HTTP selesai agar checkout pelanggan tidak melambat
            $id = $notification->id;
            app()->terminating(function () use ($id) {
                $this->sendPush($id);
            });

            return $notification;
        } catch (\Throwable $e) {
            // Notifikasi tidak boleh menggagalkan proses pesanan / pembayaran
            Log::error('StoreNotification gagal dibuat: ' . $e->getMessage(), ['order_id' => $order->id]);
            return null;
        }
    }

    protected function snapshot(Order $order): array
    {
        $items = $order->items->map(function ($item) {
            $options = collect($item->selected_options ?? [])
                ->map(fn ($o) => is_array($o) ? ($o['name'] ?? null) : (string) $o)
                ->filter()
                ->values()
                ->all();

            return [
                'name' => $item->menu_name,
                'quantity' => (int) $item->quantity,
                'price' => (float) $item->price,
                'subtotal' => (float) $item->subtotal,
                'options' => $options,
                'notes' => $item->special_notes,
            ];
        })->values()->all();

        $itemsTtsSummary = collect($items)
            ->map(fn ($i) => ((int) $i['quantity']) . ' ' . trim((string) $i['name']))
            ->filter()
            ->implode(', ');
        if (mb_strlen($itemsTtsSummary) > 220) {
            $itemsTtsSummary = mb_substr($itemsTtsSummary, 0, 217) . '...';
        }

        $isCashier = $order->isCashierOrder();

        return [
            'order_number' => $order->order_number,
            'order_source' => $isCashier ? Order::SOURCE_CASHIER : ($order->order_source ?? Order::SOURCE_ONLINE),
            'is_cashier' => $isCashier,
            'cashier_name' => $order->cashier?->name,
            'customer_name' => $isCashier
                ? ('Kasir' . ($order->cashier?->name ? ' · ' . $order->cashier->name : ''))
                : ($order->client?->name ?? 'Pelanggan'),
            'customer_whatsapp' => $isCashier ? null : $order->client?->whatsapp,
            'items' => $items,
            'items_tts_summary' => $itemsTtsSummary,
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) $order->discount_amount,
            'shipping_cost' => (float) ($order->shipping_cost ?? 0),
            'fulfillment_type' => $order->fulfillment_type ?? 'pickup',
            'shipping_courier' => $order->shipping_courier,
            'shipping_service_name' => $order->shipping_service_name,
            'shipping_type' => $order->shipping_type,
            'shipping_status' => $order->shipping_status,
            'shipping_address' => $order->shipping_address,
            'ka_order_id' => $order->ka_order_id,
            'ka_awb' => $order->ka_awb,
            'total' => (float) $order->total_amount,
            'payment_method' => $order->payment_method,
            'payment_label' => self::paymentLabel($order->payment_method),
            'payment_status' => $order->payment_status,
            'order_status' => $order->status,
            'notes' => $order->notes,
            'cancelled_by' => $order->cancelled_by,
            'cancellation_reason' => $order->cancellation_reason,
            'cancellation_remark' => $order->cancellation_remark,
            'refund_status' => $order->refund_status,
            'refund_email' => $order->refund_email,
            'refund_bank_name' => $order->refund_bank_name,
            'refund_bank_account_number' => $order->refund_bank_account_number,
            'refund_bank_account_name' => $order->refund_bank_account_name,
        ];
    }

    protected function compose(string $type, string $event, array $data): array
    {
        $summary = collect($data['items'])
            ->map(fn ($i) => $i['quantity'] . 'x ' . $i['name'])
            ->implode(', ');
        $total = 'Rp ' . number_format($data['total'], 0, ',', '.');
        $deliveryTag = ($data['fulfillment_type'] ?? 'pickup') === 'delivery'
            ? ' | Kirim ke Rumah (' . strtoupper((string) ($data['shipping_courier'] ?? 'Kurir')) . ' - Rp ' . number_format((float) ($data['shipping_cost'] ?? 0), 0, ',', '.') . ')'
            : '';

        if ($type === StoreNotification::TYPE_CANCEL || $event === 'order_cancelled') {
            $actor = ($data['cancelled_by'] ?? 'customer') === 'customer' ? 'Pelanggan' : 'Admin';
            $title = "Pesanan Dibatalkan ({$actor}) - " . $data['customer_name'];
            $reasonStr = !empty($data['cancellation_reason']) ? " | Alasan: " . $data['cancellation_reason'] : "";
            $body = "Pesanan #{$data['order_number']} telah dibatalkan ({$summary})\nTotal {$total}{$reasonStr}";
        } elseif ($type === StoreNotification::TYPE_CASHIER) {
            $cashierBy = !empty($data['cashier_name']) ? $data['cashier_name'] : 'Kasir POS';
            if ($event === 'cashier_cash_paid') {
                $title = "Transaksi Kasir (Cash) Lunas - {$cashierBy}";
                $body = "{$summary}\nTotal {$total} - Tunai (Cash) diterima kasir";
            } else {
                $title = "Transaksi Kasir (QRIS) Lunas - {$cashierBy}";
                $body = "{$summary}\nTotal {$total} - QRIS Midtrans Lunas";
            }
        } elseif ($type === StoreNotification::TYPE_COD) {
            $title = 'Pesanan Baru (COD) - ' . $data['customer_name'];
            $body = "{$summary}\nTotal {$total} - Bayar setelah makanan jadi{$deliveryTag}";
        } elseif ($event === 'payment_review') {
            $title = 'Bukti Bayar Masuk - ' . $data['customer_name'];
            $body = "{$summary}\nTotal {$total} - {$data['payment_method']} (menunggu verifikasi){$deliveryTag}";
        } else {
            $title = 'Pembayaran Diterima - ' . $data['customer_name'];
            $body = "{$summary}\nTotal {$total} - {$data['payment_method']}{$deliveryTag}";
        }

        return [$title, $body];
    }

    /**
     * Kirim Web/Mobile Push ke SELURUH akun aktif cabang (Admin Toko & Kasir)
     * lewat external_id OneSignal.
     *
     * Aturan Jingle & TTS:
     * - COD / Cancel                                 -> naumil_cod_v2    (notif_pembelian.wav)
     * - Pembayaran Tunai (Cash) / QRIS / Bayar Online -> naumil_direct_v2 (notif_pembayaran.wav)
     * - Admin Toko (`store_admin`) -> TANPA TTS rincian menu (`include_items_tts = false`)
     * - Kasir (`cashier`)          -> DENGAN TTS rincian menu (`include_items_tts = true`)
     */
    public function sendPush(int $notificationId): void
    {
        $notification = StoreNotification::find($notificationId);
        if (!$notification) {
            return;
        }

        $appId = config('onesignal.app_id');
        $apiKey = config('onesignal.rest_api_key');

        if (!$appId || !$apiKey) {
            $notification->update([
                'push_status' => 'skipped',
                'push_response' => 'ONESIGNAL_APP_ID / ONESIGNAL_REST_API_KEY belum diisi.',
            ]);
            return;
        }

        $prefix = (string) config('onesignal.external_id_prefix');
        // Kirim ke seluruh akun aktif cabang: Admin Toko MAUPUN Kasir
        $storeUsers = User::whereIn('role', [User::ROLE_STORE_ADMIN, User::ROLE_CASHIER])
            ->where('store_id', $notification->store_id)
            ->get()
            ->filter(fn (User $u) => $u->isActiveAccount());

        $adminExternalIds = $storeUsers
            ->filter(fn (User $u) => $u->isStoreAdmin())
            ->pluck('id')
            ->map(fn ($id) => $prefix . $id)
            ->unique()
            ->values()
            ->all();

        $cashierExternalIds = $storeUsers
            ->filter(fn (User $u) => $u->isCashier())
            ->pluck('id')
            ->map(fn ($id) => $prefix . $id)
            ->unique()
            ->values()
            ->all();

        if (empty($adminExternalIds) && empty($cashierExternalIds)) {
            $notification->update([
                'push_status' => 'skipped',
                'push_response' => 'Tidak ada admin toko atau kasir aktif pada cabang ini.',
            ]);
            return;
        }

        $slug = $notification->store?->slug;
        $url = route('store.backend.notification', ['store_slug' => $slug]);

        $isCashierNotif = $notification->type === StoreNotification::TYPE_CASHIER;
        $isQrisStaticNotif = $notification->type === StoreNotification::TYPE_QRIS_STATIC
            || $notification->event === 'qris_static_paid';
        $isShippingNotif = $notification->type === StoreNotification::TYPE_SHIPPING;
        // HANYA COD & Pembatalan yang memakai notif_pembelian.wav (channel COD).
        // Shipping KiriminAja memakai channel naumil_shipping_v1 (suara notif_pembelian).
        // Pembayaran Tunai (Cash Kasir), QRIS Kasir, QR Static Midtrans, dan Pembayaran Online semuanya memakai notif_pembayaran.wav (channel Direct).
        $useCodChannel = in_array($notification->type, [StoreNotification::TYPE_COD, StoreNotification::TYPE_CANCEL], true);
        $androidChannelId = $isShippingNotif
            ? config('onesignal.android_channel_shipping', 'naumil_shipping_v1')
            : ($useCodChannel
                ? config('onesignal.android_channel_cod')
                : config('onesignal.android_channel_direct'));
        $androidSound = ($useCodChannel || $isShippingNotif) ? 'notif_pembelian' : 'notif_pembayaran';

        // Rincian menu TTS disiapkan dari snapshot untuk dikirim HANYA ke akun Kasir (kecuali QR Static & Shipping)
        $itemsTtsSummary = ($isQrisStaticNotif || $isShippingNotif) ? '' : (string) ($notification->data['items_tts_summary'] ?? '');
        if (!$isQrisStaticNotif && !$isShippingNotif && $itemsTtsSummary === '' && !empty($notification->data['items'])) {
            $itemsTtsSummary = collect($notification->data['items'])
                ->map(fn ($i) => ((int) ($i['quantity'] ?? 1)) . ' ' . trim((string) ($i['name'] ?? '')))
                ->filter()
                ->implode(', ');
            if (mb_strlen($itemsTtsSummary) > 220) {
                $itemsTtsSummary = mb_substr($itemsTtsSummary, 0, 217) . '...';
            }
        }

        $baseData = [
            'notification_id' => $notification->id,
            'type' => $notification->type,
            'order_id' => $notification->order_id,
            'event' => $notification->event,
            'order_source' => $isQrisStaticNotif
                ? 'qris_static'
                : ($isCashierNotif ? Order::SOURCE_CASHIER : ($notification->data['order_source'] ?? Order::SOURCE_ONLINE)),
            'is_cashier' => $isCashierNotif,
            'is_qris_static' => $isQrisStaticNotif,
            'has_linked_order' => $notification->order_id !== null,
            'cashier_name' => (string) ($notification->data['cashier_name'] ?? ''),
            'payment_status' => $notification->data['payment_status'] ?? '',
            'total' => (float) ($notification->data['total'] ?? 0),
            'customer_name' => $notification->data['customer_name'] ?? '',
            'order_number' => $notification->data['order_number'] ?? '',
            'issuer' => (string) ($notification->data['issuer'] ?? ''),
            'acquirer' => (string) ($notification->data['acquirer'] ?? ''),
            'cancelled_by' => $notification->data['cancelled_by'] ?? '',
            'cancellation_reason' => $notification->data['cancellation_reason'] ?? '',
            'shipping_status' => (string) ($notification->data['shipping_status'] ?? ''),
            'shipping_status_label' => (string) ($notification->data['shipping_status_label'] ?? ''),
            'shipping_courier' => (string) ($notification->data['shipping_courier'] ?? ''),
            'shipping_service_name' => (string) ($notification->data['shipping_service_name'] ?? ''),
            'ka_order_id' => (string) ($notification->data['ka_order_id'] ?? ''),
            'ka_awb' => (string) ($notification->data['ka_awb'] ?? ''),
            'tts_message' => (string) ($notification->data['tts_message'] ?? ''),
        ];

        $batches = [];
        if (!empty($adminExternalIds)) {
            $batches['admin'] = [
                'external_ids' => $adminExternalIds,
                'target_role' => User::ROLE_STORE_ADMIN,
                'include_items_tts' => false,
                'items_tts_summary' => '',
            ];
        }
        if (!empty($cashierExternalIds)) {
            $batches['cashier'] = [
                'external_ids' => $cashierExternalIds,
                'target_role' => User::ROLE_CASHIER,
                // QR Static & Shipping tidak membacakan rincian menu
                'include_items_tts' => !$isQrisStaticNotif && !$isShippingNotif,
                'items_tts_summary' => ($isQrisStaticNotif || $isShippingNotif) ? '' : $itemsTtsSummary,
            ];
        }

        $anySent = false;
        $responses = [];

        foreach ($batches as $groupKey => $batch) {
            try {
                $payload = [
                    'app_id' => $appId,
                    'target_channel' => 'push',
                    'include_aliases' => ['external_id' => $batch['external_ids']],
                    'headings' => ['en' => $notification->title, 'id' => $notification->title],
                    'contents' => ['en' => $notification->body, 'id' => $notification->body],
                    // web_url: hanya untuk Web Push. Di aplikasi mobile, klik notifikasi ditangani
                    // oleh aplikasi (membuka halaman Notifikasi / Pesanan) lewat additionalData.
                    'web_url' => $url,
                    'web_push_topic' => $isShippingNotif
                        ? 'order-' . ($notification->order_id ?? $notification->id) . '-' . $notification->event
                        : ($notification->order_id
                            ? 'order-' . $notification->order_id
                            : 'notif-' . $notification->id),
                    'chrome_web_icon' => asset('favicon-192x192.png'),
                    // Android channel native:
                    // - COD / Cancel -> naumil_cod_v2 (notif_pembelian.wav)
                    // - Pembayaran Tunai (Cash) / QRIS / Online Direct -> naumil_direct_v2 (notif_pembayaran.wav)
                    'existing_android_channel_id' => $androidChannelId,
                    'android_sound' => $androidSound,
                    'priority' => 10,
                    'data' => array_merge($baseData, [
                        'target_role' => $batch['target_role'],
                        'include_items_tts' => $batch['include_items_tts'],
                        'items_tts_summary' => $batch['items_tts_summary'],
                    ]),
                ];

                $response = Http::withHeaders(['Authorization' => 'Key ' . $apiKey])
                    ->acceptJson()
                    ->asJson()
                    ->timeout(8)
                    ->post(config('onesignal.api_url'), $payload);

                $resJson = $response->json();
                $hasErrors = !empty($resJson['errors']);
                $isSent = $response->successful() && !$hasErrors && !empty($resJson['id']);

                // Auto-heal: jika OneSignal menolak external_id karena subscription perangkat sempat berstatus
                // notification_types=0 (NO_PERMISSION) / enabled=false padahal FCM token aktif, aktifkan lalu kirim ulang.
                if (!$isSent && $this->healOneSignalSubscriptions($appId, $apiKey, $batch['external_ids'])) {
                    $response = Http::withHeaders(['Authorization' => 'Key ' . $apiKey])
                        ->acceptJson()
                        ->asJson()
                        ->timeout(8)
                        ->post(config('onesignal.api_url'), $payload);
                    $resJson = $response->json();
                    $hasErrors = !empty($resJson['errors']);
                    $isSent = $response->successful() && !$hasErrors && !empty($resJson['id']);
                }

                if ($isSent) {
                    $anySent = true;
                }

                $responses[$groupKey] = [
                    'status' => $isSent ? 'sent' : 'failed',
                    'http' => $response->status(),
                    'body' => $resJson ?? mb_substr($response->body(), 0, 500),
                ];
            } catch (\Throwable $e) {
                Log::warning("OneSignal push ({$groupKey}) gagal: " . $e->getMessage());
                $responses[$groupKey] = [
                    'status' => 'failed',
                    'error' => mb_substr($e->getMessage(), 0, 500),
                ];
            }
        }

        $notification->update([
            'push_status' => $anySent ? 'sent' : 'failed',
            'push_response' => mb_substr(json_encode($responses, JSON_UNESCAPED_UNICODE) ?: '', 0, 2000),
        ]);
    }

    /**
     * Pastikan seluruh subscription AndroidPush milik user aktif (enabled=true, notification_types=1)
     * dan bersihkan subscription kosong (tanpa FCM token) di server OneSignal.
     */
    public function ensureUserOneSignalEnabled(User $user): void
    {
        if (!($user->isStoreAdmin() || $user->isCashier())) {
            return;
        }
        $appId = (string) config('onesignal.app_id');
        $apiKey = (string) config('onesignal.rest_api_key');
        if ($appId === '' || $apiKey === '') {
            return;
        }
        $extId = (string) config('onesignal.external_id_prefix') . $user->id;
        $this->healOneSignalSubscriptions($appId, $apiKey, [$extId]);
    }

    /**
     * Memulihkan subscription OneSignal yang memiliki FCM token valid tetapi berstatus enabled=false / notification_types<=0.
     */
    public function healOneSignalSubscriptions(string $appId, string $apiKey, array $externalIds): bool
    {
        $healedAny = false;
        foreach (array_unique($externalIds) as $extId) {
            if (!is_string($extId) || trim($extId) === '') {
                continue;
            }
            try {
                $userUrl = "https://api.onesignal.com/apps/{$appId}/users/by/external_id/{$extId}";
                $res = Http::withHeaders(['Authorization' => 'Key ' . $apiKey])
                    ->acceptJson()
                    ->timeout(6)
                    ->get($userUrl);

                if (!$res->successful()) {
                    continue;
                }

                $subs = $res->json('subscriptions') ?? [];
                foreach ($subs as $sub) {
                    $subId = (string) ($sub['id'] ?? '');
                    $token = trim((string) ($sub['token'] ?? ''));
                    $enabled = (bool) ($sub['enabled'] ?? false);
                    $nt = (int) ($sub['notification_types'] ?? 0);

                    if ($subId === '') {
                        continue;
                    }

                    $subUrl = "https://api.onesignal.com/apps/{$appId}/subscriptions/{$subId}";
                    if ($token === '') {
                        Http::withHeaders(['Authorization' => 'Key ' . $apiKey])
                            ->timeout(5)
                            ->delete($subUrl);
                    } elseif (!$enabled || $nt !== 1) {
                        $patchRes = Http::withHeaders(['Authorization' => 'Key ' . $apiKey])
                            ->acceptJson()
                            ->asJson()
                            ->timeout(6)
                            ->patch($subUrl, [
                                'subscription' => [
                                    'enabled' => true,
                                    'notification_types' => 1,
                                ],
                            ]);
                        if ($patchRes->successful()) {
                            $healedAny = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::debug("OneSignal heal ({$extId}) dilewati: " . $e->getMessage());
            }
        }

        return $healedAny;
    }
}

