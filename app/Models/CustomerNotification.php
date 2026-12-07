<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerNotification extends Model
{
    public const TYPE_SHIPPING = 'shipping';
    public const TYPE_ORDER = 'order';

    protected $fillable = [
        'client_id',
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

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
