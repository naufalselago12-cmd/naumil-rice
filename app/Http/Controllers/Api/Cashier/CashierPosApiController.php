<?php

namespace App\Http\Controllers\Api\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Store;
use App\Services\CashierPosService;
use App\Services\KiriminAja\KiriminAjaException;
use App\Services\KiriminAja\ShippingService;
use Illuminate\Http\Request;

/**
 * API Mode Kasir (POS & KDS ringkas) untuk Aplikasi Mobile naumil_rice_apps.
 * Dapat diakses oleh akun Kasir maupun Admin Toko cabang yang aktif (via store.api.member).
 */
class CashierPosApiController extends Controller
{
    public function __construct(protected CashierPosService $pos)
    {
    }

    protected function store(Request $request): Store
    {
        return $request->attributes->get('store');
    }

    public function menus(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $this->pos->getActiveCatalog($this->store($request)),
        ]);
    }

    public function createOrder(Request $request)
    {
        $v = $request->validate([
            'payment_mode' => 'required|in:cash,qris',
            'mark_paid' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.menu_id' => 'required|integer|exists:menus,id',
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'items.*.selected_options' => 'nullable|array',
            'items.*.special_notes' => 'nullable|string|max:255',
        ]);

        $res = $this->pos->createOrder($this->store($request), $request->user(), $v);

        return response()->json($res, $res['success'] ? 201 : 422);
    }

    public function markPaid(Request $request, Order $order)
    {
        $updated = $this->pos->markCashPaid($this->store($request), $order, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Pesanan #{$updated->order_number} berhasil ditandai LUNAS (Cash).",
            'order' => $this->pos->presentOrder($updated),
        ]);
    }

    public function syncMidtrans(Request $request, Order $order)
    {
        return response()->json(
            $this->pos->syncQrisMidtrans($this->store($request), $order)
        );
    }

    public function recentOrders(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $this->pos->getRecentCashierOrders($this->store($request)),
        ]);
    }

    public function kdsQueue(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $this->pos->getKdsQueue($this->store($request)),
        ]);
    }

    public function updateKdsStatus(Request $request, Order $order)
    {
        $v = $request->validate([
            'status' => 'required|in:' . Order::STATUS_PACKAGING . ',' . Order::STATUS_READY,
        ]);

        $updated = $this->pos->updateKdsStatus($this->store($request), $order, $v['status'], $request->user());

        return response()->json([
            'success' => true,
            'message' => $v['status'] === Order::STATUS_READY
                ? "Pesanan #{$updated->order_number} selesai (Done)."
                : "Pesanan #{$updated->order_number} masuk tahap Packaging.",
            'order' => $this->pos->presentOrder($updated),
        ]);
    }

    /**
     * Buat pickup / request pengiriman ke KiriminAja dari Mode Kasir.
     */
    public function bookShipping(Request $request, Order $order, ShippingService $shipping)
    {
        $store = $this->store($request);
        if ((int) $order->store_id !== (int) $store->id) {
            abort(403, 'Pesanan bukan milik cabang Anda.');
        }

        try {
            $result = $shipping->createShipment($order);
            $fresh = $order->fresh(['client', 'items.menu', 'cashier', 'campaign', 'store']);
            $msg = 'Pickup KiriminAja berhasil dibuat!'
                . (!empty($result['awb'])
                    ? ' No. Resi (AWB): ' . $result['awb']
                    : ' Order ID: ' . ($result['order_id'] ?? $fresh->ka_order_id));

            return response()->json([
                'success' => true,
                'message' => $msg,
                'shipping' => $result,
                'order' => $this->pos->presentOrder($fresh),
            ]);
        } catch (KiriminAjaException $e) {
            $fresh = $order->fresh(['client', 'items.menu', 'cashier', 'campaign', 'store']);
            $serviceNotFound = ShippingService::isServiceNotFoundError($e->getMessage());
            $msg = 'Gagal membuat pickup KiriminAja: ' . $e->getMessage();
            if ($serviceNotFound) {
                $msg .= ' Notifikasi ganti layanan telah dikirim ke Storefront pembeli.';
            }
            return response()->json([
                'success' => false,
                'message' => $msg,
                'service_not_found' => $serviceNotFound,
                'order' => $this->pos->presentOrder($fresh),
            ], 422);
        }
    }

    /**
     * Sinkronkan status tracking terbaru KiriminAja dari Mode Kasir.
     */
    public function refreshShipping(Request $request, Order $order, ShippingService $shipping)
    {
        $store = $this->store($request);
        if ((int) $order->store_id !== (int) $store->id) {
            abort(403, 'Pesanan bukan milik cabang Anda.');
        }

        try {
            $tracking = $shipping->refreshTracking($order);
            $fresh = $order->fresh(['client', 'items.menu', 'cashier', 'campaign', 'store']);
            $msg = 'Status pengiriman diperbarui: ' . ($tracking['label'] ?? $tracking['status'])
                . (!empty($tracking['awb']) ? ' (AWB: ' . $tracking['awb'] . ')' : '');

            return response()->json([
                'success' => true,
                'message' => $msg,
                'tracking' => $tracking,
                'order' => $this->pos->presentOrder($fresh),
            ]);
        } catch (KiriminAjaException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal refresh tracking: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Batalkan pickup / shipment KiriminAja dari Mode Kasir.
     */
    public function cancelShipping(Request $request, Order $order, ShippingService $shipping)
    {
        $store = $this->store($request);
        if ((int) $order->store_id !== (int) $store->id) {
            abort(403, 'Pesanan bukan milik cabang Anda.');
        }

        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:200',
        ]);

        try {
            $res = $shipping->cancelShipment($order, $validated['reason']);
            $fresh = $order->fresh(['client', 'items.menu', 'cashier', 'campaign', 'store']);

            return response()->json([
                'success' => true,
                'message' => 'Pengiriman KiriminAja berhasil dibatalkan.',
                'shipping' => $res,
                'order' => $this->pos->presentOrder($fresh),
            ]);
        } catch (KiriminAjaException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membatalkan pengiriman: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Tandai layanan kurir tidak tersedia & kirim notifikasi ganti layanan ke Storefront dari Mode Kasir.
     */
    public function requestShippingChange(Request $request, Order $order, ShippingService $shipping)
    {
        $store = $this->store($request);
        if ((int) $order->store_id !== (int) $store->id) {
            abort(403, 'Pesanan bukan milik cabang Anda.');
        }

        try {
            $reason = trim((string) $request->input('reason', ''));
            $shipping->markServiceUnavailable($order, $reason !== '' ? $reason : null, true);
            $fresh = $order->fresh(['client', 'items.menu', 'cashier', 'campaign', 'store']);

            return response()->json([
                'success' => true,
                'message' => 'Notifikasi ganti layanan pengiriman telah dikirim ke Storefront pembeli.',
                'order' => $this->pos->presentOrder($fresh),
            ]);
        } catch (KiriminAjaException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}

