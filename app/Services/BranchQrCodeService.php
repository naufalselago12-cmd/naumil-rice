<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Generates high-scannability Branch Frontend Store QR Codes (ECC Level H)
 * with the circular Naumil Rice Bowl PNG logo embedded cleanly in the center.
 */
class BranchQrCodeService
{
    /** Default quiet zone border in QR modules (ISO/IEC 18004 requires >= 4). */
    private const QUIET_ZONE_MODULES = 4;

    /** Logo diameter as a ratio of the inner QR matrix width (~22% covers ~3.8% area, well within ECC-H 30%). */
    private const LOGO_DIAMETER_RATIO = 0.22;

    /** White circular halo diameter around the logo (~25.5% of QR matrix width). */
    private const HALO_DIAMETER_RATIO = 0.255;

    /**
     * Build the canonical frontend store URL that the scanned QR code opens directly.
     */
    public function getBranchFrontendUrl(Store $store): string
    {
        $identifier = trim((string) ($store->slug ?: $store->code ?: Str::slug((string) $store->name)));

        return url('/' . ltrim($identifier, '/'));
    }

    /**
     * Absolute path to the circular transparent Naumil Rice Bowl PNG logo embedded in the QR center.
     */
    public function getLogoPath(): string
    {
        $primary = public_path('images/qr-branch-logo.png');
        if (is_file($primary)) {
            return $primary;
        }

        return public_path('images/logo-round.png');
    }

    /**
     * Encode the URL as a High Error-Correction QR matrix (minimum version 3 for comfortable center logo clearance).
     */
    public function encodeUrl(string $url): QrCodeMatrix
    {
        return QrCodeMatrix::encodeText($url, QrCodeMatrix::ECC_HIGH, 3, 40, true);
    }

    /**
     * Render a crisp PNG binary string of the Branch QR Code with centered logo.
     */
    public function renderPng(string $targetUrl, int $size = 1000): string
    {
        if (!extension_loaded('gd')) {
            throw new RuntimeException('Ekstensi PHP GD tidak tersedia untuk merender PNG QR Code.');
        }

        $size = max(320, min(2000, $size));
        $qr = $this->encodeUrl($targetUrl);
        $modulesCount = $qr->size;
        $totalModules = $modulesCount + (self::QUIET_ZONE_MODULES * 2);

        // Choose integer pixel scale per module so QR modules are razor-sharp (zero fractional blur)
        $modulePx = max(4, intdiv($size, $totalModules));
        $gridPx = $totalModules * $modulePx;
        $canvasSize = max($size, $gridPx);
        $offset = intdiv($canvasSize - $gridPx, 2);

        $canvas = imagecreatetruecolor($canvasSize, $canvasSize);
        if (!$canvas) {
            throw new RuntimeException('Gagal menginisialisasi kanvas gambar QR Code.');
        }

        imagealphablending($canvas, true);
        imagesavealpha($canvas, false);

        $white = imagecolorallocate($canvas, 255, 255, 255);
        $black = imagecolorallocate($canvas, 15, 23, 42); // Deep slate-black for ultra-crisp print & camera contrast
        imagefilledrectangle($canvas, 0, 0, $canvasSize - 1, $canvasSize - 1, $white);

        $qrOrigin = $offset + (self::QUIET_ZONE_MODULES * $modulePx);
        $qrWidthPx = $modulesCount * $modulePx;

        // Draw QR modules
        for ($y = 0; $y < $modulesCount; $y++) {
            $py = $qrOrigin + ($y * $modulePx);
            for ($x = 0; $x < $modulesCount; $x++) {
                if ($qr->getModule($x, $y)) {
                    $px = $qrOrigin + ($x * $modulePx);
                    imagefilledrectangle($canvas, $px, $py, $px + $modulePx - 1, $py + $modulePx - 1, $black);
                }
            }
        }

        // Composite anti-aliased white circular halo + centered Naumil Rice Bowl PNG logo
        $this->drawCenteredLogoOnGdCanvas($canvas, $qrOrigin, $qrWidthPx);

        ob_start();
        imagepng($canvas, null, 6);
        $pngBinary = (string) ob_get_clean();
        imagedestroy($canvas);

        return $pngBinary;
    }

