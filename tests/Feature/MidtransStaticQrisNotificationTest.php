<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreNotification;
use App\Models\User;
use App\Services\StoreNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MidtransStaticQrisNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;
    protected User $storeAdmin;
    protected User $activeCashier;
    protected User $inactiveCashier;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'onesignal.app_id' => 'test-onesignal-app-id',
            'onesignal.rest_api_key' => 'test-onesignal-rest-key',
            'onesignal.api_url' => 'https://api.onesignal.com/notifications',
            'onesignal.external_id_prefix' => 'naumil-store-admin-',
            'onesignal.android_channel_direct' => 'naumil_direct_v2',
            'onesignal.android_channel_cod' => 'naumil_cod_v2',
        ]);

        $this->store = Store::create([
            'name' => 'Naumil Cabang Pusat',
            'slug' => 'naumil-pusat',
            'code' => 'NML-01',
            'address' => 'Jl. Sudirman No. 1',
            'phone' => '081234567890',
            'payment_type' => Store::PAYMENT_TYPE_GATEWAY,
            'payment_gateway_provider' => Store::GATEWAY_PROVIDER_MIDTRANS,
            'midtrans_environment' => 'production',
            'midtrans_server_key' => 'SB-Mid-server-SANDBOXKEY123',
            'midtrans_client_key' => 'SB-Mid-client-SANDBOXKEY123',
            'midtrans_merchant_id' => 'G111111111',
            'midtrans_server_key_production' => 'Mid-server-PRODKEY987654',
            'midtrans_client_key_production' => 'Mid-client-PRODKEY987654',
            'midtrans_merchant_id_production' => 'G998877665',
            'status' => 'active',
        ]);

        $this->storeAdmin = User::create([
            'name' => 'Admin Pusat',
            'username' => 'admin_pusat',
            'email' => 'admin_pusat@naumil.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_STORE_ADMIN,
            'store_id' => $this->store->id,
            'is_active' => true,
        ]);

        $this->activeCashier = User::create([
            'name' => 'Kasir Shift 1',
            'username' => 'kasir_shift1',
            'email' => 'kasir1@naumil.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_CASHIER,
            'store_id' => $this->store->id,
            'is_active' => true,
        ]);

        $this->inactiveCashier = User::create([
            'name' => 'Kasir Nonaktif',
            'username' => 'kasir_off',
            'email' => 'kasir_off@naumil.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_CASHIER,
            'store_id' => $this->store->id,
            'is_active' => false,
        ]);
    }

    protected function buildStaticQrisPayload(array $overrides = [], ?string $serverKey = null): array
    {
        $orderId = $overrides['order_id'] ?? 'QRIS-20261125-ABC123';
        $statusCode = $overrides['status_code'] ?? '200';
        $grossAmount = $overrides['gross_amount'] ?? '35000.00';
        $key = $serverKey ?? $this->store->midtrans_server_key_production;

        $base = [
            'transaction_time' => '2026-11-25 14:30:22',
            'settlement_time' => '2026-11-25 14:30:30',
            'transaction_status' => 'settlement',
            'transaction_id' => '4c4f9fc0-abdf-4242-a2d5-9c90437d0dbd',
            'status_message' => 'midtrans payment notification',
            'status_code' => $statusCode,
            'payment_type' => 'qris',
            'order_id' => $orderId,
            'merchant_id' => $this->store->midtrans_merchant_id_production,
            'issuer' => 'dana',
            'acquirer' => 'gopay',
            'gross_amount' => $grossAmount,
            'currency' => 'IDR',
            'fraud_status' => 'accept',
        ];

        $payload = array_merge($base, $overrides);

        if (!array_key_exists('signature_key', $overrides)) {
            $payload['signature_key'] = hash(
                'sha512',
                $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'] . $key
            );
        }

        return $payload;
    }

    public function test_static_qris_webhook_creates_notification_and_pushes_nominal_only_to_admin_and_cashier(): void
    {
        Http::fake([
            'https://api.onesignal.com/notifications' => Http::response(['id' => 'os-notif-123'], 200),
        ]);

        $payload = $this->buildStaticQrisPayload();

        $res = $this->postJson("/api/v1/payment/midtrans/notification/{$this->store->slug}", $payload);

        $res->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'mode' => 'static_qris',
                'store_id' => $this->store->id,
                'order_id' => 'QRIS-20261125-ABC123',
                'gross_amount' => 35000,
                'payment_status' => 'paid',
            ]);

        $notif = StoreNotification::where('store_id', $this->store->id)->first();
        $this->assertNotNull($notif);
        $this->assertNull($notif->order_id);
        $this->assertEquals(StoreNotification::TYPE_QRIS_STATIC, $notif->type);
        $this->assertEquals('qris_static_paid', $notif->event);
        $this->assertStringStartsWith('Total Rp 35.000', $notif->body);
        $this->assertEquals([], $notif->data['items']);
        $this->assertSame('', $notif->data['items_tts_summary']);
        $this->assertFalse($notif->data['include_items_tts']);
        $this->assertTrue($notif->data['is_qris_static']);
        $this->assertFalse($notif->data['has_linked_order']);

        // app()->terminating() pada request webhook otomatis mengirim 2 batch OneSignal (Admin Toko + Kasir)
        $recorded = Http::recorded();
        $this->assertCount(2, $recorded, 'Expected 2 OneSignal push batches (store_admin + cashier)');

        $byRole = [];
        foreach ($recorded as [$req, $resp]) {
            $body = $req->data();
            $role = $body['data']['target_role'] ?? 'unknown';
            $byRole[$role] = $body;
        }

        $this->assertArrayHasKey(User::ROLE_STORE_ADMIN, $byRole);
        $this->assertArrayHasKey(User::ROLE_CASHIER, $byRole);

        // Admin batch assertions
        $adminPush = $byRole[User::ROLE_STORE_ADMIN];
        $this->assertEquals(['naumil-store-admin-' . $this->storeAdmin->id], $adminPush['include_aliases']['external_id']);
        $this->assertEquals('naumil_direct_v2', $adminPush['existing_android_channel_id']);
        $this->assertEquals('notif_pembayaran', $adminPush['android_sound']);
        $this->assertFalse($adminPush['data']['include_items_tts']);
        $this->assertSame('', $adminPush['data']['items_tts_summary']);
        $this->assertEquals(35000, $adminPush['data']['total']);
        $this->assertEquals('qris_static', $adminPush['data']['type']);
        $this->assertEquals('qris_static_paid', $adminPush['data']['event']);
        $this->assertEquals('notif-' . $notif->id, $adminPush['web_push_topic']);

        // Cashier batch assertions: MUST receive push, MUST NOT include items TTS (nominal only!), inactive cashier excluded
        $cashierPush = $byRole[User::ROLE_CASHIER];
        $this->assertEquals(['naumil-store-admin-' . $this->activeCashier->id], $cashierPush['include_aliases']['external_id']);
        $this->assertNotContains('naumil-store-admin-' . $this->inactiveCashier->id, $cashierPush['include_aliases']['external_id']);
        $this->assertEquals('naumil_direct_v2', $cashierPush['existing_android_channel_id']);
        $this->assertEquals('notif_pembayaran', $cashierPush['android_sound']);
        $this->assertFalse($cashierPush['data']['include_items_tts']);
        $this->assertSame('', $cashierPush['data']['items_tts_summary']);
        $this->assertEquals(35000, $cashierPush['data']['total']);
        $this->assertTrue($cashierPush['data']['is_qris_static']);
    }

    public function test_static_qris_webhook_resolves_store_without_slug_via_merchant_id_and_signature(): void
    {
        Http::fake([
            'https://api.onesignal.com/notifications' => Http::response(['id' => 'os-ok'], 200),
        ]);

        // 1. Without store_slug, resolved via merchant_id
        $payload1 = $this->buildStaticQrisPayload([
            'order_id' => 'QRIS-MERCHANT-001',
            'transaction_id' => 'tx-merchant-001',
            'gross_amount' => '18000.00',
        ]);
        $this->postJson('/api/v1/payment/midtrans/notification', $payload1)
            ->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'mode' => 'static_qris',
                'store_id' => $this->store->id,
                'gross_amount' => 18000,
            ]);

        // 2. Without store_slug AND without merchant_id, resolved cryptographically via signature_key
        $payload2 = $this->buildStaticQrisPayload([
            'order_id' => 'QRIS-SIGONLY-002',
            'transaction_id' => 'tx-sigonly-002',
            'merchant_id' => '',
            'gross_amount' => '42500.00',
        ]);
        $this->postJson('/api/v1/payment/midtrans/notification', $payload2)
            ->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'mode' => 'static_qris',
                'store_id' => $this->store->id,
                'gross_amount' => 42500,
            ]);

        $this->assertEquals(2, StoreNotification::where('type', StoreNotification::TYPE_QRIS_STATIC)->count());
    }

    public function test_static_qris_webhook_is_idempotent_and_rejects_invalid_signature(): void
    {
        Http::fake([
            'https://api.onesignal.com/notifications' => Http::response(['id' => 'os-ok'], 200),
        ]);

        // Invalid signature MUST be rejected with 401
        $invalidPayload = $this->buildStaticQrisPayload([
            'order_id' => 'QRIS-INVALID-SIG',
            'signature_key' => 'INVALID_HASH',
        ]);
        $this->postJson("/api/v1/payment/midtrans/notification/{$this->store->slug}", $invalidPayload)
            ->assertStatus(401);
        $this->assertEquals(0, StoreNotification::count());

        // Non-settled status (pending) returns 200 but creates NO notification
        $pendingPayload = $this->buildStaticQrisPayload([
            'order_id' => 'QRIS-PENDING-001',
            'transaction_id' => 'tx-pending-001',
            'transaction_status' => 'pending',
        ]);
        $this->postJson("/api/v1/payment/midtrans/notification/{$this->store->slug}", $pendingPayload)
            ->assertStatus(200);
        $this->assertEquals(0, StoreNotification::count());

        // Settled webhook sent twice (Midtrans retry) creates ONLY ONE notification
        $settledPayload = $this->buildStaticQrisPayload([
            'order_id' => 'QRIS-RETRY-001',
            'transaction_id' => 'tx-retry-001',
            'gross_amount' => '25000.00',
        ]);
        $r1 = $this->postJson("/api/v1/payment/midtrans/notification/{$this->store->slug}", $settledPayload);
        $r2 = $this->postJson("/api/v1/payment/midtrans/notification/{$this->store->slug}", $settledPayload);

        $r1->assertStatus(200);
        $r2->assertStatus(200);
        $this->assertEquals($r1->json('notification_id'), $r2->json('notification_id'));
        $this->assertEquals(1, StoreNotification::where('type', StoreNotification::TYPE_QRIS_STATIC)->count());
    }

    public function test_notification_feed_api_exposes_static_qris_safely_for_admin_and_cashier(): void
    {
        Http::fake([
            'https://api.onesignal.com/notifications' => Http::response(['id' => 'os-ok'], 200),
        ]);

        $payload = $this->buildStaticQrisPayload([
            'order_id' => 'QRIS-FEED-001',
            'transaction_id' => 'tx-feed-001',
            'gross_amount' => '50000.00',
        ]);
        $this->postJson("/api/v1/payment/midtrans/notification/{$this->store->slug}", $payload)->assertStatus(200);

        // Cashier can read notification feed and filter by qris_static
        Sanctum::actingAs($this->activeCashier);
        $cashierFeed = $this->getJson('/api/v1/admin/notifications?filter=qris_static');
        $cashierFeed->assertStatus(200)
            ->assertJsonPath('items.0.type', 'qris_static')
            ->assertJsonPath('items.0.event', 'qris_static_paid')
            ->assertJsonPath('items.0.order_id', null)
            ->assertJsonPath('items.0.order_url', null)
            ->assertJsonPath('items.0.data.total', 50000)
            ->assertJsonPath('items.0.data.include_items_tts', false);

        // Store Admin can also read the same notification
        Sanctum::actingAs($this->storeAdmin);
        $adminFeed = $this->getJson('/api/v1/admin/notifications?filter=all');
        $adminFeed->assertStatus(200)
            ->assertJsonPath('items.0.type', 'qris_static')
            ->assertJsonPath('items.0.order_url', null);
    }
}
