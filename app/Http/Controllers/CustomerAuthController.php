<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Store;
use App\Models\LoyaltyPromo;
use App\Services\CustomerNotificationService;
use App\Services\OrderReceiptHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;

class CustomerAuthController extends Controller
{
    /**
     * Register customer as a Pelanggan Setia (Loyalty Member)
     * Data: Nama Lengkap, Jenis Kelamin, Email Valid, Password, No WA, Pekerjaan Saat Ini, Pilihan Toko
     */
    public function registerLoyalty(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'gender' => 'required|in:Laki-laki,Perempuan',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:6',
            'whatsapp' => 'required|string|max:50',
            'occupation' => 'required|string|max:100',
            'address' => 'nullable|string|max:1000',
            'store_ids' => 'nullable|array',
            'store_ids.*' => 'exists:stores,id',
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
            'email.required' => 'Email valid wajib diisi.',
            'password.required' => 'Password wajib diisi (minimal 6 karakter).',
            'password.min' => 'Password minimal terdiri dari 6 karakter.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'occupation.required' => 'Pekerjaan saat ini wajib diisi.',
        ]);

        $email = strtolower(trim($validated['email']));

        // Check if an existing client with this email is already a verified loyalty member
        $existing = Client::where('email', $email)->first();
        if ($existing && $existing->is_loyalty_member && $existing->password && $existing->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Email ini sudah terdaftar sebagai Pelanggan Setia aktif. Silakan masuk menggunakan password Anda.',
                'already_registered' => true,
            ], 422);
        }

        $client = DB::transaction(function () use ($validated, $email, $existing) {
            $clientData = [
                'name' => $validated['name'],
                'gender' => $validated['gender'],
                'email' => $email,
                'password' => $validated['password'],
                'whatsapp' => $validated['whatsapp'],
                'occupation' => $validated['occupation'],
                'address' => $validated['address'] ?? ($existing ? $existing->address : null),
                'is_loyalty_member' => true,
                'is_active' => false, // Requires email activation!
            ];

            if ($existing) {
                $existing->update($clientData);
                $client = $existing;
            } else {
                $client = Client::create($clientData);
            }

            // Affiliated stores selection (Pelanggan setia bisa pilih lebih dari 1 toko)
            if (!empty($validated['store_ids'])) {
                $client->stores()->syncWithoutDetaching($validated['store_ids']);
            }

            // Generate activation token
            $client->generateActivationToken();

            return $client;
        });

        // Send activation verification email
        app(CustomerNotificationService::class)->sendActivationEmail($client);

        // Jika pendaftaran berasal dari scan QR Point struk, simpan token di session & cookie
        // agar poin otomatis bertambah ketika akun diaktifkan melalui email verifikasi.
        $pendingClaimToken = trim((string) ($request->input('claim_token') ?: session('pending_loyalty_claim_token', '')));
        if ($pendingClaimToken !== '') {
            session(['pending_loyalty_claim_token' => $pendingClaimToken]);
            $preview = OrderReceiptHelper::previewClaimToken($pendingClaimToken);
            if ($preview && !empty($preview['store_id'])) {
                $client->stores()->syncWithoutDetaching([$preview['store_id']]);
            }
        }

        $response = response()->json([
            'success' => true,
            'message' => $pendingClaimToken !== ''
                ? "Pendaftaran Pelanggan Setia berhasil! Link verifikasi telah dikirimkan ke email {$client->email}. Setelah verifikasi/login, poin dari struk Anda akan otomatis ditambahkan!"
                : "Pendaftaran Pelanggan Setia berhasil! Link verifikasi telah dikirimkan ke email {$client->email}. Silakan cek kotak masuk atau folder spam Anda.",
            'client_id' => $client->id,
            'email' => $client->email,
            'requires_activation' => true,
        ]);

        if ($pendingClaimToken !== '') {
            $response->cookie('naumil_pending_claim_token', $pendingClaimToken, 60 * 24);
        }

        return $response;
    }

    /**
     * Customer Loyalty Login
     */
    public function loginLoyalty(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string',
        ]);

        $email = strtolower(trim($validated['email']));
        $client = Client::with(['stores', 'addresses'])->where('email', $email)->first();

        if (!$client) {
            return response()->json([
                'success' => false,
                'message' => 'Email belum terdaftar. Silakan daftar sebagai Pelanggan Setia terlebih dahulu.',
            ], 422);
        }

        if (!$client->is_loyalty_member || empty($client->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email ini terdaftar sebagai tamu, belum mendaftar akun Pelanggan Setia. Silakan daftar akun terlebih dahulu.',
            ], 422);
        }

        if (!Hash::check($validated['password'], $client->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password yang Anda masukkan salah. Silakan coba lagi.',
            ], 422);
        }

        if (!$client->is_active) {
            return response()->json([
                'success' => false,
                'is_unverified' => true,
                'email' => $client->email,
                'message' => 'Akun Pelanggan Setia Anda belum diverifikasi. Silakan periksa email aktivasi yang telah kami kirimkan, atau klik tombol Kirim Ulang Verifikasi.',
            ], 403);
        }

        // Set customer session
        session([
            'customer_client_id' => $client->id,
            'customer_email' => $client->email,
            'customer_name' => $client->name,
            'customer_is_loyalty' => true,
        ]);

        // Cek apakah ada QR Point struk yang menunggu diklaim
        $claimResult = null;
        $pendingClaimToken = trim((string) (
            $request->input('claim_token')
            ?: session('pending_loyalty_claim_token')
            ?: $request->cookie('naumil_pending_claim_token', '')
        ));

        if ($pendingClaimToken !== '') {
            $claimResult = OrderReceiptHelper::claimOrderPointsByToken($pendingClaimToken, $client);
            session()->forget('pending_loyalty_claim_token');
            $client->refresh()->load(['stores', 'addresses']);
        }

        $response = response()->json([
            'success' => true,
            'message' => !empty($claimResult['success'])
                ? $claimResult['message']
                : "Selamat datang kembali, {$client->name}!",
            'authenticated' => true,
            'client' => $client,
            'display_concat' => "{$client->name} ({$client->email})",
            'claim_result' => $claimResult,
        ]);

        if ($pendingClaimToken !== '') {
            $response->withoutCookie('naumil_pending_claim_token');
        }

        return $response;
    }

    /**
     * Resend activation email
     */
    public function resendActivation(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $email = strtolower(trim($validated['email']));
        $client = Client::where('email', $email)->first();

        if (!$client) {
            return response()->json([
                'success' => false,
                'message' => 'Email tidak ditemukan.',
            ], 404);
        }

        if ($client->is_active) {
            return response()->json([
                'success' => true,
                'message' => 'Akun Anda sudah berstatus aktif dan terverifikasi. Silakan langsung login.',
                'already_active' => true,
            ]);
        }

        $client->generateActivationToken();
        app(CustomerNotificationService::class)->sendActivationEmail($client);

        return response()->json([
            'success' => true,
            'message' => "Email verifikasi baru berhasil dikirimkan ke {$client->email}. Silakan periksa kotak masuk atau spam.",
        ]);
    }

    /**
     * Step 1 Lupa Password: Kirim kode OTP 6 digit ke email Pelanggan Setia terdaftar.
     */
    public function sendPasswordResetOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        $email = strtolower(trim($validated['email']));
        $client = Client::where('email', $email)->first();

        if (!$client) {
            return response()->json([
                'success' => false,
                'message' => 'Email belum terdaftar sebagai Pelanggan Setia. Silakan periksa kembali atau daftar akun baru.',
            ], 422);
        }

        if (!$client->is_loyalty_member || empty($client->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email ini belum terdaftar sebagai akun Pelanggan Setia. Silakan daftar akun terlebih dahulu.',
            ], 422);
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $client->forceFill([
            'password_reset_otp' => Hash::make($otp),
            'password_reset_otp_expires_at' => now()->addMinutes(10),
            'password_reset_otp_attempts' => 0,
            'password_reset_token' => null,
            'password_reset_token_expires_at' => null,
        ])->save();

        $sent = app(CustomerNotificationService::class)->sendPasswordResetOtpEmail($client, $otp);

        if (!$sent && app()->environment('production')) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim email kode OTP saat ini. Silakan coba beberapa saat lagi.',
            ], 500);
        }

        Log::info("OTP Reset Password Pelanggan Setia dikirim ke {$client->email}");

        return response()->json([
            'success' => true,
            'message' => "Kode OTP 6 digit telah dikirim ke email {$client->email}. Silakan cek kotak masuk atau folder spam Anda (berlaku 10 menit).",
            'email' => $client->email,
            'expires_in_seconds' => 600,
            'debug_otp' => (config('app.debug') && !app()->environment('production')) ? $otp : null,
        ]);
    }

    /**
     * Step 2 Lupa Password: Verifikasi kode OTP 6 digit dan kembalikan token reset password sekali pakai.
     */
    public function verifyPasswordResetOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'otp' => 'required|digits:6',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'otp.required' => 'Kode OTP 6 digit wajib diisi.',
            'otp.digits' => 'Kode OTP harus terdiri dari tepat 6 digit angka.',
        ]);

        $email = strtolower(trim($validated['email']));
        $inputOtp = trim((string) $validated['otp']);
        $client = Client::where('email', $email)->first();

        if (!$client || !$client->is_loyalty_member || empty($client->password_reset_otp)) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan OTP tidak ditemukan. Silakan minta kode OTP baru.',
            ], 422);
        }

        if (!$client->password_reset_otp_expires_at || $client->password_reset_otp_expires_at->isPast()) {
            $client->forceFill([
                'password_reset_otp' => null,
                'password_reset_otp_expires_at' => null,
                'password_reset_otp_attempts' => 0,
            ])->save();

            return response()->json([
                'success' => false,
                'expired' => true,
                'message' => 'Kode OTP sudah kedaluwarsa. Silakan kirim ulang kode OTP baru.',
            ], 422);
        }

        if ((int) $client->password_reset_otp_attempts >= 5) {
            $client->forceFill([
                'password_reset_otp' => null,
                'password_reset_otp_expires_at' => null,
                'password_reset_otp_attempts' => 0,
            ])->save();

            return response()->json([
                'success' => false,
                'locked' => true,
                'message' => 'Terlalu banyak percobaan OTP salah. Silakan kirim ulang kode OTP baru.',
            ], 429);
        }

        if (!Hash::check($inputOtp, $client->password_reset_otp)) {
            $attempts = (int) $client->password_reset_otp_attempts + 1;
            $remaining = max(0, 5 - $attempts);
            $client->forceFill([
                'password_reset_otp_attempts' => $attempts,
            ])->save();

            return response()->json([
                'success' => false,
                'remaining_attempts' => $remaining,
                'message' => $remaining > 0
                    ? "Kode OTP yang Anda masukkan salah. Sisa percobaan: {$remaining} kali."
                    : 'Kode OTP salah dan batas percobaan habis. Silakan kirim ulang kode OTP baru.',
            ], 422);
        }

        $plainResetToken = Str::random(64);

        $client->forceFill([
            'password_reset_otp' => null,
            'password_reset_otp_expires_at' => null,
            'password_reset_otp_attempts' => 0,
            'password_reset_token' => hash('sha256', $plainResetToken),
            'password_reset_token_expires_at' => now()->addMinutes(15),
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Kode OTP terverifikasi! Silakan masukkan password baru Anda.',
            'email' => $client->email,
            'reset_token' => $plainResetToken,
        ]);
    }

    /**
     * Step 3 Lupa Password: Simpan password baru + konfirmasi setelah OTP terverifikasi.
     */
    public function resetPasswordWithOtp(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'reset_token' => 'required|string|min:32',
            'password' => 'required|string|min:6|confirmed',
        ], [
            'email.required' => 'Email wajib diisi.',
            'reset_token.required' => 'Sesi verifikasi OTP tidak ditemukan. Silakan ulangi verifikasi OTP.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal terdiri dari 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok dengan password baru.',
        ]);

        $email = strtolower(trim($validated['email']));
        $client = Client::where('email', $email)->first();

        if (
            !$client
            || !$client->is_loyalty_member
            || empty($client->password_reset_token)
            || !$client->password_reset_token_expires_at
            || $client->password_reset_token_expires_at->isPast()
        ) {
            return response()->json([
                'success' => false,
                'expired' => true,
                'message' => 'Sesi reset password sudah kedaluwarsa. Silakan minta kode OTP baru.',
            ], 422);
        }

        $hashedIncoming = hash('sha256', (string) $validated['reset_token']);
        if (!hash_equals((string) $client->password_reset_token, $hashedIncoming)) {
            return response()->json([
                'success' => false,
                'message' => 'Token reset password tidak valid. Silakan ulangi proses verifikasi OTP.',
            ], 422);
        }

        $updateData = [
            'password' => $validated['password'],
            'password_reset_otp' => null,
            'password_reset_otp_expires_at' => null,
            'password_reset_otp_attempts' => 0,
            'password_reset_token' => null,
            'password_reset_token_expires_at' => null,
        ];

        // Karena kepemilikan email sudah terverifikasi lewat OTP, aktifkan akun bila sebelumnya belum aktif.
        if (!$client->is_active) {
            $updateData['is_active'] = true;
            $updateData['activated_at'] = $client->activated_at ?? now();
            $updateData['email_verified_at'] = $client->email_verified_at ?? now();
            $updateData['activation_token'] = null;
        }

        $client->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Password akun Pelanggan Setia Anda berhasil diperbarui! Silakan masuk menggunakan password baru.',
            'email' => $client->email,
        ]);
    }

    /**
     * Update affiliated stores for verified loyalty customer
     */
    public function updateStoreAffiliations(Request $request)
    {
        $clientId = session('customer_client_id');
        if (!$clientId && $request->filled('client_id')) {
            $clientId = $request->input('client_id');
        }

        if (!$clientId) {
            return response()->json(['success' => false, 'message' => 'Sesi tidak ditemukan.'], 401);
        }

        $validated = $request->validate([
            'store_ids' => 'required|array',
            'store_ids.*' => 'exists:stores,id',
        ]);

        $client = Client::findOrFail($clientId);
        $client->stores()->sync($validated['store_ids']);

        return response()->json([
            'success' => true,
            'message' => 'Pilihan toko langganan berhasil diperbarui.',
            'stores' => $client->stores()->get(),
        ]);
    }

    /**
     * Activate customer account from email link
     */
    public function activate(Request $request, string $token)
    {
        $client = Client::with('stores')->where('activation_token', $token)->first();

        $alreadyActive = false;
        $claimResult = null;
        if (!$client) {
            $alreadyActive = true;
        } else {
            $client->activate();

            // Set customer session
            session([
                'customer_client_id' => $client->id,
                'customer_email' => $client->email,
                'customer_name' => $client->name,
                'customer_is_loyalty' => (bool)$client->is_loyalty_member,
            ]);

            // Jika sebelumnya mendaftar dari scan QR Point struk, langsung kreditkan poinnya!
            $pendingClaimToken = trim((string) (
                session('pending_loyalty_claim_token')
                ?: $request->cookie('naumil_pending_claim_token', '')
            ));
            if ($pendingClaimToken !== '') {
                $claimResult = OrderReceiptHelper::claimOrderPointsByToken($pendingClaimToken, $client);
                session()->forget('pending_loyalty_claim_token');
                $client->refresh()->load('stores');
            }
        }

        $stores = Store::where('status', 'active')->get();

        $viewResponse = response()->view('customer.activated', [
            'client' => $client,
            'alreadyActive' => $alreadyActive,
            'stores' => $stores,
            'claimResult' => $claimResult,
        ]);

        if ($claimResult !== null) {
            $viewResponse->withoutCookie('naumil_pending_claim_token');
        }

        return $viewResponse;
    }

    /**
     * Get current logged-in customer session
     */
    public function currentSession(Request $request)
    {
        $clientId = session('customer_client_id');
        if ($clientId) {
            $client = Client::with(['stores', 'addresses', 'pointTransactions' => function ($q) {
                $q->limit(5);
            }])->find($clientId);

            if ($client && $client->is_active) {
                return response()->json([
                    'success' => true,
                    'authenticated' => true,
                    'client' => $client,
                    'is_loyalty_member' => (bool)$client->is_loyalty_member,
                    'loyalty_points' => $client->loyalty_points,
                    'display_concat' => "{$client->name} ({$client->email})",
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'authenticated' => false,
            'client' => null,
            'loyalty_points' => 0,
        ]);
    }

    /**
     * Customer logout
     */
    public function logout(Request $request)
    {
        session()->forget(['customer_client_id', 'customer_email', 'customer_name', 'customer_is_loyalty']);

        return response()->json([
            'success' => true,
            'message' => 'Sesi pelanggan berhasil direset.',
        ]);
    }

    /**
     * Endpoint QR Point di struk: GET /loyalty/claim/{token}
     * - Jika user sudah login Pelanggan Setia: langsung tambah poin & arahkan ke /customer/profile dengan notifikasi sukses.
     * - Jika belum login: simpan token klaim & arahkan ke /customer/profile?claim_token={token} agar login/daftar langsung klaim poin.
     */
    public function claimPointQr(Request $request, string $token)
    {
        $token = trim($token);
        $preview = OrderReceiptHelper::previewClaimToken($token);

        if (!$preview) {
            return redirect()->route('customer.profile')
                ->with('loyalty_claim_feedback', [
                    'success' => false,
                    'status' => 'not_found',
                    'message' => 'QR Poin tidak valid atau struk pesanan tidak ditemukan.',
                ]);
        }

        if (!$preview['can_claim']) {
            $msg = $preview['already_claimed']
                ? "Poin dari pesanan #{$preview['order_number']} sudah pernah diklaim sebelumnya."
                : ($preview['already_loyalty']
                    ? "Pesanan #{$preview['order_number']} sudah otomatis mendapatkan poin Pelanggan Setia saat pemesanan."
                    : "Pesanan #{$preview['order_number']} tidak memenuhi syarat klaim poin.");

            return redirect()->route('customer.profile')
                ->with('loyalty_claim_feedback', [
                    'success' => false,
                    'status' => $preview['already_claimed'] ? 'already_claimed' : 'already_loyalty',
                    'order_number' => $preview['order_number'],
                    'message' => $msg,
                ]);
        }

        $clientId = session('customer_client_id');
        if ($clientId) {
            $client = Client::where('id', $clientId)
                ->where('is_loyalty_member', true)
                ->where('is_active', true)
                ->first();

            if ($client) {
                $result = OrderReceiptHelper::claimOrderPointsByToken($token, $client);
                session()->forget('pending_loyalty_claim_token');

                return redirect()->route('customer.profile')
                    ->with('loyalty_claim_feedback', $result)
                    ->withoutCookie('naumil_pending_claim_token');
            }
        }

        // Belum login di sesi server -> arahkan ke halaman Pelanggan Setia membawa claim_token
        session(['pending_loyalty_claim_token' => $token]);

        return redirect()
            ->route('customer.profile', ['claim_token' => $token])
            ->cookie('naumil_pending_claim_token', $token, 60 * 24);
    }

    /**
     * API klaim QR Point (digunakan saat sesi pelanggan dipulihkan dari localStorage atau setelah login).
     */
    public function claimPointApi(Request $request)
    {
        $validated = $request->validate([
            'claim_token' => 'required|string|max:80',
            'email' => 'nullable|email|max:255',
        ]);

        $client = null;
        $clientId = session('customer_client_id');
        if ($clientId) {
            $client = Client::where('id', $clientId)
                ->where('is_loyalty_member', true)
                ->where('is_active', true)
                ->first();
        }

        if (!$client && !empty($validated['email'])) {
            $email = strtolower(trim($validated['email']));
            $client = Client::where('email', $email)
                ->where('is_loyalty_member', true)
                ->where('is_active', true)
                ->first();

            if ($client) {
                session([
                    'customer_client_id' => $client->id,
                    'customer_email' => $client->email,
                    'customer_name' => $client->name,
                    'customer_is_loyalty' => true,
                ]);
            }
        }

        if (!$client) {
            return response()->json([
                'success' => false,
                'requires_login' => true,
                'message' => 'Silakan masuk atau daftar sebagai Pelanggan Setia untuk mengklaim poin ini.',
            ], 401);
        }

        $result = OrderReceiptHelper::claimOrderPointsByToken($validated['claim_token'], $client);
        session()->forget('pending_loyalty_claim_token');

        $client->load([
            'stores',
            'addresses',
            'orders' => function ($q) {
                $q->with(['store', 'items.menu'])->orderBy('id', 'desc');
            },
            'pointTransactions' => function ($q) {
                $q->with(['store', 'order'])->orderBy('id', 'desc');
            },
        ]);

        return response()->json($result + [
            'client' => $client,
        ])->withoutCookie('naumil_pending_claim_token');
    }

    /**
     * Render the customer profile page via Inertia
     */
    public function profileView(Request $request)
    {
        $client = null;
        $clientId = session('customer_client_id');
        $claimFeedback = session('loyalty_claim_feedback');
        $claimToken = trim((string) (
            $request->query('claim_token')
            ?: session('pending_loyalty_claim_token')
            ?: $request->cookie('naumil_pending_claim_token', '')
        ));

        if ($clientId) {
            $client = Client::where('id', $clientId)->where('is_active', true)->first();

            // Jika sudah login di sesi & masih ada pending claim token -> langsung klaim sekarang!
            if ($client && $client->is_loyalty_member && $client->is_active && $claimToken !== '' && !$claimFeedback) {
                $claimFeedback = OrderReceiptHelper::claimOrderPointsByToken($claimToken, $client);
                session()->forget('pending_loyalty_claim_token');
                $claimToken = '';
            }

            if ($client) {
                $client->load([
                    'stores',
                    'addresses',
                    'orders' => function ($q) {
                        $q->with(['store', 'items.menu'])->orderBy('id', 'desc');
                    },
                    'pointTransactions' => function ($q) {
                        $q->with(['store', 'order'])->orderBy('id', 'desc');
                    }
                ]);
            }
        }

        $pendingGoogleOtp = null;
        $rawGoogleOtp = session('google_otp_pending');
        if (!$client && is_array($rawGoogleOtp) && !empty($rawGoogleOtp['client_id'])) {
            if ((int) ($rawGoogleOtp['expires_at'] ?? 0) >= now()->timestamp) {
                $pendingGoogleOtp = [
                    'email' => $rawGoogleOtp['email'] ?? '',
                    'name' => $rawGoogleOtp['name'] ?? 'Pelanggan Google',
                    'avatar' => $rawGoogleOtp['avatar'] ?? null,
                    'expires_at' => (int) ($rawGoogleOtp['expires_at'] ?? 0),
                    'return_to' => $rawGoogleOtp['return_to'] ?? '/customer/profile',
                    'resend_wait' => max(0, 60 - (now()->timestamp - (int) ($rawGoogleOtp['last_sent_at'] ?? 0))),
                ];
            } else {
                session()->forget('google_otp_pending');
            }
        }

        $pendingClaimPreview = (!$client && $claimToken !== '')
            ? OrderReceiptHelper::previewClaimToken($claimToken)
            : null;

        $allStores = Store::where('status', 'active')->select(['id', 'name', 'code', 'slug', 'address', 'phone', 'logo'])->get();
        $activePromos = LoyaltyPromo::where('is_active', true)->with('store')->get();

        return Inertia::render('CustomerProfile', [
            'initialClient' => $client,
            'allStores' => $allStores,
            'activePromos' => $activePromos,
            'claimFeedback' => $claimFeedback,
            'pendingClaim' => $pendingClaimPreview,
            'pendingGoogleOtp' => $pendingGoogleOtp,
        ]);
    }

    /**
     * Get full profile data for customer via API
     */
    public function getProfileData(Request $request)
    {
        if (session()->has('google_otp_pending')) {
            return response()->json([
                'success' => false,
                'requires_google_otp' => true,
                'message' => 'Menunggu verifikasi kode OTP login Google.',
                'authenticated' => false,
            ], 401);
        }

        $client = null;
        $clientId = session('customer_client_id');

        if ($clientId) {
            $client = Client::with([
                'stores',
                'addresses',
                'orders' => function ($q) {
                    $q->with(['store', 'items.menu'])->orderBy('id', 'desc');
                },
                'pointTransactions' => function ($q) {
                    $q->with(['store', 'order'])->orderBy('id', 'desc');
                }
            ])->find($clientId);
        }

        if (!$client && $request->filled('email')) {
            $email = strtolower(trim($request->input('email')));
            $client = Client::with([
                'stores',
                'addresses',
                'orders' => function ($q) {
                    $q->with(['store', 'items.menu'])->orderBy('id', 'desc');
                },
                'pointTransactions' => function ($q) {
                    $q->with(['store', 'order'])->orderBy('id', 'desc');
                }
            ])->where('email', $email)->where('is_loyalty_member', true)->where('is_active', true)->first();

            if ($client) {
                session([
                    'customer_client_id' => $client->id,
                    'customer_email' => $client->email,
                    'customer_name' => $client->name,
                    'customer_is_loyalty' => true,
                ]);
            }
        }

        if (!$client) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi pelanggan tidak ditemukan atau belum login.',
                'authenticated' => false,
            ], 401);
        }

        return response()->json([
            'success' => true,
            'authenticated' => true,
            'client' => $client,
        ]);
    }

    /**
     * Update customer profile data
     */
    public function updateProfile(Request $request)
    {
        $clientId = session('customer_client_id');
        if (!$clientId && $request->filled('client_id')) {
            $clientId = $request->input('client_id');
        }

        if (!$clientId) {
            return response()->json(['success' => false, 'message' => 'Sesi tidak ditemukan.'], 401);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'gender' => 'required|in:Laki-laki,Perempuan',
            'whatsapp' => 'required|string|max:50',
            'occupation' => 'required|string|max:100',
            'address' => 'required|string|max:1000',
            'store_ids' => 'nullable|array',
            'store_ids.*' => 'exists:stores,id',
        ]);

        $client = Client::findOrFail($clientId);
        $client->update([
            'name' => $validated['name'],
            'gender' => $validated['gender'],
            'whatsapp' => $validated['whatsapp'],
            'occupation' => $validated['occupation'],
            'address' => $validated['address'],
        ]);

        if (isset($validated['store_ids'])) {
            $client->stores()->sync($validated['store_ids']);
        }

        // Reload relations
        $client->load([
            'stores',
            'addresses',
            'orders' => function ($q) {
                $q->with(['store', 'items.menu'])->orderBy('id', 'desc');
            },
            'pointTransactions' => function ($q) {
                $q->with(['store', 'order'])->orderBy('id', 'desc');
            }
        ]);

        // Update session
        session([
            'customer_name' => $client->name,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Profil Pelanggan Setia berhasil diperbarui!',
            'client' => $client,
        ]);
    }
}
