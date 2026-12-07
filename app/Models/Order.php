<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    public const STATUS_CONFIRMED = 'Order Konfirmed';
    public const STATUS_PROCESSING = 'Order On Proses';
    public const STATUS_PACKAGING = 'Order On Packaging';
    public const STATUS_DELIVERY = 'Order On Delivery';
    public const STATUS_READY = 'Order Ready';
    public const STATUS_REJECT = 'Order Reject';

    public const SOURCE_ONLINE = 'online';
    public const SOURCE_CASHIER = 'cashier';

    public const PAYMENT_CASHIER_CASH = 'Kasir - Cash';
    public const PAYMENT_CASHIER_QRIS = 'Kasir - QRIS Midtrans';

    public const ALL_STATUSES = [
        self::STATUS_CONFIRMED,
        self::STATUS_PROCESSING,
        self::STATUS_PACKAGING,
        self::STATUS_DELIVERY,
        self::STATUS_READY,
        self::STATUS_REJECT,
    ];

    protected static function booted()
    {
        static::updated(function (Order $order) {
            if ($order->isDirty('status')
                && $order->status === self::STATUS_READY
                && !$order->isCashierOrder()) {
                app(\App\Services\CustomerNotificationService::class)->sendOrderReadyNotification($order);
            }

            // Notifikasi realtime admin toko saat pembayaran masuk / lunas
            if ($order->wasChanged('payment_status')) {
                if ($order->isCashierOrder()) {
                    if ($order->payment_status === 'paid') {
                        app(\App\Services\StoreNotificationService::class)->notifyCashierPayment($order);
                    }
                } elseif (in_array($order->payment_status, ['paid', 'payment_on_review'], true)) {
                    app(\App\Services\StoreNotificationService::class)->notifyDirectPayment($order);

                    // Jika pesanan KiriminAja sudah lunas & belum dibook -> notifikasi status Waiting Pickup
                    if ($order->payment_status === 'paid' && $order->isDelivery() && empty($order->ka_order_id)) {
                        app(\App\Services\StoreNotificationService::class)->notifyKiriminAjaStatus(
                            $order,
                            'shipping_waiting',
                            ['shipping_note' => 'Pembayaran lunas, pesanan siap dibuatkan pickup KiriminAja.']
                        );
                    }
                }
            }
        });
    }

    protected $fillable = [
        'order_number',
        'order_source',
        'cashier_user_id',
        'store_id',
        'campaign_id',
        'client_id',
        'status',
        'payment_method',
        'payment_status',
        'payment_url',
        'payment_id',
        'snap_token',
        'payment_gateway_provider',
        'payment_payload',
        'payment_proof',
        'subtotal',
        'discount_amount',
        'is_loyalty_order',
        'loyalty_promo_id',
        'loyalty_benefit_choice',
        'points_earned',
        'points_used',
        'loyalty_claim_token',
        'loyalty_claimed_at',
        'loyalty_claimed_by_client_id',
        'total_amount',
        'notes',
        'rejection_reason',
        'cancelled_by',
        'cancellation_reason_id',
        'cancellation_reason',
        'cancellation_remark',
        'cancelled_at',
        'refund_email',
        'refund_bank_name',
        'refund_bank_account_number',
        'refund_bank_account_name',
        'refund_status',
        'refund_otp',
        'refund_otp_expires_at',
        'refund_otp_verified_at',
        // Kirim Langsung ke Rumah (KiriminAja)
        'fulfillment_type',
        'shipping_cost',
        'shipping_type',
        'shipping_courier',
        'shipping_service_name',
        'shipping_service_type',
        'shipping_etd',
        'shipping_address',
        'shipping_status',
        'ka_order_id',
        'ka_awb',
        'ka_pickup_number',
        'ka_payload',
        'shipping_booked_at',
    ];

    public const FULFILLMENT_PICKUP = 'pickup';
    public const FULFILLMENT_DELIVERY = 'delivery';

    // Payload mentah KiriminAja tidak ikut ter-serialize ke API publik (trace).
    protected $hidden = ['ka_payload'];

    protected $casts = [
        'shipping_cost' => 'float',
        'shipping_address' => 'array',
        'ka_payload' => 'array',
        'shipping_booked_at' => 'datetime',
        'subtotal' => 'float',
        'discount_amount' => 'float',
        'total_amount' => 'float',
        'is_loyalty_order' => 'boolean',
        'points_earned' => 'integer',
        'points_used' => 'integer',
        'loyalty_claimed_at' => 'datetime',
        'payment_payload' => 'array',
        'cancelled_at' => 'datetime',
        'refund_otp_expires_at' => 'datetime',
        'refund_otp_verified_at' => 'datetime',
    ];

    protected $appends = ['payment_proof_url', 'is_cancelled', 'is_midtrans_payment', 'is_cashier_order', 'shipping_change_request'];

    public function getIsCancelledAttribute(): bool
    {
        return $this->status === self::STATUS_REJECT || !empty($this->cancelled_at);
    }

    public function isCashierOrder(): bool
    {
        return ($this->order_source ?? self::SOURCE_ONLINE) === self::SOURCE_CASHIER
            || in_array((string) $this->payment_method, [self::PAYMENT_CASHIER_CASH, self::PAYMENT_CASHIER_QRIS], true);
    }

    public function getIsCashierOrderAttribute(): bool
    {
        return $this->isCashierOrder();
    }

    public function isCashierCash(): bool
    {
        return $this->isCashierOrder()
            && ($this->payment_method === self::PAYMENT_CASHIER_CASH
                || str_contains(strtolower((string) $this->payment_method), 'cash'));
    }

    public function isCashierQris(): bool
    {
        return $this->isCashierOrder() && !$this->isCashierCash();
    }

    public function isDelivery(): bool
    {
        return $this->fulfillment_type === self::FULFILLMENT_DELIVERY;
    }

    public function getShippingChangeRequestAttribute(): ?array
    {
        if (!$this->isDelivery()) {
            return null;
        }
        $payload = is_array($this->ka_payload) ? $this->ka_payload : [];
        $sc = $payload['service_change'] ?? null;
        if (!is_array($sc)) {
            return null;
        }
        return [
            'required' => (bool) ($sc['required'] ?? false),
            'reason' => (string) ($sc['reason'] ?? ''),
            'failed_service' => is_array($sc['failed_service'] ?? null) ? $sc['failed_service'] : null,
            'excluded_services' => array_values(array_unique(array_map('strval', (array) ($sc['excluded_services'] ?? [])))),
            'requested_at' => $sc['requested_at'] ?? null,
            'changed_at' => $sc['changed_at'] ?? null,
            'changed_by' => $sc['changed_by'] ?? null,
            'previous_shipping_cost' => isset($sc['previous_shipping_cost']) ? (float) $sc['previous_shipping_cost'] : null,
            'shipping_cost_diff' => isset($sc['shipping_cost_diff']) ? (float) $sc['shipping_cost_diff'] : null,
            'refund_diff' => isset($sc['refund_diff']) ? (float) $sc['refund_diff'] : 0.0,
            'topup' => is_array($sc['topup'] ?? null) ? $sc['topup'] : null,
        ];
    }

    public function getIsMidtransPaymentAttribute(): bool
    {
        return $this->payment_gateway_provider === 'midtrans'
            || !empty($this->snap_token)
            || str_contains(strtolower((string)$this->payment_method), 'midtrans');
    }

    public function getPaymentProofUrlAttribute(): ?string
    {
        if (!$this->payment_proof) return null;
        if (str_starts_with($this->payment_proof, 'http://') || str_starts_with($this->payment_proof, 'https://')) {
            return $this->payment_proof;
        }
        return asset('storage/' . $this->payment_proof);
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_user_id');
    }

    public function loyaltyPromo()
    {
        return $this->belongsTo(LoyaltyPromo::class, 'loyalty_promo_id');
    }

    public function cancellationReason()
    {
        return $this->belongsTo(CancellationReason::class, 'cancellation_reason_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusLogs()
    {
        return $this->hasMany(OrderStatusLog::class)->orderBy('id', 'desc');
    }
}
