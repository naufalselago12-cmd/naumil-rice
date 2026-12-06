<?php

namespace App\Services;

use App\Models\Store;
use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MayarPaymentService
{
    public const SANDBOX_URL = 'https://api.mayar.io/hl/v1';
    public const PRODUCTION_URL = 'https://api.mayar.id/hl/v1';

    /**
     * Get Base API URL based on store environment
     */
    public static function getBaseUrl(string $environment = 'sandbox'): string
    {
        return strtolower($environment) === 'production' 
            ? self::PRODUCTION_URL 
            : self::SANDBOX_URL;
    }

    /**
     * Create Mayar Payment Link / Invoice for an Order
     */
    public function createPaymentLink(Store $store, Order $order): array
    {
        $environment = $store->mayar_environment ?? 'sandbox';
        $apiKey = trim($store->active_mayar_api_key ?? ($environment === 'production' ? ($store->mayar_api_key_production ?: $store->mayar_api_key) : $store->mayar_api_key) ?? '');

        if (empty($apiKey)) {
            return [
                'success' => false,
                'message' => 'API Key Mayar.id (' . strtoupper($environment) . ') belum dikonfigurasi pada cabang ini.',
            ];
        }

        $baseUrl = self::getBaseUrl($environment);
        $endpoint = "{$baseUrl}/payment/create";

        $client = $order->client;
        $customerName = $client->name ?? 'Pelanggan Naumil Store';
        $customerEmail = !empty($client->email) ? $client->email : ($client->whatsapp . '@naumilrice.com');
        $customerMobile = preg_replace('/[^0-9]/', '', $client->whatsapp ?? '');
        if (str_starts_with($customerMobile, '0')) {
            $customerMobile = '62' . substr($customerMobile, 1);
        }

        $payload = [
            'name' => $customerName,
            'email' => $customerEmail,
            'mobile' => $customerMobile ?: '628120000000',
            'amount' => (int) round($order->total_amount),
            'description' => "Pesanan #{$order->order_number} ({$store->name})",
            'redirectUrl' => url('/payment/mayar/return?order=' . $order->order_number),
            'expiredAt' => now()->addHours(24)->toIso8601String(),
        ];

        try {
            $response = Http::timeout(15)
                ->withToken($apiKey)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post($endpoint, $payload);

            if ($response->successful()) {
                $json = $response->json();
                $data = $json['data'] ?? [];
                
                // Mayar link is usually in data.link or data.paymentUrl or data.url
                $paymentUrl = $data['link'] ?? $data['paymentUrl'] ?? $data['url'] ?? null;
                $paymentId = $data['id'] ?? $data['transactionId'] ?? $data['transaction_id'] ?? null;

                if ($paymentUrl) {
                    $order->update([
                        'payment_url' => $paymentUrl,
                        'payment_id' => $paymentId,
                        'payment_payload' => array_merge($json, [
                            'extracted_id' => $data['id'] ?? null,
                            'extracted_transaction_id' => $data['transaction_id'] ?? $data['transactionId'] ?? null,
                            'extracted_payment_link_id' => $data['paymentLinkId'] ?? null,
                            'extracted_link' => $paymentUrl,
                        ]),
                    ]);

                    return [
                        'success' => true,
                        'payment_url' => $paymentUrl,
                        'payment_id' => $paymentId,
                        'data' => $json,
                    ];
                }
            }

            $rawMsg = $response->json('messages') ?? $response->json('message') ?? $response->body();
            if (str_contains(strtolower($rawMsg), 'scope not allowed to write')) {
                $friendlyMsg = 'API Key Mayar tidak memiliki izin WRITE. Harap buat API Key baru di dashboard Mayar.id dan centang izin WRITE / Full Access.';
            } else {
                $friendlyMsg = 'Gagal membuat link pembayaran Mayar: ' . $rawMsg;
            }

            Log::warning('Mayar Payment Link Failed', [
                'status' => $response->status(),
                'response' => $response->body(),
                'order' => $order->order_number,
            ]);

            return [
                'success' => false,
                'message' => $friendlyMsg,
                'status_code' => $response->status(),
            ];
        } catch (\Exception $e) {
            Log::error('Mayar API Exception: ' . $e->getMessage(), [
                'order' => $order->order_number,
            ]);

            return [
                'success' => false,
                'message' => 'Terjadi kendala koneksi ke server Mayar: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Create Mayar Payment Link specifically for shipping cost shortfall (topup).
     */
    public function createShippingTopupLink(
        Store $store,
        Order $order,
        int $amount,
        string $courierLabel
    ): array {
        $environment = $store->mayar_environment ?? 'sandbox';
        $apiKey = trim($store->active_mayar_api_key ?? ($environment === 'production' ? ($store->mayar_api_key_production ?: $store->mayar_api_key) : $store->mayar_api_key) ?? '');

        if (empty($apiKey)) {
            return [
                'success' => false,
                'message' => 'API Key Mayar.id belum dikonfigurasi pada cabang ini.',
            ];
        }

        $client = $order->client;
        $customerName = $client->name ?? 'Pelanggan Naumil Store';
        $customerEmail = !empty($client->email) ? $client->email : ($client->whatsapp . '@naumilrice.com');
        $customerMobile = preg_replace('/[^0-9]/', '', $client->whatsapp ?? '');
        if (str_starts_with($customerMobile, '0')) {
            $customerMobile = '62' . substr($customerMobile, 1);
        }

        $payload = [
            'name' => $customerName,
            'email' => $customerEmail,
            'mobile' => $customerMobile ?: '628120000000',
            'amount' => max(1, $amount),
            'description' => "Kekurangan Ongkir #{$order->order_number} ({$courierLabel})",
            'redirectUrl' => url('/trace/' . urlencode($order->order_number)),
            'expiredAt' => now()->addHours(24)->toIso8601String(),
        ];

        try {
            $response = Http::timeout(15)
                ->withToken($apiKey)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post(self::getBaseUrl($environment) . '/payment/create', $payload);

            if ($response->successful()) {
                $json = $response->json();
                $data = $json['data'] ?? [];
                $paymentUrl = $data['link'] ?? $data['paymentUrl'] ?? $data['url'] ?? null;
                $paymentId = $data['id'] ?? $data['transactionId'] ?? $data['transaction_id'] ?? null;

                if ($paymentUrl) {
                    return [
                        'success' => true,
                        'gateway_provider' => Store::GATEWAY_PROVIDER_MAYAR,
                        'payment_id' => $paymentId,
                        'payment_url' => $paymentUrl,
                        'snap_token' => null,
                        'environment' => $environment,
                    ];
                }
            }

            $rawMsg = $response->json('messages') ?? $response->json('message') ?? $response->body();
            return [
                'success' => false,
                'message' => 'Gagal membuat link kekurangan ongkir Mayar: ' . $rawMsg,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Kendala koneksi ke server Mayar: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check Mayar payment status by explicit invoice/payment ID.
     */
    public function checkPaymentStatusById(Store $store, string $paymentId): array
    {
        $environment = $store->mayar_environment ?? 'sandbox';
        $apiKey = trim($store->active_mayar_api_key ?? ($environment === 'production' ? ($store->mayar_api_key_production ?: $store->mayar_api_key) : $store->mayar_api_key) ?? '');
        if (empty($apiKey) || empty($paymentId)) {
            return ['success' => false, 'is_paid' => false, 'message' => 'API Key atau Payment ID kosong.'];
        }

        try {
            $response = Http::timeout(8)
                ->withToken($apiKey)
                ->get(self::getBaseUrl($environment) . "/invoice/{$paymentId}");

            if ($response->successful()) {
                $json = $response->json();
                $data = $json['data'] ?? [];
                $status = strtoupper((string) ($data['status'] ?? $data['paymentStatus'] ?? ''));
                $isPaid = in_array($status, ['SUCCESS', 'PAID', 'SETTLED', 'COMPLETED', 'VERIFIED', 'LUNAS'], true)
                    || !empty($data['paidAt'])
                    || !empty($data['paid_at'])
                    || ($data['isPaid'] ?? false) === true;

                return [
                    'success' => true,
                    'is_paid' => $isPaid,
                    'status' => $status ?: 'PENDING',
                    'message' => $isPaid ? 'Lunas' : 'Belum lunas',
                ];
            }
        } catch (\Throwable $e) {
        }

        return ['success' => false, 'is_paid' => false, 'message' => 'Pembayaran belum terkonfirmasi lunas.'];
    }

    /**
     * Test API connection with given credentials
     */
    public function testConnection(string $apiKey, string $environment = 'sandbox'): array
    {
        $apiKey = trim($apiKey);
        if (empty($apiKey)) {
            return [
                'success' => false,
                'message' => 'API Key tidak boleh kosong.',
            ];
        }

        // Check JWT payload scope if token is JWT
        $parts = explode('.', $apiKey);
        if (count($parts) === 3) {
            $jwtPayload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
            if (is_array($jwtPayload) && isset($jwtPayload['scope'])) {
                $scope = (array) $jwtPayload['scope'];
                $hasWrite = (!empty($scope['write']) && $scope['write'] !== false)
                    || (!empty($scope['full']) && $scope['full'] !== false)
                    || in_array('write', array_keys($scope), true)
                    || in_array('write', $scope, true);

                if (!$hasWrite) {
                    return [
                        'success' => false,
                        'message' => 'API Key terhubung, tetapi HANYA memiliki izin READ. Harap buat API Key baru di dashboard Mayar.id dan pastikan mencentang izin WRITE (Create Payment Link).',
                        'scope' => $scope,
                    ];
                }
            }
        }

        $baseUrl = self::getBaseUrl($environment);

        try {
            // Test ping or test dummy minimal request to check token validity
            $response = Http::timeout(10)
                ->withToken($apiKey)
                ->get("{$baseUrl}/balance");

            // Even if balance is 404, check if 401 Unauthorized
            if ($response->status() === 401 || $response->status() === 403) {
                return [
                    'success' => false,
                    'message' => 'Koneksi Ditolak (401/403): API Key Mayar tidak valid atau belum diaktifkan.',
                ];
            }

            return [
                'success' => true,
                'message' => 'API Key Mayar terhubung dengan baik (' . strtoupper($environment) . '). Izin READ/WRITE siap.',
                'status_code' => $response->status(),
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Gagal menghubungi server Mayar: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Actively query Mayar API to verify invoice/payment status for an Order
     */
    public function checkPaymentStatus(Store $store, Order $order): array
    {
        $environment = $store->mayar_environment ?? 'sandbox';
        $apiKey = trim($store->active_mayar_api_key ?? ($environment === 'production' ? ($store->mayar_api_key_production ?: $store->mayar_api_key) : $store->mayar_api_key) ?? '');
        if (empty($apiKey)) {
            return ['success' => false, 'message' => 'API Key (' . strtoupper($environment) . ') belum dikonfigurasi.'];
        }

        // Collect all potential IDs for this invoice/payment
        $payload = is_array($order->payment_payload) ? $order->payment_payload : [];
        $payloadData = $payload['data'] ?? [];

        $candidateIds = array_unique(array_filter([
            $order->payment_id,
            $payloadData['id'] ?? null,
            $payloadData['transaction_id'] ?? null,
            $payloadData['transactionId'] ?? null,
            $payloadData['paymentLinkId'] ?? null,
            $payload['extracted_id'] ?? null,
            $payload['extracted_transaction_id'] ?? null,
            $payload['extracted_payment_link_id'] ?? null,
        ]));

        $baseUrl = self::getBaseUrl($environment);

        foreach ($candidateIds as $cid) {
            if (empty($cid) || strlen($cid) < 5) continue;

            // Try invoice detail endpoint: /hl/v1/invoice/{id}
            try {
                $response = Http::timeout(8)
                    ->withToken($apiKey)
                    ->get("{$baseUrl}/invoice/{$cid}");

                if ($response->successful()) {
                    $json = $response->json();
                    $data = $json['data'] ?? [];
                    $status = strtoupper($data['status'] ?? $data['paymentStatus'] ?? '');

                    $isPaid = in_array($status, ['SUCCESS', 'PAID', 'SETTLED', 'COMPLETED', 'VERIFIED', 'LUNAS'])
                        || !empty($data['paidAt'])
                        || !empty($data['paid_at'])
                        || ($data['isPaid'] ?? false) === true;

                    if ($isPaid) {
                        return [
                            'success' => true,
                            'is_paid' => true,
                            'status' => $status ?: 'PAID',
                            'data' => $json,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // Continue to next candidate
            }

            // Try payment detail endpoint: /hl/v1/payment/{id}
            try {
                $response = Http::timeout(8)
                    ->withToken($apiKey)
                    ->get("{$baseUrl}/payment/{$cid}");

                if ($response->successful()) {
                    $json = $response->json();
                    $data = $json['data'] ?? [];
                    $status = strtoupper($data['status'] ?? $data['paymentStatus'] ?? '');

                    $isPaid = in_array($status, ['SUCCESS', 'PAID', 'SETTLED', 'COMPLETED', 'VERIFIED', 'LUNAS'])
                        || !empty($data['paidAt'])
                        || !empty($data['paid_at'])
                        || ($data['isPaid'] ?? false) === true;

                    if ($isPaid) {
                        return [
                            'success' => true,
                            'is_paid' => true,
                            'status' => $status ?: 'PAID',
                            'data' => $json,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // Continue to next candidate
            }
        }

        return [
            'success' => false,
            'is_paid' => false,
            'message' => 'Status pembayaran belum terkonfirmasi lunas dari server Mayar.',
        ];
    }
}
