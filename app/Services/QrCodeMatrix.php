<?php

namespace App\Services;

use InvalidArgumentException;
use RangeException;

/**
 * Dependency-free ISO/IEC 18004 QR Code Model 2 encoder (Versions 1-40, ECC L/M/Q/H).
 * Algorithm adapted from Project Nayuki's QR Code Generator (MIT License).
 */
class QrCodeMatrix
{
    public const ECC_LOW = 0;
    public const ECC_MEDIUM = 1;
    public const ECC_QUARTILE = 2;
    public const ECC_HIGH = 3;

    private const MIN_VERSION = 1;
    private const MAX_VERSION = 40;

    private const PENALTY_N1 = 3;
    private const PENALTY_N2 = 3;
    private const PENALTY_N3 = 40;
    private const PENALTY_N4 = 10;

    /** Format bits indexed by ECC ordinal (L=0, M=1, Q=2, H=3). */
    private const ECC_FORMAT_BITS = [1, 0, 3, 2];

    /** @var array<int, array<int, int>> */
    private const ECC_CODEWORDS_PER_BLOCK = [
        [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    /** @var array<int, array<int, int>> */
    private const NUM_ERROR_CORRECTION_BLOCKS = [
        [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];

    public readonly int $version;
    public readonly int $size;
    public readonly int $eccLevel;
    public readonly int $mask;

    /** @var array<int, array<int, bool>> */
    private array $modules = [];

    /** @var array<int, array<int, bool>> */
    private array $isFunction = [];

    /**
     * Encode a UTF-8 string into a QR Code matrix using Byte mode.
     */
    public static function encodeText(
        string $text,
        int $eccLevel = self::ECC_HIGH,
        int $minVersion = 1,
        int $maxVersion = 40,
        bool $boostEcc = true
    ): self {
        if ($eccLevel < self::ECC_LOW || $eccLevel > self::ECC_HIGH) {
            throw new InvalidArgumentException('Invalid QR error correction level.');
        }
        if ($minVersion < self::MIN_VERSION || $minVersion > $maxVersion || $maxVersion > self::MAX_VERSION) {
            throw new RangeException('Invalid QR version range.');
        }

        $bytes = $text === '' ? [] : array_values(unpack('C*', $text));
        $numBytes = count($bytes);

        $version = $minVersion;
        $dataUsedBits = 0;
        for (; $version <= $maxVersion; $version++) {
            $ccBits = self::byteModeCharCountBits($version);
            if ($numBytes >= (1 << $ccBits)) {
                if ($version >= $maxVersion) {
                    throw new RangeException('Data too long for QR Code.');
                }
                continue;
            }
            $usedBits = 4 + $ccBits + ($numBytes * 8);
            $capacityBits = self::getNumDataCodewords($version, $eccLevel) * 8;
            if ($usedBits <= $capacityBits) {
                $dataUsedBits = $usedBits;
                break;
            }
            if ($version >= $maxVersion) {
                throw new RangeException('Data too long for QR Code.');
            }
        }

        if ($boostEcc) {
            foreach ([self::ECC_MEDIUM, self::ECC_QUARTILE, self::ECC_HIGH] as $higherEcc) {
                if ($higherEcc > $eccLevel && $dataUsedBits <= self::getNumDataCodewords($version, $higherEcc) * 8) {
                    $eccLevel = $higherEcc;
                }
            }
        }

        // Build bit buffer (Byte mode = 0x4)
        $bits = [];
        self::appendBits(0x4, 4, $bits);
        self::appendBits($numBytes, self::byteModeCharCountBits($version), $bits);
        foreach ($bytes as $byte) {
            self::appendBits($byte, 8, $bits);
        }

        $dataCapacityBits = self::getNumDataCodewords($version, $eccLevel) * 8;

        // Terminator & byte alignment
        self::appendBits(0, min(4, $dataCapacityBits - count($bits)), $bits);
        self::appendBits(0, (8 - (count($bits) % 8)) % 8, $bits);

        // Pad alternating 0xEC and 0x11
        for ($padByte = 0xEC; count($bits) < $dataCapacityBits; $padByte ^= (0xEC ^ 0x11)) {
            self::appendBits($padByte, 8, $bits);
        }

        // Pack into big-endian data codewords
        $numCodewords = intdiv(count($bits), 8);
        $dataCodewords = array_fill(0, $numCodewords, 0);
        foreach ($bits as $i => $bit) {
            if ($bit !== 0) {
                $dataCodewords[$i >> 3] |= (1 << (7 - ($i & 7)));
            }
        }

        return new self($version, $eccLevel, $dataCodewords);
    }

    /**
     * @param array<int, int> $dataCodewords
     */
    private function __construct(int $version, int $eccLevel, array $dataCodewords)
    {
        $this->version = $version;
        $this->eccLevel = $eccLevel;
        $this->size = $version * 4 + 17;

        $emptyRow = array_fill(0, $this->size, false);
        $this->modules = array_fill(0, $this->size, $emptyRow);
        $this->isFunction = array_fill(0, $this->size, $emptyRow);

        $this->drawFunctionPatterns();
        $allCodewords = $this->addEccAndInterleave($dataCodewords);
        $this->drawCodewords($allCodewords);

        $bestMask = 0;
        $minPenalty = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->applyMask($m);
            $this->drawFormatBits($m);
            $penalty = $this->getPenaltyScore();
            if ($penalty < $minPenalty) {
                $minPenalty = $penalty;
                $bestMask = $m;
            }
            $this->applyMask($m); // XOR undo
        }

        $this->mask = $bestMask;
        $this->applyMask($bestMask);
        $this->drawFormatBits($bestMask);
        $this->isFunction = [];
    }

    public function getModule(int $x, int $y): bool
    {
        return $x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size && $this->modules[$y][$x];
    }

    /**
     * @return array<int, array<int, bool>>
     */
    public function getModules(): array
    {
        return $this->modules;
    }

    private static function byteModeCharCountBits(int $version): int
    {
        return $version <= 9 ? 8 : 16;
    }

    /**
     * @param array<int, int> $bits
     */
    private static function appendBits(int $val, int $len, array &$bits): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    private static function getBit(int $x, int $i): bool
    {
        return (($x >> $i) & 1) !== 0;
    }

    private static function getNumRawDataModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $numAlign = intdiv($version, 7) + 2;
            $result -= (25 * $numAlign - 10) * $numAlign - 55;
            if ($version >= 7) {
                $result -= 36;
            }
        }
        return $result;
    }

