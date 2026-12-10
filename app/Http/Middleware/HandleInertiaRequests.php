<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $superadminUser = \Illuminate\Support\Facades\Auth::guard('superadmin')->user();
        $webUser = \Illuminate\Support\Facades\Auth::guard('web')->user();
        $authUser = $superadminUser ?? $webUser;

        $sessionCustomer = null;
        $customerClientId = $request->session()->get('customer_client_id');
        if ($customerClientId) {
            $client = \App\Models\Client::find($customerClientId);
            if ($client && $client->is_active) {
                $sessionCustomer = [
                    'id' => $client->id,
                    'name' => $client->name,
                    'email' => $client->email,
                    'whatsapp' => $client->whatsapp,
                    'avatar' => $client->avatar,
                    'loyalty_points' => (int) ($client->loyalty_points ?? 0),
                    'is_loyalty_member' => (bool) $client->is_loyalty_member,
                    'is_active' => (bool) $client->is_active,
                ];
            }
        }

        return [
            ...parent::share($request),
            'customer' => $sessionCustomer,
            'auth' => [
                'user' => $authUser ? [
                    'id' => $authUser->id,
                    'name' => $authUser->name,
                    'username' => $authUser->username,
                    'role' => $authUser->role,
                    'is_super_admin' => $authUser->isSuperAdmin(),
                    'store_id' => $authUser->store_id,
                ] : null,
                'is_super_admin' => \Illuminate\Support\Facades\Auth::guard('superadmin')->check() 
                    || ($webUser && $webUser->isSuperAdmin()),
            ],
            'onesignal' => [
                'app_id' => config('onesignal.app_id'),
                'safari_web_id' => config('onesignal.safari_web_id'),
                'customer_external_id_prefix' => config('onesignal.customer_external_id_prefix', 'naumil-customer-'),
            ],
        ];
    }
}
