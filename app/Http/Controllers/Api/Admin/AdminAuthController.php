<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use App\Services\StoreNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $field = filter_var($data['username'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::where($field, $data['username'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['username' => 'Username atau password yang dimasukkan salah.']);
        }

        if (!($user->isStoreAdmin() || $user->isCashier()) || !$user->store) {
            throw ValidationException::withMessages([
                'username' => 'Aplikasi ini hanya untuk akun Admin Toko atau Kasir yang terhubung ke sebuah cabang.',
            ]);
        }

        if (!$user->isActiveAccount()) {
            throw ValidationException::withMessages([
                'username' => 'Akun Anda sedang dinonaktifkan oleh admin toko. Hubungi admin cabang.',
            ]);
        }

        $token = $user->createToken($data['device_name'] ?? 'naumil-rice-apps')->plainTextToken;

        app()->terminating(function () use ($user) {
            app(StoreNotificationService::class)->ensureUserOneSignalEnabled($user);
        });

        return response()->json(['success' => true, 'token' => $token] + $this->profile($user));
    }

    public function me(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        app()->terminating(function () use ($user) {
            app(StoreNotificationService::class)->ensureUserOneSignalEnabled($user);
        });

        return response()->json(['success' => true] + $this->profile($user));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['success' => true, 'message' => 'Berhasil logout.']);
    }

    protected function profile(User $user): array
    {
        /** @var Store $store */
        $store = $user->store;

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => $user->isActiveAccount(),
            ],
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'slug' => $store->slug,
                'code' => $store->code,
                'logo' => $store->logo,
                'address' => $store->address,
                'phone' => $store->phone,
                'ka_city_name' => $store->ka_city_name,
                'ka_postal_code' => $store->ka_postal_code,
                'delivery_origin_full_address' => $store->delivery_origin_full_address,
                'delivery_weight_per_item' => (int) ($store->delivery_weight_per_item ?: config('kiriminaja.package.weight_per_item', 500)),
                'has_midtrans' => $store->hasMidtransConfigured(),
                'midtrans_environment' => $store->active_midtrans_environment,
            ],
            // external_id OneSignal aktif untuk seluruh akun cabang (Admin Toko & Kasir)
            'onesignal_external_id' => ($user->isStoreAdmin() || $user->isCashier())
                ? config('onesignal.external_id_prefix') . $user->id
                : null,
        ];
    }
}

