<?php

namespace Tests\Feature;

use App\Mail\CustomerPasswordResetOtpMail;
use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerForgotPasswordOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_forgot_password_otp_flow_resets_password_and_allows_login(): void
    {
        Mail::fake();

        $client = Client::create([
            'name' => 'Siti Pelanggan Setia',
            'gender' => 'Perempuan',
            'email' => 'siti.loyalty@example.com',
            'password' => 'oldpass123',
            'whatsapp' => '081234567890',
            'occupation' => 'Karyawan Swasta',
            'address' => 'Jl. Melati No. 10',
            'is_loyalty_member' => true,
            'is_active' => true,
            'activated_at' => now(),
            'email_verified_at' => now(),
        ]);

        // Step 1: Send OTP
        $sendRes = $this->postJson('/api/v1/customer/forgot-password/send-otp', [
            'email' => 'SITI.LOYALTY@EXAMPLE.COM',
        ]);

        $sendRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'email' => 'siti.loyalty@example.com',
            ]);

        $capturedOtp = null;
        Mail::assertSent(CustomerPasswordResetOtpMail::class, function (CustomerPasswordResetOtpMail $mail) use (&$capturedOtp) {
            $capturedOtp = $mail->otp;
            return $mail->hasTo('siti.loyalty@example.com') && preg_match('/^\d{6}$/', $mail->otp) === 1;
        });
        $this->assertNotNull($capturedOtp);

        // OTP must be stored hashed in DB
        $client->refresh();
        $this->assertNotEquals($capturedOtp, $client->password_reset_otp);
        $this->assertTrue(Hash::check($capturedOtp, $client->password_reset_otp));

        // Step 2: Verify OTP
        $verifyRes = $this->postJson('/api/v1/customer/forgot-password/verify-otp', [
            'email' => 'siti.loyalty@example.com',
            'otp' => $capturedOtp,
        ]);

        $verifyRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'email' => 'siti.loyalty@example.com',
            ]);

        $resetToken = $verifyRes->json('reset_token');
        $this->assertNotEmpty($resetToken);

        // OTP must be invalidated after single use
        $reuseOtpRes = $this->postJson('/api/v1/customer/forgot-password/verify-otp', [
            'email' => 'siti.loyalty@example.com',
            'otp' => $capturedOtp,
        ]);
        $reuseOtpRes->assertStatus(422);

        // Step 3a: Mismatched confirmation must fail
        $mismatchRes = $this->postJson('/api/v1/customer/forgot-password/reset', [
            'email' => 'siti.loyalty@example.com',
            'reset_token' => $resetToken,
            'password' => 'newpass999',
            'password_confirmation' => 'different999',
        ]);
        $mismatchRes->assertStatus(422);

        // Step 3b: Reset password with matching confirmation
        $resetRes = $this->postJson('/api/v1/customer/forgot-password/reset', [
            'email' => 'siti.loyalty@example.com',
            'reset_token' => $resetToken,
            'password' => 'newpass999',
            'password_confirmation' => 'newpass999',
        ]);

        $resetRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'email' => 'siti.loyalty@example.com',
            ]);

        // Reset token cannot be reused
        $reuseTokenRes = $this->postJson('/api/v1/customer/forgot-password/reset', [
            'email' => 'siti.loyalty@example.com',
            'reset_token' => $resetToken,
            'password' => 'another123',
            'password_confirmation' => 'another123',
        ]);
        $reuseTokenRes->assertStatus(422);

        // Old password must no longer work
        $oldLoginRes = $this->postJson('/api/v1/customer/login-loyalty', [
            'email' => 'siti.loyalty@example.com',
            'password' => 'oldpass123',
        ]);
        $oldLoginRes->assertStatus(422);

        // New password must succeed
        $newLoginRes = $this->postJson('/api/v1/customer/login-loyalty', [
            'email' => 'siti.loyalty@example.com',
            'password' => 'newpass999',
        ]);
        $newLoginRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'authenticated' => true,
            ]);
    }

    public function test_forgot_password_rejects_unregistered_and_guest_emails(): void
    {
        Mail::fake();

        Client::create([
            'name' => 'Tamu Biasa',
            'email' => 'tamu@example.com',
            'whatsapp' => '081111111111',
            'address' => 'Jl. Tamu',
            'is_loyalty_member' => false,
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/customer/forgot-password/send-otp', [
            'email' => 'tidakada@example.com',
        ])->assertStatus(422);

        $this->postJson('/api/v1/customer/forgot-password/send-otp', [
            'email' => 'tamu@example.com',
        ])->assertStatus(422);

        Mail::assertNothingSent();
    }

    public function test_wrong_otp_attempts_are_tracked_and_locked_after_five_failures(): void
    {
        Mail::fake();

        $client = Client::create([
            'name' => 'Budi Loyal',
            'gender' => 'Laki-laki',
            'email' => 'budi.loyal@example.com',
            'password' => 'secret123',
            'whatsapp' => '081222223333',
            'occupation' => 'Pengusaha',
            'address' => 'Jl. Merdeka',
            'is_loyalty_member' => true,
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/customer/forgot-password/send-otp', [
            'email' => $client->email,
        ])->assertStatus(200);

        for ($i = 1; $i <= 5; $i++) {
            $res = $this->postJson('/api/v1/customer/forgot-password/verify-otp', [
                'email' => $client->email,
                'otp' => '000001',
            ]);
            // Extremely small chance 000001 matched; skip check only if accidentally equal
            if ($res->status() === 200) {
                $this->markTestSkipped('Random OTP matched test probe.');
            }
            $res->assertStatus(422);
        }

        // 6th attempt must lock and clear OTP
        $lockedRes = $this->postJson('/api/v1/customer/forgot-password/verify-otp', [
            'email' => $client->email,
            'otp' => '000001',
        ]);
        $lockedRes->assertStatus(429)
            ->assertJson(['locked' => true]);

        $client->refresh();
        $this->assertNull($client->password_reset_otp);
    }

    public function test_expired_otp_is_rejected(): void
    {
        $client = Client::create([
            'name' => 'Rina Expired',
            'gender' => 'Perempuan',
            'email' => 'rina.expired@example.com',
            'password' => 'secret123',
            'whatsapp' => '081333334444',
            'occupation' => 'Mahasiswa',
            'address' => 'Jl. Mawar',
            'is_loyalty_member' => true,
            'is_active' => true,
            'password_reset_otp' => Hash::make('654321'),
            'password_reset_otp_expires_at' => now()->subMinute(),
        ]);

        $res = $this->postJson('/api/v1/customer/forgot-password/verify-otp', [
            'email' => $client->email,
            'otp' => '654321',
        ]);

        $res->assertStatus(422)
            ->assertJson(['expired' => true]);
    }
}
