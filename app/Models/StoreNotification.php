<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreNotification extends Model
{
    public const TYPE_COD = 'cod';                 // Bayar setelah makanan jadi (online)
    public const TYPE_DIRECT = 'direct';           // Bayar langsung QRIS / Payment Gateway (online)
    public const TYPE_CANCEL = 'cancel';           // Pesanan dibatalkan (customer / admin)
    public const TYPE_CASHIER = 'cashier';         // Transaksi POS Kasir (Cash / QRIS Midtrans)
    public const TYPE_QRIS_STATIC = 'qris_static'; // Pembayaran QR Static Midtrans (tanpa order transaksi)
    public const TYPE_SHIPPING = 'shipping';       // Semua perubahan status pengiriman KiriminAja

    protected $fillable = [
        'store_id',
        'order_id',
        'external_ref',
        'type',
        'event',
        'title',
        'body',
        'data',
        'push_status',
        'push_response',
        'read_at',
    ];

    protected $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
    ];

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
