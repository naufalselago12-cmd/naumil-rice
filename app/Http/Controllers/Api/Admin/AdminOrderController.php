<?php

namespace App\Http\Controllers\Api\Admin;

use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Services\KiriminAja\KiriminAjaException;
use App\Services\KiriminAja\ShippingService;
use App\Services\MayarPaymentService;
use App\Services\MidtransPaymentService;
use App\Services\OrderReceiptHelper;
use Illuminate\Http\Request;

class AdminOrderController extends BaseAdminController
{
    private const KDS_STATUSES = [
        Order::STATUS_CONFIRMED,
        Order::STATUS_PROCESSING,
        Order::STATUS_PACKAGING,
        Order::STATUS_DELIVERY,
    ];

    public function index(Request $request)
    {
        $store = $this->currentStore($request);

        $query = Order::with(['client', 'items.menu', 'campaign', 'store'])
            ->where('store_id', $store->id)->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($payment = $request->query('payment_status')) {
            $query->where('payment_status', $payment);
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%")
                        ->orWhere('whatsapp', 'like', "%{$search}%"));
            });
        }

        $page = $query->paginate(15);
        $items = array_map(fn (Order $o) => OrderReceiptHelper::attachReceiptMeta($o, $store), $page->items());

        return $this->ok([
            'data' => $items,
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, Order $order)
    {
        $this->own($request, $order, 'Pesanan');
        $store = $this->currentStore($request);

        $loaded = $order->load(['client', 'items.menu', 'statusLogs', 'campaign', 'store']);
        return $this->ok(['data' => OrderReceiptHelper::attachReceiptMeta($loaded, $store)]);
    }

    /** Antrian dapur (KDS): pesanan yang masih berjalan, terlama lebih dulu. */
    public function kds(Request $request)
    {
        $store = $this->currentStore($request);
        $orders = Order::with(['client', 'items.menu', 'campaign', 'store'])
            ->where('store_id', $store->id)
            ->whereIn('status', self::KDS_STATUSES)
            ->orderBy('id')->get()
            ->map(fn (Order $o) => OrderReceiptHelper::attachReceiptMeta($o, $store))
            ->values();

        return $this->ok(['data' => $orders]);
    }

    public function updateStatus(Request $request, Order $order)
    {
        $this->own($request, $order, 'Pesanan');
        $store = $this->currentStore($request);

        $v = $request->validate([
            'status' => 'required|in:' . implode(',', Order::ALL_STATUSES),
            'note' => 'nullable|string',
            'rejection_reason' => 'nullable|string',
            'cancellation_reason_id' => 'nullable|exists:cancellation_reasons,id',
            'cancellation_reason' => 'nullable|string',
            'cancellation_remark' => 'nullable|string',
        ]);

        $order->status = $v['status'];
        if ($v['status'] === Order::STATUS_REJECT) {
            $reason = $v['cancellation_reason'] ?? ($v['rejection_reason'] ?? 'Pesanan dibatalkan oleh dapur cabang.');
            $remark = trim((string)($v['cancellation_remark'] ?? ''));
            $fullReason = $reason . ($remark ? ' - ' . $remark : '');

            $order->rejection_reason = $fullReason;
            $order->cancelled_by = 'admin';
            $order->cancellation_reason_id = $v['cancellation_reason_id'] ?? null;
            $order->cancellation_reason = $reason;
            $order->cancellation_remark = $remark ?: null;
            $order->cancelled_at = now();

            foreach ($order->items as $item) {
                if ($item->menu) {
                    $item->menu->increment('current_stock', $item->quantity);
                }
            }

            app(\App\Services\StoreNotificationService::class)->notifyOrderCancelled($order, 'admin', $fullReason);
        }
        $order->save();

        OrderStatusLog::create([
            'order_id' => $order->id,
            'status' => $v['status'],
            'note' => $v['note'] ?? ($v['status'] === Order::STATUS_REJECT ? ($order->rejection_reason ?? 'Pesanan dibatalkan oleh admin') : 'Status diubah via Aplikasi Mobile ' . $store->name),
        ]);
        $this->broadcast($order);

        return $this->ok(['data' => OrderReceiptHelper::attachReceiptMeta($order->load(['client', 'items.menu', 'statusLogs', 'campaign', 'store']), $store)],
            "Status pesanan {$order->order_number} menjadi {$v['status']}.");
    }

    public function cancel(Request $request, Order $order)
    {
        $this->own($request, $order, 'Pesanan');
        $store = $this->currentStore($request);

        $v = $request->validate([
            'cancellation_reason_id' => 'nullable|exists:cancellation_reasons,id',
            'reason' => 'required|string|max:255',
            'remark' => 'nullable|string|max:1000',
        ]);

        $reason = $v['reason'];
        $remark = trim((string)($v['remark'] ?? ''));

        if (!empty($v['cancellation_reason_id'])) {
            $reasonModel = \App\Models\CancellationReason::find($v['cancellation_reason_id']);
            if ($reasonModel && $reasonModel->requires_remark && empty($remark)) {
                return $this->fail('Mohon isi catatan detail jika memilih alasan Lainnya.', 422);
            }
        } elseif (mb_strtolower($reason) === 'lainnya' && empty($remark)) {
            return $this->fail('Mohon isi catatan detail jika memilih alasan Lainnya.', 422);
        }

        $fullReason = $reason . ($remark ? ' - ' . $remark : '');

        $order->update([
            'status' => Order::STATUS_REJECT,
            'rejection_reason' => $fullReason,
            'cancelled_by' => 'admin',
            'cancellation_reason_id' => $v['cancellation_reason_id'] ?? null,
            'cancellation_reason' => $reason,
            'cancellation_remark' => $remark ?: null,
            'cancelled_at' => now(),
        ]);

        foreach ($order->items as $item) {
            if ($item->menu) {
                $item->menu->increment('current_stock', $item->quantity);
            }
        }

        OrderStatusLog::create([
            'order_id' => $order->id,
            'status' => Order::STATUS_REJECT,
            'note' => 'Pesanan dibatalkan oleh Admin Dapur Cabang ' . $store->name . '. Alasan: ' . $fullReason,
        ]);

        $this->broadcast($order);
        app(\App\Services\StoreNotificationService::class)->notifyOrderCancelled($order, 'admin', $fullReason);

        return $this->ok(['data' => OrderReceiptHelper::attachReceiptMeta($order->load(['client', 'items.menu', 'statusLogs', 'campaign', 'store']), $store)],
            "Pesanan {$order->order_number} berhasil dibatalkan oleh Admin.");
    }

    public function verifyPayment(Request $request, Order $order)
    {
        $this->own($request, $order, 'Pesanan');

        $order->payment_status = 'paid';
        if (in_array($order->status, [Order::STATUS_CONFIRMED, 'pending'])) {
            $order->status = Order::STATUS_PROCESSING;
        }
        $order->save();

        OrderStatusLog::create([
            'order_id' => $order->id,
            'status' => $order->status,
            'note' => 'Pembayaran pesanan berhasil diverifikasi oleh Admin Cabang (Status: PAID). Pesanan dilanjutkan ke dapur.',
        ]);
        $this->broadcast($order);

        return $this->ok(['data' => OrderReceiptHelper::attachReceiptMeta($order->load(['client', 'items.menu', 'statusLogs', 'campaign', 'store']), $this->currentStore($request))],
            "Pembayaran {$order->order_number} terverifikasi (PAID).");
    }

    public function syncMidtrans(Request $request, Order $order)
    {
        return $this->syncGateway($request, $order, 'Midtrans', fn ($store, $o) => (new MidtransPaymentService())->checkPaymentStatus($store, $o));
    }

    public function syncMayar(Request $request, Order $order)
    {
        return $this->syncGateway($request, $order, 'Mayar.id', fn ($store, $o) => (new MayarPaymentService())->checkPaymentStatus($store, $o));
    }

    /**
     * Buat pickup / request pengiriman ke KiriminAja untuk order delivery.
     */
    public function bookShipping(Request $request, Order $order, ShippingService $shipping)
    {
        $this->own($request, $order, 'Pesanan');
        $store = $this->currentStore($request);

        try {
            $result = $shipping->createShipment($order);
            $fresh = $order->fresh(['client', 'items.menu', 'statusLogs', 'campaign', 'store']);
            $msg = 'Pickup KiriminAja berhasil dibuat!'
                . (!empty($result['awb'])
                    ? ' No. Resi (AWB): ' . $result['awb']
                    : ' Order ID: ' . ($result['order_id'] ?? $fresh->ka_order_id));

            return $this->ok([
                'shipping' => $result,
                'data' => OrderReceiptHelper::attachReceiptMeta($fresh, $store),
            ], $msg);
        } catch (KiriminAjaException $e) {
            $fresh = $order->fresh(['client', 'items.menu', 'statusLogs', 'campaign', 'store']);
            $serviceNotFound = ShippingService::isServiceNotFoundError($e->getMessage());
            $msg = 'Gagal membuat pickup KiriminAja: ' . $e->getMessage();
            if ($serviceNotFound) {
                $msg .= ' Notifikasi ganti layanan telah dikirim ke Storefront pembeli.';
            }
            return response()->json([
                'success' => false,
                'message' => $msg,
                'service_not_found' => $serviceNotFound,
                'data' => OrderReceiptHelper::attachReceiptMeta($fresh, $store),
            ], 422);
        }
    }

    /**
     * Sinkronkan status tracking terbaru dari KiriminAja.
     */
    public function refreshShipping(Request $request, Order $order, ShippingService $shipping)
    {
        $this->own($request, $order, 'Pesanan');
        $store = $this->currentStore($request);

        try {
            $tracking = $shipping->refreshTracking($order);
            $fresh = $order->fresh(['client', 'items.menu', 'statusLogs', 'campaign', 'store']);
            $msg = 'Status pengiriman diperbarui: ' . ($tracking['label'] ?? $tracking['status'])
                . (!empty($tracking['awb']) ? ' (AWB: ' . $tracking['awb'] . ')' : '');

            return $this->ok([
                'tracking' => $tracking,
                'data' => OrderReceiptHelper::attachReceiptMeta($fresh, $store),
            ], $msg);
        } catch (KiriminAjaException $e) {
            return $this->fail('Gagal refresh tracking: ' . $e->getMessage(), 422);
        }
    }

    /**
     * Batalkan pickup / shipment di KiriminAja.
     */
    public function cancelShipping(Request $request, Order $order, ShippingService $shipping)
    {
        $this->own($request, $order, 'Pesanan');
        $store = $this->currentStore($request);

        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:200',
        ]);

        try {
            $res = $shipping->cancelShipment($order, $validated['reason']);
            $fresh = $order->fresh(['client', 'items.menu', 'statusLogs', 'campaign', 'store']);

            return $this->ok([
                'shipping' => $res,
                'data' => OrderReceiptHelper::attachReceiptMeta($fresh, $store),
            ], 'Pengiriman KiriminAja berhasil dibatalkan.');
        } catch (KiriminAjaException $e) {
            return $this->fail('Gagal membatalkan pengiriman: ' . $e->getMessage(), 422);
        }
    }

    /**
     * Tandai layanan kurir saat ini tidak tersedia & kirim notifikasi ganti layanan ke Storefront.
     */
    public function requestShippingChange(Request $request, Order $order, ShippingService $shipping)
    {
        $this->own($request, $order, 'Pesanan');
        $store = $this->currentStore($request);

        try {
            $reason = trim((string) $request->input('reason', ''));
            $shipping->markServiceUnavailable($order, $reason !== '' ? $reason : null, true);
            $fresh = $order->fresh(['client', 'items.menu', 'statusLogs', 'campaign', 'store']);

            return $this->ok([
                'data' => OrderReceiptHelper::attachReceiptMeta($fresh, $store),
            ], 'Notifikasi ganti layanan pengiriman telah dikirim ke Storefront pembeli.');
        } catch (KiriminAjaException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    protected function syncGateway(Request $request, Order $order, string $label, callable $check)
    {
        $this->own($request, $order, 'Pesanan');

        try {
            $res = $check($this->currentStore($request), $order);

            if (!empty($res['success']) && !empty($res['is_paid'])) {
                if ($order->payment_status !== 'paid') {
                    $order->update([
                        'payment_status' => 'paid',
                        'status' => in_array($order->status, [Order::STATUS_CONFIRMED, 'pending']) ? Order::STATUS_PROCESSING : $order->status,
                    ]);
                    OrderStatusLog::create([
                        'order_id' => $order->id,
                        'status' => $order->status,
                        'note' => "Pembayaran lunas terverifikasi via Sinkronisasi {$label} oleh admin cabang.",
                    ]);
                    $this->broadcast($order);
                }

                return $this->ok(['paid' => true, 'data' => OrderReceiptHelper::attachReceiptMeta($order->fresh(['client', 'items.menu', 'statusLogs', 'campaign', 'store']), $this->currentStore($request))],
                    "Pembayaran {$order->order_number} LUNAS dari {$label}.");
            }

            $info = $res['message'] ?? $res['transaction_status'] ?? $res['status'] ?? 'Belum Lunas';

            return $this->ok(['paid' => false, 'data' => OrderReceiptHelper::attachReceiptMeta($order->fresh(['client', 'items.menu', 'statusLogs', 'campaign', 'store']), $this->currentStore($request))],
                "Respon {$label}: {$info}. Pembayaran belum terkonfirmasi lunas.");
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => "Gagal menghubungi server {$label}: " . $e->getMessage()], 502);
        }
    }

    protected function broadcast(Order $order): void
    {
        try {
            broadcast(new OrderStatusUpdated($order->load(['store', 'client', 'items.menu', 'statusLogs', 'campaign'])));
        } catch (\Throwable $e) {
            // Reverb tidak berjalan: abaikan
        }
    }
}