    /**
     * Render a crisp standalone SVG string with embedded base64 PNG logo in the exact center.
     * Works even without PHP GD and scales infinitely for posters/banners.
     */
    public function renderSvg(string $targetUrl, int $displaySize = 512): string
    {
        $displaySize = max(200, min(2000, $displaySize));
        $qr = $this->encodeUrl($targetUrl);
        $modulesCount = $qr->size;
        $quiet = self::QUIET_ZONE_MODULES;
        $totalModules = $modulesCount + ($quiet * 2);

        // Combine dark modules into a compact single SVG path
        $pathParts = [];
        for ($y = 0; $y < $modulesCount; $y++) {
            $my = $y + $quiet;
            $x = 0;
            while ($x < $modulesCount) {
                if (!$qr->getModule($x, $y)) {
                    $x++;
                    continue;
                }
                $runStart = $x;
                while ($x < $modulesCount && $qr->getModule($x, $y)) {
                    $x++;
                }
                $runLen = $x - $runStart;
                $mx = $runStart + $quiet;
                $pathParts[] = "M{$mx},{$my}h{$runLen}v1h-{$runLen}z";
            }
        }
        $pathData = implode('', $pathParts);

        $center = $totalModules / 2.0;
        $haloRadius = ($modulesCount * self::HALO_DIAMETER_RATIO) / 2.0;
        $logoDiameter = $modulesCount * self::LOGO_DIAMETER_RATIO;
        $logoXY = $center - ($logoDiameter / 2.0);

        $logoMarkup = '';
        $logoPath = $this->getLogoPath();
        if (is_file($logoPath)) {
            $logoBase64 = base64_encode((string) file_get_contents($logoPath));
            $logoMarkup = sprintf(
                '<circle cx="%.3f" cy="%.3f" r="%.3f" fill="#ffffff"/>'
                . '<image x="%.3f" y="%.3f" width="%.3f" height="%.3f" href="data:image/png;base64,%s" preserveAspectRatio="xMidYMid meet"/>',
                $center,
                $center,
                $haloRadius,
                $logoXY,
                $logoXY,
                $logoDiameter,
                $logoDiameter,
                $logoBase64
            );
        }

        $safeTitle = htmlspecialchars('QR Code ' . $targetUrl, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return sprintf(
            '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" role="img" aria-label="%s" shape-rendering="crispEdges">'
            . '<title>%s</title>'
            . '<rect width="%d" height="%d" fill="#ffffff"/>'
            . '<path d="%s" fill="#0f172a"/>'
            . '<g shape-rendering="geometricPrecision">%s</g>'
            . '</svg>',
            $totalModules,
            $totalModules,
            $displaySize,
            $displaySize,
            $safeTitle,
            $safeTitle,
            $totalModules,
            $totalModules,
            $pathData,
            $logoMarkup
        );
    }

    /**
     * Draw an anti-aliased white circular halo and the circular PNG logo in the exact center of the QR canvas.
     */
    private function drawCenteredLogoOnGdCanvas(\GdImage $canvas, int $qrOrigin, int $qrWidthPx): void
    {
        $logoPath = $this->getLogoPath();
        if (!is_file($logoPath)) {
            return;
        }

        $logoImg = @imagecreatefrompng($logoPath);
        if (!$logoImg) {
            return;
        }

        $haloDiameter = (int) round($qrWidthPx * self::HALO_DIAMETER_RATIO);
        $logoDiameter = (int) round($qrWidthPx * self::LOGO_DIAMETER_RATIO);

        // Supersample the circular white badge at 2x so the outer circular edge is silky-smooth
        $badgeHiSize = $haloDiameter * 2;
        $badgeHi = imagecreatetruecolor($badgeHiSize, $badgeHiSize);
        imagealphablending($badgeHi, false);
        imagesavealpha($badgeHi, true);

        $clear = imagecolorallocatealpha($badgeHi, 255, 255, 255, 127);
        imagefilledrectangle($badgeHi, 0, 0, $badgeHiSize - 1, $badgeHiSize - 1, $clear);

        $cx = ($badgeHiSize - 1) / 2.0;
        $cy = ($badgeHiSize - 1) / 2.0;
        $innerR = ($badgeHiSize / 2.0) - 2.0;
        $outerR = ($badgeHiSize / 2.0) - 0.5;

        for ($y = 0; $y < $badgeHiSize; $y++) {
            $dy = $y - $cy;
            for ($x = 0; $x < $badgeHiSize; $x++) {
                $dx = $x - $cx;
                $dist = sqrt(($dx * $dx) + ($dy * $dy));
                if ($dist <= $innerR) {
                    $col = imagecolorallocatealpha($badgeHi, 255, 255, 255, 0);
                    imagesetpixel($badgeHi, $x, $y, $col);
                } elseif ($dist < $outerR) {
                    $t = ($dist - $innerR) / ($outerR - $innerR);
                    $alpha = (int) round($t * 127);
                    $col = imagecolorallocatealpha($badgeHi, 255, 255, 255, $alpha);
                    imagesetpixel($badgeHi, $x, $y, $col);
                }
            }
        }

        $qrCenter = $qrOrigin + ($qrWidthPx / 2.0);
        $haloX = (int) round($qrCenter - ($haloDiameter / 2.0));
        $haloY = (int) round($qrCenter - ($haloDiameter / 2.0));
        imagecopyresampled($canvas, $badgeHi, $haloX, $haloY, 0, 0, $haloDiameter, $haloDiameter, $badgeHiSize, $badgeHiSize);
        imagedestroy($badgeHi);

        // Composite the transparent circular PNG logo directly on top of the white circular halo
        $logoX = (int) round($qrCenter - ($logoDiameter / 2.0));
        $logoY = (int) round($qrCenter - ($logoDiameter / 2.0));
        imagecopyresampled(
            $canvas,
            $logoImg,
            $logoX,
            $logoY,
            0,
            0,
            $logoDiameter,
            $logoDiameter,
            imagesx($logoImg),
            imagesy($logoImg)
        );
        imagedestroy($logoImg);
    }
}
