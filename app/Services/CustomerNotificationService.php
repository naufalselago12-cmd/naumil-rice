<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CustomerNotification;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Mail\CustomerActivationMail;
use App\Mail\CustomerGoogleLoginOtpMail;
use App\Mail\CustomerPasswordResetOtpMail;
use App\Mail\OrderReadyNotificationMail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class CustomerNotificationService
{
    /**
     * Send activation link email to a registered client
     */
    public function sendActivationEmail(Client $client): bool
    {
        if (empty($client->email)) {
            Log::info('Skipping activation email: client has no email', ['client_id' => $client->id]);
            return false;
        }

        try {
            if (empty($client->activation_token)) {
                $client->generateActivationToken();
            }

            Mail::to($client->email)->send(new CustomerActivationMail($client));

            Log::info('Activation email sent successfully', [
                'client_id' => $client->id,
                'email' => $client->email,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to send activation email', [
                'client_id' => $client->id,
                'email' => $client->email,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Send 6-digit password reset OTP email to a loyalty customer
     */
    public function sendPasswordResetOtpEmail(Client $client, string $otp): bool
    {
        if (empty($client->email)) {
            Log::info('Skipping password reset OTP email: client has no email', ['client_id' => $client->id]);
            return false;
        }

        try {
            Mail::to($client->email)->send(new CustomerPasswordResetOtpMail($client, $otp));

            Log::info('Password reset OTP email sent successfully', [
                'client_id' => $client->id,
                'email' => $client->email,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to send password reset OTP email', [
                'client_id' => $client->id,
                'email' => $client->email,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Send 6-digit login verification OTP email after Google OAuth authentication
     */
    public function sendGoogleLoginOtpEmail(Client $client, string $otp): bool
    {
        if (empty($client->email)) {
            Log::info('Skipping Google login OTP email: client has no email', ['client_id' => $client->id]);
            return false;
        }

        try {
            Mail::to($client->email)->send(new CustomerGoogleLoginOtpMail($client, $otp, true));

            Log::info('Google login OTP email sent successfully', [
                'client_id' => $client->id,
                'email' => $client->email,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Primary Google login OTP email with inline logo failed, retrying with URL logo', [
                'client_id' => $client->id,
                'email' => $client->email,
                'error' => $e->getMessage(),
            ]);

            try {
                Mail::to($client->email)->send(new CustomerGoogleLoginOtpMail($client, $otp, false));

                Log::info('Google login OTP email sent successfully (URL logo fallback)', [
                    'client_id' => $client->id,
                    'email' => $client->email,
                ]);

                return true;
            } catch (\Throwable $retryEx) {
                Log::error('Failed to send Google login OTP email', [
                    'client_id' => $client->id,
                    'email' => $client->email,
                    'error' => $retryEx->getMessage(),
                ]);
                return false;
            }
        }
    }

    /**
     * Send order ready notification email when order status becomes Order Ready
     */
    public function sendOrderReadyNotification(Order $order): bool
    {
        $order->loadMissing(['client', 'store', 'items.menu']);

        $client = $order->client;
        if (!$client || empty($client->email)) {
            Log::info('Skipping order ready email: no client email', ['order_id' => $order->id]);
            return false;
        }

        try {
            Mail::to($client->email)->send(new OrderReadyNotificationMail($order));

            OrderStatusLog::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_READY,
                'note' => 'Notifikasi email Menu Ready berhasil dikirim ke ' . $client->email,
            ]);

            Log::info('Order ready email notification sent successfully', [
                'order_number' => $order->order_number,
                'client_email' => $client->email,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to send order ready email', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Buat riwayat notifikasi pelanggan (Web Storefront) & kirim OneSignal Web Push
     * untuk seluruh perubahan status pengiriman KiriminAja.
     */
    public function notifyKiriminAjaStatus(
        Order $order,
        string $event,
        string $title,
        string $body,
        array $data = [],
        ?string $externalRef = null
    ): ?CustomerNotification {
        try {
            if (!$order->client_id) {
                return null;
            }

            $ref = $externalRef ?: sprintf(
                'cust_ka:%d:%s:%s',
                $order->id,
                $event,
                md5(json_encode([
                    $order->shipping_status,
                    $order->ka_order_id,
                    $order->ka_awb,
                    $data['shipping_note'] ?? null,
                ]))
            );

            $existing = CustomerNotification::where('client_id', $order->client_id)
                ->where('external_ref', $ref)
                ->first();
            if ($existing) {
                return $existing;
            }

            try {
                $notification = CustomerNotification::create([
                    'client_id' => $order->client_id,
                    'store_id' => $order->store_id,
                    'order_id' => $order->id,
                    'external_ref' => mb_substr($ref, 0, 140),
                    'type' => CustomerNotification::TYPE_SHIPPING,
                    'event' => $event,
                    'title' => $title,
                    'body' => $body,
                    'data' => $data,
                ]);
            } catch (QueryException $e) {
                return CustomerNotification::where('client_id', $order->client_id)
                    ->where('external_ref', mb_substr($ref, 0, 140))
                    ->first();
            }

            $notifId = $notification->id;
            app()->terminating(function () use ($notifId) {
                $this->sendCustomerPush($notifId);
            });

            return $notification;
        } catch (\Throwable $e) {
            Log::error('CustomerNotification KiriminAja gagal dibuat: ' . $e->getMessage(), [
                'order_id' => $order->id,
                'event' => $event,
            ]);
            return null;
        }
    }

    /**
     * Kirim OneSignal Web Push ke pelanggan Storefront via external_id ("naumil-customer-{client_id}").
     */
    public function sendCustomerPush(int $notificationId): void
    {
        $notification = CustomerNotification::with('order')->find($notificationId);
        if (!$notification || !$notification->client_id) {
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

        $prefix = (string) config('onesignal.customer_external_id_prefix', 'naumil-customer-');
        $externalId = $prefix . $notification->client_id;
        $orderNumber = $notification->data['order_number'] ?? $notification->order?->order_number ?? '';
        $traceUrl = $orderNumber !== ''
            ? url('/trace/' . $orderNumber)
            : url('/customer/profile');

        $payload = [
            'app_id' => $appId,
            'target_channel' => 'push',
            'include_aliases' => ['external_id' => [$externalId]],
            'headings' => ['en' => $notification->title, 'id' => $notification->title],
            'contents' => ['en' => $notification->body, 'id' => $notification->body],
            'web_url' => $traceUrl,
            'web_push_topic' => 'customer-ka-' . ($notification->order_id ?? $notification->id) . '-' . $notification->event,
            'chrome_web_icon' => asset('favicon-192x192.png'),
            'data' => [
                'customer_notification_id' => $notification->id,
                'type' => $notification->type,
                'event' => $notification->event,
                'order_id' => $notification->order_id,
                'order_number' => $orderNumber,
                'shipping_status' => $notification->data['shipping_status'] ?? '',
                'ka_awb' => $notification->data['ka_awb'] ?? '',
                'url' => $traceUrl,
            ],
        ];

        try {
            $response = Http::withHeaders(['Authorization' => 'Key ' . $apiKey])
                ->acceptJson()
                ->asJson()
                ->timeout(8)
                ->post(config('onesignal.api_url'), $payload);

            $resJson = $response->json();
            $hasErrors = !empty($resJson['errors']);
            $isSent = $response->successful() && !$hasErrors && !empty($resJson['id']);

            $notification->update([
                'push_status' => $isSent ? 'sent' : 'failed',
                'push_response' => mb_substr(json_encode($resJson ?? $response->body(), JSON_UNESCAPED_UNICODE) ?: '', 0, 2000),
            ]);
        } catch (\Throwable $e) {
            Log::warning('OneSignal customer web push gagal: ' . $e->getMessage(), [
                'client_id' => $notification->client_id,
            ]);
            $notification->update([
                'push_status' => 'failed',
                'push_response' => mb_substr($e->getMessage(), 0, 500),
            ]);
        }
    }
}
