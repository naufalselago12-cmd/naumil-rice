<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\CustomerNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerNotificationController extends Controller
{
    protected function resolveClient(Request $request): ?Client
    {
        $clientId = session('customer_client_id');
        if ($clientId) {
            return Client::find($clientId);
        }

        return null;
    }

    public function feed(Request $request): JsonResponse
    {
        $client = $this->resolveClient($request);
        if (!$client) {
            return response()->json([
                'success' => true,
                'authenticated' => false,
                'items' => [],
                'unread_count' => 0,
                'latest_id' => 0,
            ]);
        }

        $limit = min(max((int) $request->query('limit', 20), 1), 50);
        $query = CustomerNotification::where('client_id', $client->id)->orderByDesc('id');

        if ($request->filled('after_id')) {
            $query->where('id', '>', (int) $request->query('after_id'));
        }
        if ($request->filled('before_id')) {
            $query->where('id', '<', (int) $request->query('before_id'));
        }

        $items = $query->limit($limit)->get();
        $unreadCount = CustomerNotification::where('client_id', $client->id)->whereNull('read_at')->count();
        $latestId = (int) CustomerNotification::where('client_id', $client->id)->max('id');

        return response()->json([
            'success' => true,
            'authenticated' => true,
            'items' => $items->map(fn (CustomerNotification $n) => $this->present($n))->values()->all(),
            'unread_count' => $unreadCount,
            'latest_id' => $latestId,
            'has_more' => $items->count() >= $limit,
        ]);
    }

    public function markRead(Request $request, int $notification): JsonResponse
    {
        $client = $this->resolveClient($request);
        if (!$client) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        CustomerNotification::where('client_id', $client->id)
            ->where('id', $notification)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $unreadCount = CustomerNotification::where('client_id', $client->id)->whereNull('read_at')->count();

        return response()->json([
            'success' => true,
            'unread_count' => $unreadCount,
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $client = $this->resolveClient($request);
        if (!$client) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        CustomerNotification::where('client_id', $client->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'success' => true,
            'unread_count' => 0,
        ]);
    }

    protected function present(CustomerNotification $n): array
    {
        $orderNumber = $n->data['order_number'] ?? '';

        return [
            'id' => $n->id,
            'order_id' => $n->order_id,
            'type' => $n->type,
            'event' => $n->event,
            'title' => $n->title,
            'body' => $n->body,
            'data' => $n->data,
            'is_read' => $n->read_at !== null,
            'created_at' => $n->created_at->toIso8601String(),
            'created_human' => $n->created_at->locale('id')->isoFormat('D MMM YYYY, HH:mm'),
            'trace_url' => $orderNumber !== '' ? '/trace/' . $orderNumber : '/customer/profile',
        ];
    }
}
