<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Services\BranchQrCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StoreBranchQrCodeTest extends TestCase
{
    use RefreshDatabase;

    private function createStoreAndAdmin(string $name, string $slug, string $code, string $username): array
    {
        $store = Store::create([
            'name' => $name,
            'slug' => $slug,
            'code' => $code,
            'address' => 'Jl. Contoh Cabang No. 10, Jakarta',
            'phone' => '081234567890',
            'status' => 'active',
            'payment_type' => Store::PAYMENT_TYPE_QRIS_STATIC,
        ]);

        $admin = User::create([
            'name' => 'Admin ' . $name,
            'username' => $username,
            'email' => $username . '@naumil.test',
            'password' => Hash::make('password123'),
            'role' => User::ROLE_STORE_ADMIN,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        return [$store, $admin];
    }

    public function test_settings_page_displays_generate_branch_qr_button_and_frontend_url(): void
    {
        [$store, $admin] = $this->createStoreAndAdmin('Naumil Bekasi', 'naumil-bekasi', 'NRB-BKS', 'admin_bekasi');

        $expectedFrontendUrl = url('/naumil-bekasi');

        $response = $this->actingAs($admin)->get('/naumil-bekasi/backend/settings');

        $response->assertOk();
        $response->assertSee('Generate QR Code Cabang');
        $response->assertSee('id="branchQrDialog"', false);
        $response->assertSee('closedby="any"', false);
        $response->assertSee($expectedFrontendUrl);
    }

    public function test_branch_qr_png_endpoint_embeds_center_logo_and_targets_branch_frontend(): void
    {
        [$store, $admin] = $this->createStoreAndAdmin('Naumil Depok', 'naumil-depok', 'NRB-DPK', 'admin_depok');

        $expectedFrontendUrl = url('/naumil-depok');

        $response = $this->actingAs($admin)->get('/naumil-depok/backend/settings/branch-qr');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('X-Branch-Qr-Target', $expectedFrontendUrl);

        $binary = $response->getContent();
        // Verify PNG magic signature
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($binary, 0, 8));

        // Verify dimensions and presence of colorful center logo pixels (red from Naumil Rice Bowl logo)
        $img = imagecreatefromstring($binary);
        $this->assertNotFalse($img);
        $w = imagesx($img);
        $h = imagesy($img);
        $this->assertGreaterThanOrEqual(900, $w);
        $this->assertSame($w, $h);

        $cx = intdiv($w, 2);
        $cy = intdiv($h, 2);
        $redPixels = 0;
        for ($dy = -90; $dy <= 90; $dy += 4) {
            for ($dx = -90; $dx <= 90; $dx += 4) {
                $rgba = imagecolorsforindex($img, imagecolorat($img, $cx + $dx, $cy + $dy));
                if ($rgba['red'] > 170 && $rgba['green'] < 80 && $rgba['blue'] < 80) {
                    $redPixels++;
                }
            }
        }
        imagedestroy($img);

        $this->assertGreaterThan(50, $redPixels, 'Center of QR PNG must contain the red Naumil Rice Bowl logo.');

        // Verify download disposition header
        $downloadRes = $this->actingAs($admin)->get('/naumil-depok/backend/settings/branch-qr?download=1');
        $downloadRes->assertOk();
        $this->assertStringContainsString(
            'attachment; filename="QR-Cabang-naumil-depok.png"',
            (string) $downloadRes->headers->get('Content-Disposition')
        );
    }

    public function test_branch_qr_svg_and_print_views_work_correctly(): void
    {
        [$store, $admin] = $this->createStoreAndAdmin('Naumil Kemang', 'naumil-kemang', 'NRB-KMG', 'admin_kemang');
        $expectedFrontendUrl = url('/naumil-kemang');

        $svgRes = $this->actingAs($admin)->get('/naumil-kemang/backend/settings/branch-qr?format=svg&download=1');
        $svgRes->assertOk();
        $this->assertStringContainsString('image/svg+xml', (string) $svgRes->headers->get('Content-Type'));
        $this->assertStringContainsString('QR-Cabang-naumil-kemang.svg', (string) $svgRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString('<svg', $svgRes->getContent());
        $this->assertStringContainsString('data:image/png;base64,', $svgRes->getContent());
        $this->assertStringContainsString($expectedFrontendUrl, $svgRes->getContent());

        $printRes = $this->actingAs($admin)->get('/naumil-kemang/backend/settings/branch-qr/print');
        $printRes->assertOk();
        $printRes->assertSee('Naumil Kemang');
        $printRes->assertSee($expectedFrontendUrl);
        $printRes->assertSee('<svg', false);
        $printRes->assertSee('data:image/png;base64,', false);
    }

    public function test_branch_qr_respects_store_scope_authorization(): void
    {
        [$storeA, $adminA] = $this->createStoreAndAdmin('Cabang A', 'cabang-a', 'NRB-A', 'admin_a');
        [$storeB, $adminB] = $this->createStoreAndAdmin('Cabang B', 'cabang-b', 'NRB-B', 'admin_b');

        // Admin A cannot generate QR for Cabang B
        $res = $this->actingAs($adminA)->get('/cabang-b/backend/settings/branch-qr');
        $res->assertRedirect('/cabang-a/backend');

        // Unauthenticated user is redirected to store login
        auth()->logout();
        $guestRes = $this->get('/cabang-b/backend/settings/branch-qr');
        $guestRes->assertRedirect('/cabang-b/backend/login');
    }

    public function test_branch_frontend_url_from_qr_service_resolves_directly_to_store_front(): void
    {
        [$store, $admin] = $this->createStoreAndAdmin('Naumil Senayan', 'naumil-senayan', 'NRB-SNY', 'admin_qr_senayan');

        $service = app(BranchQrCodeService::class);
        $url = $service->getBranchFrontendUrl($store);

        $this->assertSame(url('/naumil-senayan'), $url);
        $this->assertFileExists($service->getLogoPath());

        // Visiting the exact URL encoded in the QR opens the branch frontend directly (HTTP 200)
        $frontRes = $this->get($url);
        $frontRes->assertOk();
    }
}