    private static function getNumDataCodewords(int $version, int $eccLevel): int
    {
        return intdiv(self::getNumRawDataModules($version), 8)
            - self::ECC_CODEWORDS_PER_BLOCK[$eccLevel][$version]
            * self::NUM_ERROR_CORRECTION_BLOCKS[$eccLevel][$version];
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunctionModule(6, $i, $i % 2 === 0);
            $this->setFunctionModule($i, 6, $i % 2 === 0);
        }

        $this->drawFinderPattern(3, 3);
        $this->drawFinderPattern($this->size - 4, 3);
        $this->drawFinderPattern(3, $this->size - 4);

        $alignPos = $this->getAlignmentPatternPositions();
        $numAlign = count($alignPos);
        for ($i = 0; $i < $numAlign; $i++) {
            for ($j = 0; $j < $numAlign; $j++) {
                if (!(($i === 0 && $j === 0) || ($i === 0 && $j === $numAlign - 1) || ($i === $numAlign - 1 && $j === 0))) {
                    $this->drawAlignmentPattern($alignPos[$i], $alignPos[$j]);
                }
            }
        }

        $this->drawFormatBits(0);
        $this->drawVersion();
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (self::ECC_FORMAT_BITS[$this->eccLevel] << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        for ($i = 0; $i <= 5; $i++) {
            $this->setFunctionModule(8, $i, self::getBit($bits, $i));
        }
        $this->setFunctionModule(8, 7, self::getBit($bits, 6));
        $this->setFunctionModule(8, 8, self::getBit($bits, 7));
        $this->setFunctionModule(7, 8, self::getBit($bits, 8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunctionModule(14 - $i, 8, self::getBit($bits, $i));
        }

        for ($i = 0; $i < 8; $i++) {
            $this->setFunctionModule($this->size - 1 - $i, 8, self::getBit($bits, $i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunctionModule(8, $this->size - 15 + $i, self::getBit($bits, $i));
        }
        $this->setFunctionModule(8, $this->size - 8, true);
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }

        $rem = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($this->version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $color = self::getBit($bits, $i);
            $a = $this->size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            $this->setFunctionModule($a, $b, $color);
            $this->setFunctionModule($b, $a, $color);
        }
    }

    private function drawFinderPattern(int $x, int $y): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $xx = $x + $dx;
                $yy = $y + $dy;
                if ($xx >= 0 && $xx < $this->size && $yy >= 0 && $yy < $this->size) {
                    $this->setFunctionModule($xx, $yy, $dist !== 2 && $dist !== 4);
                }
            }
        }
    }

    private function drawAlignmentPattern(int $x, int $y): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->setFunctionModule($x + $dx, $y + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    private function setFunctionModule(int $x, int $y, bool $isDark): void
    {
        $this->modules[$y][$x] = $isDark;
        $this->isFunction[$y][$x] = true;
    }

    /**
     * @return array<int, int>
     */
    private function getAlignmentPatternPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $numAlign = intdiv($this->version, 7) + 2;
        $step = intdiv($this->version * 8 + $numAlign * 3 + 5, $numAlign * 4 - 4) * 2;
        $result = [6];
        for ($pos = $this->size - 7; count($result) < $numAlign; $pos -= $step) {
            array_splice($result, 1, 0, [$pos]);
        }
        return $result;
    }

    /**
     * @param array<int, int> $data
     * @return array<int, int>
     */
    private function addEccAndInterleave(array $data): array
    {
        $ver = $this->version;
        $ecl = $this->eccLevel;
        $numBlocks = self::NUM_ERROR_CORRECTION_BLOCKS[$ecl][$ver];
        $blockEccLen = self::ECC_CODEWORDS_PER_BLOCK[$ecl][$ver];
        $rawCodewords = intdiv(self::getNumRawDataModules($ver), 8);
        $numShortBlocks = $numBlocks - ($rawCodewords % $numBlocks);
        $shortBlockLen = intdiv($rawCodewords, $numBlocks);

        $blocks = [];
        $rsDiv = self::reedSolomonComputeDivisor($blockEccLen);
        $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $datLen = $shortBlockLen - $blockEccLen + ($i < $numShortBlocks ? 0 : 1);
            $dat = array_slice($data, $k, $datLen);
            $k += $datLen;
            $ecc = self::reedSolomonComputeRemainder($dat, $rsDiv);
            if ($i < $numShortBlocks) {
                $dat[] = 0;
            }
            $blocks[] = array_merge($dat, $ecc);
        }

        $result = [];
        $blockTotalLen = count($blocks[0]);
        for ($i = 0; $i < $blockTotalLen; $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== ($shortBlockLen - $blockEccLen) || $j >= $numShortBlocks) {
                    $result[] = $block[$i];
                }
            }
        }
        return $result;
    }

    /**
     * @param array<int, int> $data
     */
    private function drawCodewords(array $data): void
    {
        $i = 0;
        $totalBits = count($data) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? ($this->size - 1 - $vert) : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $totalBits) {
                        $this->modules[$y][$x] = self::getBit($data[$i >> 3], 7 - ($i & 7));
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($x + $y) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($x + $y) % 3) === 0,
                    4 => ((intdiv($x, 3) + intdiv($y, 2)) % 2) === 0,
                    5 => ((($x * $y) % 2) + (($x * $y) % 3)) === 0,
                    6 => (((($x * $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    7 => (((($x + $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    private function getPenaltyScore(): int
    {
        $result = 0;

        // Adjacent modules in row having same color, and finder-like patterns
        for ($y = 0; $y < $this->size; $y++) {
            $runColor = false;
            $runX = 0;
            $runHistory = [0, 0, 0, 0, 0, 0, 0];
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->modules[$y][$x] === $runColor) {
                    $runX++;
                    if ($runX === 5) {
                        $result += self::PENALTY_N1;
                    } elseif ($runX > 5) {
                        $result++;
                    }
                } else {
                    $this->finderPenaltyAddHistory($runX, $runHistory);
                    if (!$runColor) {
                        $result += $this->finderPenaltyCountPatterns($runHistory) * self::PENALTY_N3;
                    }
                    $runColor = $this->modules[$y][$x];
                    $runX = 1;
                }
            }
            $result += $this->finderPenaltyTerminateAndCount($runColor, $runX, $runHistory) * self::PENALTY_N3;
        }

        // Adjacent modules in column having same color, and finder-like patterns
        for ($x = 0; $x < $this->size; $x++) {
            $runColor = false;
            $runY = 0;
            $runHistory = [0, 0, 0, 0, 0, 0, 0];
            for ($y = 0; $y < $this->size; $y++) {
                if ($this->modules[$y][$x] === $runColor) {
                    $runY++;
                    if ($runY === 5) {
                        $result += self::PENALTY_N1;
                    } elseif ($runY > 5) {
                        $result++;
                    }
                } else {
                    $this->finderPenaltyAddHistory($runY, $runHistory);
                    if (!$runColor) {
                        $result += $this->finderPenaltyCountPatterns($runHistory) * self::PENALTY_N3;
                    }
                    $runColor = $this->modules[$y][$x];
                    $runY = 1;
                }
            }
            $result += $this->finderPenaltyTerminateAndCount($runColor, $runY, $runHistory) * self::PENALTY_N3;
        }

        // 2x2 blocks of same color
        for ($y = 0; $y < $this->size - 1; $y++) {
            for ($x = 0; $x < $this->size - 1; $x++) {
                $color = $this->modules[$y][$x];
                if (
                    $color === $this->modules[$y][$x + 1]
                    && $color === $this->modules[$y + 1][$x]
                    && $color === $this->modules[$y + 1][$x + 1]
                ) {
                    $result += self::PENALTY_N2;
                }
            }
        }

        // Balance of dark and light modules
        $dark = 0;
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->modules[$y][$x]) {
                    $dark++;
                }
            }
        }
        $total = $this->size * $this->size;
        $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;
        $result += $k * self::PENALTY_N4;

        return $result;
    }

    /**
     * @param array<int, int> $runHistory
     */
    private function finderPenaltyCountPatterns(array $runHistory): int
    {
        $n = $runHistory[1];
        $core = $n > 0
            && $runHistory[2] === $n
            && $runHistory[3] === $n * 3
            && $runHistory[4] === $n
            && $runHistory[5] === $n;
        return (($core && $runHistory[0] >= $n * 4 && $runHistory[6] >= $n) ? 1 : 0)
            + (($core && $runHistory[6] >= $n * 4 && $runHistory[0] >= $n) ? 1 : 0);
    }

    /**
     * @param array<int, int> $runHistory
     */
    private function finderPenaltyTerminateAndCount(bool $currentRunColor, int $currentRunLength, array &$runHistory): int
    {
        if ($currentRunColor) {
            $this->finderPenaltyAddHistory($currentRunLength, $runHistory);
            $currentRunLength = 0;
        }
        $currentRunLength += $this->size;
        $this->finderPenaltyAddHistory($currentRunLength, $runHistory);
        return $this->finderPenaltyCountPatterns($runHistory);
    }

    /**
     * @param array<int, int> $runHistory
     */
    private function finderPenaltyAddHistory(int $currentRunLength, array &$runHistory): void
    {
        if ($runHistory[0] === 0) {
            $currentRunLength += $this->size;
        }
        array_pop($runHistory);
        array_unshift($runHistory, $currentRunLength);
    }

    /**
     * @return array<int, int>
     */
    private static function reedSolomonComputeDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;

        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::reedSolomonMultiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::reedSolomonMultiply($root, 0x02);
        }
        return $result;
    }

    /**
     * @param array<int, int> $data
     * @param array<int, int> $divisor
     * @return array<int, int>
     */
    private static function reedSolomonComputeRemainder(array $data, array $divisor): array
    {
        $deg = count($divisor);
        $result = array_fill(0, $deg, 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            for ($i = 0; $i < $deg; $i++) {
                $result[$i] ^= self::reedSolomonMultiply($divisor[$i], $factor);
            }
        }
        return $result;
    }

    private static function reedSolomonMultiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }
}
