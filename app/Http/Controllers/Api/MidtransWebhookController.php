<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Store;
use App\Models\OrderStatusLog;
use App\Events\OrderStatusUpdated;
use App\Services\MidtransPaymentService;
use App\Services\StoreNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    /**
     * Handle incoming notification from Midtrans
     */
    public function handle(Request $request, ?string $store_slug = null)
    {
        $rawContent = (string) $request->getContent();
        $payload = $request->all();

        if (empty($payload) && !empty($rawContent)) {
            $decoded = json_decode($rawContent, true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        // 1. Full Logging
        $logData = [
            'timestamp'  => now()->toDateTimeString(),
            'method'     => $request->method(),
            'full_url'   => $request->fullUrl(),
            'store_slug' => $store_slug,
            'client_ip'  => $request->ip(),
            'raw_body'   => $rawContent,
            'payload'    => $payload,
        ];

        Log::info("=== [MIDTRANS NOTIFICATION RECEIVED] ===", $logData);

        try {
            $logLine = "[" . now()->toIso8601String() . "] " . json_encode($logData) . PHP_EOL;
            @file_put_contents(storage_path('logs/midtrans_notification.log'), $logLine, FILE_APPEND);
        } catch (\Throwable $e) {}

        // 2. Handle GET probes (health checks)
        if ($request->isMethod('GET')) {
            return response()->json([
                'status' => 'success',
                'message' => 'Midtrans notification webhook endpoint is active and listening.',
                'store' => $store_slug ?? 'all',
                'server_time' => now()->toIso8601String(),
            ], 200);
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $incomingSignature = (string) ($payload['signature_key'] ?? '');
        $transactionStatus = strtolower((string) ($payload['transaction_status'] ?? ''));
        $fraudStatus = strtolower((string) ($payload['fraud_status'] ?? ''));
        $paymentType = (string) ($payload['payment_type'] ?? 'midtrans');

        if (empty($orderId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'No order_id in payload',
            ], 400);
        }

        // If this is a test simulation transaction from admin
        if (str_starts_with($orderId, 'TEST-')) {
            Log::info("[MIDTRANS NOTIFICATION] Test simulation order processed: {$orderId}, status: {$transactionStatus}");
            return response()->json([
                'status' => 'success',
                'message' => 'Test transaction notification acknowledged',
                'order_id' => $orderId,
                'transaction_status' => $transactionStatus,
            ], 200);
        }

        // 3. Resolve Order (termasuk transaksi topup selisih ongkir berakhiran "-SHIP-xxxxxx")
        $isShippingTopup = str_contains($orderId, '-SHIP-');
        $baseOrderNumber = $isShippingTopup ? explode('-SHIP-', $orderId, 2)[0] : $orderId;

        $order = Order::with(['store', 'client'])->where('order_number', $baseOrderNumber)->first();
        if (!$order) {
            // Also attempt strip prefixes or find by payment_id
            $order = Order::with(['store', 'client'])->where('payment_id', $orderId)->first();
        }

        $service = new MidtransPaymentService();
        $isSettled = ($transactionStatus === 'settlement')
            || ($transactionStatus === 'capture' && $fraudStatus === 'accept');

        // 3a. Settlement untuk pembayaran kekurangan selisih ongkir KiriminAja
        if ($order && $isShippingTopup) {
            $store = $order->store;
            if ($store && !empty($incomingSignature)) {
                $serverKey = trim($store->active_midtrans_server_key ?? '');
                if ($serverKey !== '' && !$service->verifySignature($payload, $serverKey)) {
                    return response()->json(['status' => 'error', 'message' => 'Invalid signature key'], 401);
                }
            }
            if ($isSettled) {
                app(\App\Services\KiriminAja\ShippingService::class)
                    ->markShippingTopupPaid($order, 'Webhook Midtrans (' . $paymentType . ')');
            }
            return response()->json([
                'status' => 'success',
                'message' => 'Shipping topup notification processed',
                'order_id' => $orderId,
                'transaction_status' => $transactionStatus,
            ], 200);
        }

        // 3b. Jika tidak ada Order di database, cek apakah ini pembayaran QR Static Midtrans (GoPay Static QRIS).
        // Pada QR Static Midtrans, tidak ada order yang dibuat sebelumnya via API — Midtrans langsung mengirim
        // webhook settlement dengan payment_type="qris" dan order_id sistem (umumnya "QRIS-xxx").
        if (!$order) {
            $isQrisStaticCandidate = str_contains(strtolower($paymentType), 'qris')
                || str_starts_with(strtoupper($orderId), 'QRIS-');

            if ($isQrisStaticCandidate) {
                [$resolvedStore, $isStaticSigValid] = $this->resolveStoreForStaticQris($service, $payload, $store_slug);

                if (!$isStaticSigValid) {
                    if ($resolvedStore || !empty($incomingSignature)) {
                        Log::warning("[MIDTRANS STATIC QRIS] Signature key invalid or store key mismatch for {$orderId}!", [
                            'store_slug' => $store_slug,
                            'merchant_id' => $payload['merchant_id'] ?? null,
                            'received_signature' => $incomingSignature,
                        ]);

                        return response()->json([
                            'status' => 'error',
                            'message' => 'Invalid signature key',
                        ], 401);
                    }
                }

                if ($resolvedStore && $isStaticSigValid) {
                    if ($isSettled && (float) $grossAmount > 0) {
                        $notification = app(StoreNotificationService::class)
                            ->notifyStaticQrisPayment($resolvedStore, $payload);

                        Log::info("[MIDTRANS STATIC QRIS] Payment settled & notification dispatched.", [
                            'store_id' => $resolvedStore->id,
                            'store_slug' => $resolvedStore->slug,
                            'order_id' => $orderId,
                            'transaction_id' => $payload['transaction_id'] ?? null,
                            'gross_amount' => $grossAmount,
                            'issuer' => $payload['issuer'] ?? null,
                            'notification_id' => $notification?->id,
                        ]);

                        return response()->json([
                            'status' => 'success',
                            'mode' => 'static_qris',
                            'message' => 'Static QRIS payment notification processed successfully',
                            'store_id' => $resolvedStore->id,
                            'order_id' => $orderId,
                            'transaction_id' => $payload['transaction_id'] ?? null,
                            'gross_amount' => (float) $grossAmount,
                            'payment_status' => 'paid',
                            'notification_id' => $notification?->id,
                        ], 200);
                    }

                    Log::info("[MIDTRANS STATIC QRIS] Non-settled notification acknowledged: {$orderId} ({$transactionStatus})");

                    return response()->json([
                        'status' => 'success',
                        'mode' => 'static_qris',
                        'message' => 'Static QRIS notification acknowledged (not settled)',
                        'order_id' => $orderId,
                        'transaction_status' => $transactionStatus,
                    ], 200);
                }
            }

            Log::warning("[MIDTRANS NOTIFICATION] Order not found for order_id: {$orderId}");
            return response()->json([
                'status' => 'error',
                'message' => "Order {$orderId} not found",
            ], 404);
        }

        $store = $order->store;
        if (!$store && $store_slug) {
            $store = Store::where('slug', $store_slug)->orWhere('code', $store_slug)->first();
        }

        // 4. Verify Signature Key
        $isSignatureValid = false;

        if ($store) {
            $isSignatureValid = $this->verifyStoreSignature($service, $store, $payload);
        }

        if (!$isSignatureValid && !empty($incomingSignature)) {
            Log::warning("[MIDTRANS NOTIFICATION] Signature key mismatch for order {$orderId}!", [
                'received_signature' => $incomingSignature,
            ]);
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid signature key',
            ], 401);
        }

        // 5. Update Order Payment Status based on Midtrans Transaction Status
        if ($isSettled) {
            if ($order->payment_status !== 'paid') {
                $order->update([
                    'payment_status' => 'paid',
                    'status' => in_array($order->status, [Order::STATUS_CONFIRMED, 'pending', 'Order Konfirmed']) ? Order::STATUS_PROCESSING : $order->status,
                    'payment_payload' => array_merge((array) $order->payment_payload, [
                        'last_notification' => $payload,
                        'settled_at' => now()->toIso8601String(),
                    ]),
                ]);

                OrderStatusLog::create([
                    'order_id' => $order->id,
                    'status' => $order->status,
                    'note' => "Pembayaran terkonfirmasi lunas via Midtrans ({$paymentType} - {$transactionStatus}).",
                ]);

                try {
                    broadcast(new OrderStatusUpdated($order))->toOthers();
                } catch (\Throwable $e) {}

                Log::info("[MIDTRANS NOTIFICATION] Order #{$order->order_number} marked as PAID.");
            }
        } elseif (in_array($transactionStatus, ['deny', 'cancel', 'expire', 'failure'])) {
            if ($order->payment_status !== 'paid') {
                $order->update([
                    'payment_status' => ($transactionStatus === 'expire') ? 'expired' : 'failed',
                    'payment_payload' => array_merge((array) $order->payment_payload, [
                        'last_notification' => $payload,
                        'failed_at' => now()->toIso8601String(),
                    ]),
                ]);

                OrderStatusLog::create([
                    'order_id' => $order->id,
                    'status' => $order->status,
                    'note' => "Pembayaran Midtrans tidak berhasil ({$transactionStatus}).",
                ]);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Notification processed successfully',
            'order_number' => $order->order_number,
            'payment_status' => $order->payment_status,
        ], 200);
    }

    /**
     * Verifikasi SHA512 signature key Midtrans terhadap kandidat Server Key milik store (aktif, production, sandbox).
     */
    protected function verifyStoreSignature(MidtransPaymentService $service, Store $store, array $payload): bool
    {
        $serverKeys = array_values(array_unique(array_filter([
            trim((string) ($store->active_midtrans_server_key ?? '')),
            trim((string) ($store->midtrans_server_key_production ?? '')),
            trim((string) ($store->midtrans_server_key ?? '')),
        ])));

        foreach ($serverKeys as $key) {
            if ($service->verifySignature($payload, $key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolusi toko pemilik transaksi QR Static Midtrans dengan 3 strategi berjenjang
     * dan validasi kriptografi SHA512 signature_key wajib lolos:
     * 1. Parameter {store_slug} di URL webhook
     * 2. Field merchant_id di payload webhook (cocokkan ke midtrans_merchant_id_production / midtrans_merchant_id)
     * 3. Pencocokan langsung signature_key terhadap seluruh toko aktif yang mengonfigurasi Server Key Midtrans
     *
     * @return array{0: ?Store, 1: bool}
     */
    protected function resolveStoreForStaticQris(
        MidtransPaymentService $service,
        array $payload,
        ?string $storeSlug
    ): array {
        // 1. Jika URL webhook mencantumkan {store_slug}
        if (!empty($storeSlug)) {
            $store = Store::where('slug', $storeSlug)->orWhere('code', $storeSlug)->first();
            if ($store) {
                return [$store, $this->verifyStoreSignature($service, $store, $payload)];
            }
        }

        // 2. Jika payload mencantumkan merchant_id Midtrans (mis. G123456789)
        $merchantId = trim((string) ($payload['merchant_id'] ?? ''));
        if ($merchantId !== '') {
            $merchantStores = Store::where('midtrans_merchant_id_production', $merchantId)
                ->orWhere('midtrans_merchant_id', $merchantId)
                ->get();

            foreach ($merchantStores as $candidate) {
                if ($this->verifyStoreSignature($service, $candidate, $payload)) {
                    return [$candidate, true];
                }
            }

            if ($merchantStores->isNotEmpty()) {
                return [$merchantStores->first(), false];
            }
        }

        // 3. Fallback: cocokkan signature_key terhadap semua toko yang menyimpan Midtrans Server Key
        $storesWithKeys = Store::where(function ($q) {
            $q->whereNotNull('midtrans_server_key_production')
                ->where('midtrans_server_key_production', '!=', '')
                ->orWhere(function ($q2) {
                    $q2->whereNotNull('midtrans_server_key')
                        ->where('midtrans_server_key', '!=', '');
                });
        })->get();

        foreach ($storesWithKeys as $candidate) {
            if ($this->verifyStoreSignature($service, $candidate, $payload)) {
                return [$candidate, true];
            }
        }

        return [null, false];
    }
}

