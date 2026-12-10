<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\CustomerNotificationService;
use App\Services\OrderReceiptHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    /**
     * Resolve Google OAuth credentials from config/services.php with fallback to storage JSON file.
     */
    protected function googleConfig(Request $request): array
    {
        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));
        $redirectUri = trim((string) config('services.google.redirect', ''));

        if ($clientId === '' || $clientSecret === '') {
            $path = (string) config('services.google.credentials_path', storage_path('app/google/client_secret.json'));
            if (is_file($path)) {
                $decoded = json_decode((string) file_get_contents($path), true);
                $web = is_array($decoded['web'] ?? null) ? $decoded['web'] : [];
                if ($clientId === '' && !empty($web['client_id'])) {
                    $clientId = (string) $web['client_id'];
                }
                if ($clientSecret === '' && !empty($web['client_secret'])) {
                    $clientSecret = (string) $web['client_secret'];
                }
                if ($redirectUri === '' && !empty($web['redirect_uris'][0])) {
                    $redirectUri = (string) $web['redirect_uris'][0];
                }
            }
        }

        if ($redirectUri === '') {
            $redirectUri = url('/auth/google/callback');
        }

        return [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
        ];
    }

    /**
     * Sanitize return URL so it always stays on the same origin.
     */
    protected function sanitizeReturnUrl(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '/customer/profile';
        }
        if (str_starts_with($raw, '/') && !str_starts_with($raw, '//')) {
            return $raw;
        }
        $parsed = parse_url($raw);
        $path = $parsed['path'] ?? '/customer/profile';
        $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';
        return (str_starts_with($path, '/') ? $path : '/' . $path) . $query;
    }

    /**
     * Redirect customer to Google OAuth 2.0 consent screen.
     */
    public function redirect(Request $request)
    {
        $cfg = $this->googleConfig($request);
        if ($cfg['client_id'] === '' || $cfg['client_secret'] === '') {
            return redirect('/customer/profile?google_error=' . urlencode('Konfigurasi Google Login belum lengkap di server.'));
        }

        $state = Str::random(40);
        $returnTo = $this->sanitizeReturnUrl($request->query('return_to'));
        $storeId = $request->query('store_id');

        session([
            'google_oauth_state' => $state,
            'google_oauth_return_to' => $returnTo,
            'google_oauth_store_id' => is_numeric($storeId) ? (int) $storeId : null,
        ]);

        $params = http_build_query([
            'client_id' => $cfg['client_id'],
            'redirect_uri' => $cfg['redirect_uri'],
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'online',
            'prompt' => 'select_account',
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . $params);
    }

    /**
     * Handle Google OAuth 2.0 callback, create/link Client account, and log customer in.
     */
    public function callback(Request $request)
    {
        $returnTo = $this->sanitizeReturnUrl(session('google_oauth_return_to', '/customer/profile'));
        $storeId = session('google_oauth_store_id');
        $expectedState = (string) session('google_oauth_state', '');

        session()->forget(['google_oauth_state', 'google_oauth_return_to', 'google_oauth_store_id']);

        if ($request->filled('error')) {
            return $this->redirectWithParam($returnTo, 'google_error', 'Login Google dibatalkan.');
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($code === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
            return $this->redirectWithParam($returnTo, 'google_error', 'Sesi login Google tidak valid atau kedaluwarsa. Silakan coba lagi.');
        }

        $cfg = $this->googleConfig($request);
        if ($cfg['client_id'] === '' || $cfg['client_secret'] === '') {
            return $this->redirectWithParam($returnTo, 'google_error', 'Konfigurasi Google Login belum lengkap.');
        }

        try {
            $tokenRes = Http::asForm()
                ->timeout(12)
                ->post('https://oauth2.googleapis.com/token', [
                    'code' => $code,
                    'client_id' => $cfg['client_id'],
                    'client_secret' => $cfg['client_secret'],
                    'redirect_uri' => $cfg['redirect_uri'],
                    'grant_type' => 'authorization_code',
                ]);

            if (!$tokenRes->successful()) {
                Log::warning('Google OAuth token exchange failed', [
                    'status' => $tokenRes->status(),
                    'body' => $tokenRes->body(),
                ]);
                return $this->redirectWithParam($returnTo, 'google_error', 'Gagal memverifikasi token Google. Silakan coba lagi.');
            }

            $accessToken = (string) $tokenRes->json('access_token', '');
            if ($accessToken === '') {
                return $this->redirectWithParam($returnTo, 'google_error', 'Token akses Google kosong.');
            }

            $userRes = Http::withToken($accessToken)
                ->timeout(10)
                ->get('https://www.googleapis.com/oauth2/v3/userinfo');

            if (!$userRes->successful()) {
                Log::warning('Google OAuth userinfo failed', ['status' => $userRes->status()]);
                return $this->redirectWithParam($returnTo, 'google_error', 'Gagal mengambil profil akun Google.');
            }

            $googleUser = $userRes->json() ?? [];
            $googleId = trim((string) ($googleUser['sub'] ?? ''));
            $email = strtolower(trim((string) ($googleUser['email'] ?? '')));
            $name = trim((string) ($googleUser['name'] ?? ($googleUser['given_name'] ?? 'Pelanggan Google')));
            $avatar = trim((string) ($googleUser['picture'] ?? ''));

            if ($googleId === '' || $email === '') {
                return $this->redirectWithParam($returnTo, 'google_error', 'Akun Google tidak menyertakan email yang valid.');
            }

            $client = DB::transaction(function () use ($googleId, $email, $name, $avatar, $storeId) {
                $client = Client::where('google_id', $googleId)
                    ->orWhere('email', $email)
                    ->first();

                if ($client) {
                    $client->update([
                        'google_id' => $googleId,
                        'avatar' => $avatar !== '' ? $avatar : $client->avatar,
                        'name' => $client->name ?: $name,
                        'email' => $email,
                        'is_loyalty_member' => true,
                    ]);
                } else {
                    $client = Client::create([
                        'name' => $name,
                        'email' => $email,
                        'google_id' => $googleId,
                        'avatar' => $avatar !== '' ? $avatar : null,
                        'whatsapp' => '',
                        'is_loyalty_member' => true,
                        'is_active' => false,
                    ]);
                }

                if ($storeId) {
                    $client->stores()->syncWithoutDetaching([$storeId]);
                }

                return $client;
            });

            // Jika email sudah teraktivasi/terverifikasi sebelumnya, langsung masuk tanpa perlu OTP lagi
            if ($client->isVerified()) {
                session()->forget('google_otp_pending');

                session([
                    'customer_client_id' => $client->id,
                    'customer_email' => $client->email,
                    'customer_name' => $client->name,
                    'customer_is_loyalty' => true,
                ]);

                // Klaim QR Point struk jika ada yang tertunda
                $pendingClaimToken = trim((string) (
                    session('pending_loyalty_claim_token')
                    ?: $request->cookie('naumil_pending_claim_token', '')
                ));
                if ($pendingClaimToken !== '') {
                    OrderReceiptHelper::claimOrderPointsByToken($pendingClaimToken, $client);
                    session()->forget('pending_loyalty_claim_token');
                }

                $redirect = $this->redirectWithParam($returnTo, 'google_login', 'success');
                if ($pendingClaimToken !== '') {
                    $redirect->withoutCookie('naumil_pending_claim_token');
                }
                return $redirect;
            }

            // Akun baru / email belum teraktivasi -> wajib verifikasi OTP 1 kali saja untuk aktivasi email
            session()->forget([
                'customer_client_id',
                'customer_email',
                'customer_name',
                'customer_is_loyalty',
            ]);

            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $sent = app(CustomerNotificationService::class)->sendGoogleLoginOtpEmail($client, $otp);

            if (!$sent && app()->environment('production')) {
                return $this->redirectWithParam($returnTo, 'google_error', 'Gagal mengirim kode OTP ke email Google Anda. Silakan coba lagi.');
            }

            session([
                'google_otp_pending' => [
                    'client_id' => $client->id,
                    'email' => $client->email,
                    'name' => $client->name,
                    'avatar' => $client->avatar,
                    'otp_hash' => Hash::make($otp),
                    'expires_at' => now()->addMinutes(10)->timestamp,
                    'attempts' => 0,
                    'last_sent_at' => now()->timestamp,
                    'return_to' => $returnTo,
                    'store_id' => $storeId,
                ],
            ]);

            if (!app()->environment('production')) {
                Log::info("Google Login OTP for {$client->email}: {$otp}");
            }

            return redirect('/customer/profile?google_otp=1');
        } catch (\Throwable $e) {
            Log::error('Google OAuth callback error: ' . $e->getMessage());
            return $this->redirectWithParam($returnTo, 'google_error', 'Terjadi kesalahan saat login dengan Google.');
        }
    }

    /**
     * Verifikasi kode OTP 6 digit setelah autentikasi Google berhasil.
     */
    public function verifyOtp(Request $request)
    {
        $validated = $request->validate([
            'otp' => 'required|digits:6',
        ], [
            'otp.required' => 'Kode OTP 6 digit wajib diisi.',
            'otp.digits' => 'Kode OTP harus terdiri dari tepat 6 digit angka.',
        ]);

        $pending = session('google_otp_pending');
        if (!is_array($pending) || empty($pending['client_id']) || empty($pending['otp_hash'])) {
            return response()->json([
                'success' => false,
                'expired' => true,
                'message' => 'Sesi verifikasi OTP Google tidak ditemukan atau sudah kedaluwarsa. Silakan masuk ulang dengan Google.',
            ], 422);
        }

        if ((int) ($pending['expires_at'] ?? 0) < now()->timestamp) {
            session()->forget('google_otp_pending');
            return response()->json([
                'success' => false,
                'expired' => true,
                'message' => 'Kode OTP sudah kedaluwarsa. Silakan masuk ulang dengan Google atau kirim ulang kode OTP.',
            ], 422);
        }

        if ((int) ($pending['attempts'] ?? 0) >= 5) {
            session()->forget('google_otp_pending');
            return response()->json([
                'success' => false,
                'locked' => true,
                'message' => 'Terlalu banyak percobaan OTP salah. Silakan ulangi login dengan Google.',
            ], 429);
        }

        $inputOtp = trim((string) $validated['otp']);
        if (!Hash::check($inputOtp, (string) $pending['otp_hash'])) {
            $attempts = (int) ($pending['attempts'] ?? 0) + 1;
            $remaining = max(0, 5 - $attempts);
            $pending['attempts'] = $attempts;
            session(['google_otp_pending' => $pending]);

            return response()->json([
                'success' => false,
                'remaining_attempts' => $remaining,
                'message' => $remaining > 0
                    ? "Kode OTP yang Anda masukkan salah. Sisa percobaan: {$remaining} kali."
                    : 'Batas percobaan OTP habis. Silakan kirim ulang kode OTP baru.',
            ], 422);
        }

        $client = Client::find($pending['client_id']);
        if (!$client) {
            session()->forget('google_otp_pending');
            return response()->json([
                'success' => false,
                'message' => 'Data akun pelanggan tidak ditemukan.',
            ], 404);
        }

        $client->update([
            'is_loyalty_member' => true,
            'is_active' => true,
            'activated_at' => $client->activated_at ?? now(),
            'email_verified_at' => $client->email_verified_at ?? now(),
            'activation_token' => null,
        ]);

        // Set sesi pelanggan aktif setelah OTP terverifikasi
        session([
            'customer_client_id' => $client->id,
            'customer_email' => $client->email,
            'customer_name' => $client->name,
            'customer_is_loyalty' => true,
        ]);

        $returnTo = $this->sanitizeReturnUrl($pending['return_to'] ?? '/customer/profile');
        session()->forget('google_otp_pending');

        // Klaim QR Point struk jika ada yang tertunda
        $claimResult = null;
        $pendingClaimToken = trim((string) (
            $request->input('claim_token')
            ?: session('pending_loyalty_claim_token')
            ?: $request->cookie('naumil_pending_claim_token', '')
        ));
        if ($pendingClaimToken !== '') {
            $claimResult = OrderReceiptHelper::claimOrderPointsByToken($pendingClaimToken, $client);
            session()->forget('pending_loyalty_claim_token');
        }

        $client->refresh()->load([
            'stores',
            'addresses',
            'orders' => function ($q) {
                $q->with(['store', 'items.menu'])->orderBy('id', 'desc');
            },
            'pointTransactions' => function ($q) {
                $q->with(['store', 'order'])->orderBy('id', 'desc');
            },
        ]);

        $response = response()->json([
            'success' => true,
            'authenticated' => true,
            'message' => !empty($claimResult['success'])
                ? $claimResult['message']
                : "Verifikasi OTP berhasil! Selamat datang, {$client->name}.",
            'client' => $client,
            'return_to' => $returnTo,
            'claim_result' => $claimResult,
        ]);

        if ($pendingClaimToken !== '') {
            $response->withoutCookie('naumil_pending_claim_token');
        }

        return $response;
    }

    /**
     * Kirim ulang kode OTP 6 digit untuk sesi verifikasi Google yang sedang berjalan.
     */
    public function resendOtp(Request $request)
    {
        $pending = session('google_otp_pending');
        if (!is_array($pending) || empty($pending['client_id'])) {
            return response()->json([
                'success' => false,
                'expired' => true,
                'message' => 'Sesi verifikasi Google sudah berakhir. Silakan klik Masuk dengan Google kembali.',
            ], 422);
        }

        $elapsed = now()->timestamp - (int) ($pending['last_sent_at'] ?? 0);
        if ($elapsed < 60) {
            $wait = 60 - $elapsed;
            return response()->json([
                'success' => false,
                'resend_wait' => $wait,
                'message' => "Mohon tunggu {$wait} detik sebelum mengirim ulang kode OTP.",
            ], 429);
        }

        $client = Client::find($pending['client_id']);
        if (!$client) {
            session()->forget('google_otp_pending');
            return response()->json([
                'success' => false,
                'message' => 'Data akun pelanggan tidak ditemukan.',
            ], 404);
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $sent = app(CustomerNotificationService::class)->sendGoogleLoginOtpEmail($client, $otp);

        if (!$sent && app()->environment('production')) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim ulang email kode OTP. Silakan coba beberapa saat lagi.',
            ], 500);
        }

        $pending['otp_hash'] = Hash::make($otp);
        $pending['expires_at'] = now()->addMinutes(10)->timestamp;
        $pending['attempts'] = 0;
        $pending['last_sent_at'] = now()->timestamp;
        session(['google_otp_pending' => $pending]);

        if (!app()->environment('production')) {
            Log::info("Resent Google Login OTP for {$client->email}: {$otp}");
        }

        return response()->json([
            'success' => true,
            'message' => "Kode OTP baru 6 digit telah dikirim ulang ke email {$client->email} (berlaku 10 menit).",
            'resend_wait' => 60,
        ]);
    }

    /**
     * Batalkan sesi verifikasi OTP Google agar pengguna bisa ganti akun atau login manual.
     */
    public function cancelOtp(Request $request)
    {
        session()->forget('google_otp_pending');

        return response()->json([
            'success' => true,
            'message' => 'Verifikasi OTP Google dibatalkan.',
        ]);
    }

    protected function redirectWithParam(string $url, string $key, string $value)
    {
        $sep = str_contains($url, '?') ? '&' : '?';
        return redirect($url . $sep . $key . '=' . urlencode($value));
    }
}
