<?php

namespace App\Services\KiriminAja;

use Illuminate\Support\Facades\Log;

/**
 * Logger khusus modul KiriminAja (storage/logs/kiriminaja-YYYY-MM-DD.log).
 * Mencatat judul endpoint per hit, method, URL, Authorization, request payload,
 * HTTP status, durasi (ms), dan response body secara lengkap & rapi.
 */
class KiriminAjaLogger
{
    /**
     * Pemetaan path endpoint KiriminAja -> Judul Endpoint yang jelas per hit.
     */
    public static function resolveTitle(string $method, string $path): string
    {
        $cleanPath = '/' . ltrim(explode('?', $path)[0], '/');

        $exactMap = [
            '/api/mitra/province' => 'Coverage Area - Daftar Provinsi',
            '/api/mitra/city' => 'Coverage Area - Daftar Kota/Kabupaten',
            '/api/mitra/kecamatan' => 'Coverage Area - Daftar Kecamatan',
            '/api/mitra/kelurahan' => 'Coverage Area - Daftar Kelurahan',
            '/api/mitra/v6.1/addresses' => 'Coverage Area - Pencarian Alamat Terpadu',
            '/api/mitra/couriers' => 'Kurir - Daftar Kurir Aktif',
            '/api/mitra/couriers_group' => 'Kurir - Grup Kurir',
            '/api/mitra/courier_services' => 'Kurir - Daftar Layanan Kurir',
            '/api/mitra/v3/set_whitelist_services' => 'Kurir - Set Whitelist Layanan',
            '/api/mitra/set_callback' => 'Webhook - Daftarkan URL Callback',
            '/api/mitra/v6.1/shipping_price' => 'Pricing - Cek Ongkir Express',
            '/api/mitra/v4/instant/pricing' => 'Pricing - Cek Ongkir Instant',
            '/api/mitra/v2/schedules' => 'Pickup - Jadwal Pickup',
            '/api/mitra/v6.2/request_pickup' => 'Order - Buat Pengiriman Express (Request Pickup)',
            '/api/mitra/v6.2/instant/request_pickup' => 'Order - Buat Pengiriman Instant (Request Pickup)',
            '/api/mitra/tracking' => 'Tracking - Lacak Pengiriman Express',
            '/api/mitra/v3/cancel_shipment' => 'Pembatalan - Cancel Shipment Express',
            '/api/mitra/v2/get_payment' => 'Pembayaran - Cek Status Pembayaran',
            '/api/mitra/v6.2/credit/balance' => 'KA Credit - Cek Saldo',
            '/api/mitra/v6.2/pin/validate' => 'KA Credit - Validasi PIN',
        ];

        if (isset($exactMap[$cleanPath])) {
            return $exactMap[$cleanPath];
        }

        if (str_starts_with($cleanPath, '/api/mitra/v4/instant/tracking/')) {
            return 'Tracking - Lacak Pengiriman Instant';
        }
        if (str_starts_with($cleanPath, '/api/mitra/v4/instant/pickup/void/')) {
            return 'Pembatalan - Void Pickup Instant';
        }

        return strtoupper($method) . ' ' . $cleanPath;
    }

    /**
     * Catat setiap outgoing HTTP request & response ke API KiriminAja.
     */
    public static function logOutgoing(
        string $title,
        string $method,
        string $fullUrl,
        string $environment,
        string $authorization,
        array $requestData,
        ?int $statusCode,
        mixed $responseBody,
        float $durationMs,
        ?string $errorMessage = null
    ): void {
        if (!config('kiriminaja.logging.enabled', true)) {
            return;
        }

        $isError = $errorMessage !== null
            || $statusCode === null
            || $statusCode === 0
            || $statusCode >= 400
            || (is_array($responseBody) && array_key_exists('status', $responseBody) && $responseBody['status'] === false);

        $statusLabel = $statusCode !== null && $statusCode > 0
            ? "HTTP {$statusCode}"
            : 'CONNECTION_ERROR';

        $lines = [
            '',
            str_repeat('=', 88),
            "JUDUL ENDPOINT : {$title}",
            str_repeat('-', 88),
            "Arah           : OUTGOING (Aplikasi -> KiriminAja)",
            "Environment    : {$environment}",
            "Endpoint       : " . strtoupper($method) . " {$fullUrl}",
            "Authorization  : {$authorization}",
            "Status         : {$statusLabel} (" . round($durationMs) . " ms)",
        ];

        if ($errorMessage !== null && $errorMessage !== '') {
            $lines[] = "Error          : {$errorMessage}";
        }

        $lines[] = '';
        $lines[] = '>>> REQUEST PAYLOAD:';
        $lines[] = self::pretty($requestData);
        $lines[] = '';
        $lines[] = '<<< RESPONSE BODY:';
        $lines[] = self::pretty($responseBody);
        $lines[] = str_repeat('=', 88);

        self::write($isError ? 'warning' : 'info', implode(PHP_EOL, $lines));
    }

    /**
     * Catat setiap incoming webhook callback dari KiriminAja.
     */
    public static function logWebhook(
        string $method,
        string $fullUrl,
        string $ipAddress,
        string $authorization,
        array $requestHeaders,
        mixed $requestPayload,
        int $responseStatus,
        array $responseBody,
        float $durationMs,
        ?string $note = null
    ): void {
        if (!config('kiriminaja.logging.enabled', true)) {
            return;
        }

        $isError = $responseStatus >= 400;

        $lines = [
            '',
            str_repeat('=', 88),
            'JUDUL ENDPOINT : Webhook Masuk - KiriminAja Callback',
            str_repeat('-', 88),
            'Arah           : INCOMING (KiriminAja -> Aplikasi)',
            "Client IP      : {$ipAddress}",
            "Endpoint       : " . strtoupper($method) . " {$fullUrl}",
            "Authorization  : " . ($authorization !== '' ? $authorization : '(kosong)'),
            "Status         : HTTP {$responseStatus} (" . round($durationMs) . " ms)",
        ];

        if ($note !== null && $note !== '') {
            $lines[] = "Catatan        : {$note}";
        }

        $lines[] = '';
        $lines[] = '>>> REQUEST HEADERS:';
        $lines[] = self::pretty($requestHeaders);
        $lines[] = '';
        $lines[] = '>>> REQUEST PAYLOAD:';
        $lines[] = self::pretty($requestPayload);
        $lines[] = '';
        $lines[] = '<<< RESPONSE BODY:';
        $lines[] = self::pretty($responseBody);
        $lines[] = str_repeat('=', 88);

        self::write($isError ? 'warning' : 'info', implode(PHP_EOL, $lines));
    }

    protected static function write(string $level, string $message): void
    {
        try {
            $channel = (string) config('kiriminaja.logging.channel', 'kiriminaja');
            Log::channel($channel)->{$level}($message);
        } catch (\Throwable $e) {
            Log::{$level}('[KiriminAjaLogger fallback] ' . $message);
        }
    }

    protected static function pretty(mixed $data): string
    {
        if (is_string($data)) {
            $decoded = json_decode($data, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: $data;
            }
            return $data === '' ? '(kosong)' : $data;
        }

        if ($data === null || (is_array($data) && empty($data))) {
            return '{}';
        }

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '(tidak dapat di-encode)';
    }
}
