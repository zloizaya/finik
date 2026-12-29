<?php

declare(strict_types=1);

namespace App\Module\Pdf\Infrastructure\Qr;

use RuntimeException;

use function array_fill;
use function array_merge;
use function array_slice;
use function array_values;
use function base64_encode;
use function count;
use function crc32;
use function gzcompress;
use function implode;
use function intdiv;
use function pack;
use function strlen;
use function unpack;

/**
 * Минимальный генератор QR-кодов (byte mode, ECC M) для реквизитов в бланках.
 *
 * Реализация не тянет внешних зависимостей: кодирование байтов, разбиение на
 * блоки Reed–Solomon, маскирование и PNG data URI строятся на чистом PHP и zlib.
 * Поддерживаются версии 1–40; для счетов достаточно 10–25.
 */
final class QrCodeGenerator
{
    /** ECC M (в QR format bits = 00). */
    private const ECC_M = 0;

    /** Таблица RS-блоков для ECC M: [count, total, data, ...]. */
    private const RS_BLOCKS_M = [
        [1, 26, 16], [1, 44, 28], [1, 70, 44], [2, 50, 32], [2, 67, 43],
        [4, 43, 27], [4, 49, 31], [2, 60, 38, 2, 61, 39], [3, 58, 36, 2, 59, 37],
        [4, 69, 43, 1, 70, 44], [1, 80, 50, 4, 81, 51], [6, 58, 36, 2, 59, 37],
        [8, 59, 37, 1, 60, 38], [4, 64, 40, 5, 65, 41], [5, 65, 41, 5, 66, 42],
        [7, 73, 45, 3, 74, 46], [10, 74, 46, 1, 75, 47], [9, 69, 43, 4, 70, 44],
        [3, 70, 44, 11, 71, 45], [3, 67, 41, 13, 68, 42], [17, 68, 42],
        [17, 74, 46], [4, 75, 47, 14, 76, 48], [6, 73, 45, 14, 74, 46],
        [8, 75, 47, 13, 76, 48], [19, 74, 46, 4, 75, 47], [22, 73, 45, 3, 74, 46],
        [3, 73, 45, 23, 74, 46], [21, 73, 45, 7, 74, 46], [19, 75, 47, 10, 76, 48],
        [2, 74, 46, 29, 75, 47], [10, 74, 46, 23, 75, 47], [14, 74, 46, 21, 75, 47],
        [14, 74, 46, 23, 75, 47], [12, 75, 47, 26, 76, 48], [6, 75, 47, 34, 76, 48],
        [29, 74, 46, 14, 75, 47], [13, 74, 46, 32, 75, 47], [40, 75, 47, 7, 76, 48],
        [18, 75, 47, 31, 76, 48],
    ];

    /** Координаты выравнивающих паттернов по версиям 1–40. */
    private const ALIGNMENT_PATTERNS = [
        [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42],
        [6, 26, 46], [6, 28, 50], [6, 30, 54], [6, 32, 58], [6, 34, 62], [6, 26, 46, 66],
        [6, 26, 48, 70], [6, 26, 50, 74], [6, 30, 54, 78], [6, 30, 56, 82], [6, 30, 58, 86],
        [6, 34, 62, 90], [6, 28, 50, 72, 94], [6, 26, 50, 74, 98], [6, 30, 54, 78, 102],
        [6, 28, 54, 80, 106], [6, 32, 58, 84, 110], [6, 30, 58, 86, 114], [6, 34, 62, 90, 118],
        [6, 26, 50, 74, 98, 122], [6, 30, 54, 78, 102, 126], [6, 26, 52, 78, 104, 130],
        [6, 30, 56, 82, 108, 134], [6, 34, 60, 86, 112, 138], [6, 30, 58, 86, 114, 142],
        [6, 34, 62, 90, 118, 146], [6, 30, 54, 78, 102, 126, 150], [6, 24, 50, 76, 102, 128, 154],
        [6, 28, 54, 80, 106, 132, 158], [6, 32, 58, 84, 110, 136, 162], [6, 26, 54, 82, 110, 138, 166],
        [6, 30, 58, 86, 114, 142, 170],
    ];

    /** @var list<int> */
    private array $expTable;

    /** @var list<int> */
    private array $logTable;

    public function __construct()
    {
        $this->expTable = array_fill(0, 256, 0);
        $this->logTable = array_fill(0, 256, 0);

        for ($i = 0; $i < 8; ++$i) {
            $this->expTable[$i] = 1 << $i;
        }
        for ($i = 8; $i < 256; ++$i) {
            $this->expTable[$i] = $this->expTable[$i - 4]
                ^ $this->expTable[$i - 5]
                ^ $this->expTable[$i - 6]
                ^ $this->expTable[$i - 8];
        }
        for ($i = 0; $i < 255; ++$i) {
            $this->logTable[$this->expTable[$i]] = $i;
        }
    }

    /**
     * Возвращает матрицу модулей (true = тёмный) без quiet zone.
     *
     * @return list<list<bool>>
     */
    public function matrix(string $content, ?int $forcedMask = null): array
    {
        $bytes = array_values(unpack('C*', $content));
        $version = $this->chooseVersion($bytes);
        $data = $this->encodeData($bytes, $version);

        if ($forcedMask !== null) {
            return $this->buildMatrix($data, $version, $forcedMask % 8, false);
        }

        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; ++$mask) {
            $candidate = $this->buildMatrix($data, $version, $mask, true);
            $penalty = $this->penalty($candidate);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
            }
        }

        return $this->buildMatrix($data, $version, $bestMask, false);
    }

    public function pngDataUri(string $content, int $moduleSize = 4, int $quietZone = 4): string
    {
        $matrix = $this->matrix($content);
        $modules = count($matrix);
        $width = ($modules + $quietZone * 2) * $moduleSize;

        $rows = [];
        for ($y = 0; $y < $width; ++$y) {
            $moduleRow = intdiv($y, $moduleSize) - $quietZone;
            $row = "\x00";
            for ($x = 0; $x < $width; ++$x) {
                $moduleCol = intdiv($x, $moduleSize) - $quietZone;
                $dark = $moduleRow >= 0
                    && $moduleRow < $modules
                    && $moduleCol >= 0
                    && $moduleCol < $modules
                    && $matrix[$moduleRow][$moduleCol];
                $row .= $dark ? "\x00" : "\xff";
            }
            $rows[] = $row;
        }

        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        };

        $png = "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $width, $width, 8, 0, 0, 0, 0))
            . $chunk('IDAT', gzcompress(implode('', $rows), 9))
            . $chunk('IEND', '');

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * @param list<int> $bytes
     */
    private function chooseVersion(array $bytes): int
    {
        $length = count($bytes);

        for ($version = 1; $version <= 40; ++$version) {
            $lengthBits = $version < 10 ? 8 : 16;
            if ($version < 10 && $length > 255) {
                continue;
            }
            $neededBits = 4 + $lengthBits + $length * 8;
            $capacity = $this->dataCodewordCount($version) * 8;
            if ($neededBits <= $capacity) {
                return $version;
            }
        }

        throw new RuntimeException('QR content is too long.');
    }

    private function dataCodewordCount(int $version): int
    {
        $row = self::RS_BLOCKS_M[$version - 1];
        $total = 0;

        for ($i = 0; $i < count($row); $i += 3) {
            $total += $row[$i] * $row[$i + 2];
        }

        return $total;
    }

    /**
     * @param list<int> $bytes
     * @return list<int> итоговые кодовые слова (данные + EC, перемешанные)
     */
    private function encodeData(array $bytes, int $version): array
    {
        $capacity = $this->dataCodewordCount($version);
        $bits = [];

        $this->putBits($bits, 0b0100, 4); // byte mode
        $this->putBits($bits, count($bytes), $version < 10 ? 8 : 16);
        foreach ($bytes as $byte) {
            $this->putBits($bits, $byte, 8);
        }

        $bitLimit = $capacity * 8;
        $terminator = min(4, $bitLimit - count($bits));
        for ($i = 0; $i < $terminator; ++$i) {
            $bits[] = 0;
        }
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $codewords = [];
        for ($i = 0, $n = count($bits); $i < $n; $i += 8) {
            $value = 0;
            for ($j = 0; $j < 8; ++$j) {
                $value = ($value << 1) | $bits[$i + $j];
            }
            $codewords[] = $value;
        }
        $pad = 0xEC;
        while (count($codewords) < $capacity) {
            $codewords[] = $pad;
            $pad = $pad === 0xEC ? 0x11 : 0xEC;
        }

        $row = self::RS_BLOCKS_M[$version - 1];
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        for ($i = 0; $i < count($row); $i += 3) {
            $blockCount = $row[$i];
            $totalCount = $row[$i + 1];
            $dataCount = $row[$i + 2];
            $ecCount = $totalCount - $dataCount;
            for ($b = 0; $b < $blockCount; ++$b) {
                $blockData = array_slice($codewords, $offset, $dataCount);
                $offset += $dataCount;
                $dataBlocks[] = $blockData;
                $ecBlocks[] = $this->reedSolomon($blockData, $ecCount);
            }
        }

        $result = [];
        $maxData = 0;
        $maxEc = 0;
        foreach ($dataBlocks as $block) {
            $maxData = max($maxData, count($block));
        }
        foreach ($ecBlocks as $block) {
            $maxEc = max($maxEc, count($block));
        }
        for ($i = 0; $i < $maxData; ++$i) {
            foreach ($dataBlocks as $block) {
                if ($i < count($block)) {
                    $result[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $maxEc; ++$i) {
            foreach ($ecBlocks as $block) {
                if ($i < count($block)) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    /**
     * @param list<int> $bits
     */
    private function putBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; --$i) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * @param list<int> $data
     * @return list<int>
     */
    private function reedSolomon(array $data, int $ecCount): array
    {
        $generator = [1];
        for ($i = 0; $i < $ecCount; ++$i) {
            $next = array_fill(0, count($generator) + 1, 0);
            $factor = $this->gexp($i);
            for ($j = 0, $n = count($generator); $j < $n; ++$j) {
                $next[$j] ^= $generator[$j];
                $next[$j + 1] ^= $this->gmul($generator[$j], $factor);
            }
            $generator = $next;
        }

        $raw = array_merge($data, array_fill(0, $ecCount, 0));
        for ($i = 0, $n = count($data); $i < $n; ++$i) {
            $coef = $raw[$i];
            if ($coef === 0) {
                continue;
            }
            for ($j = 0, $m = count($generator); $j < $m; ++$j) {
                $raw[$i + $j] ^= $this->gmul($generator[$j], $coef);
            }
        }

        return array_slice($raw, count($data), $ecCount);
    }

    private function gexp(int $n): int
    {
        return $this->expTable[$n % 255];
    }

    private function gmul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return $this->expTable[($this->logTable[$a] + $this->logTable[$b]) % 255];
    }

    /**
     * @param list<int> $codewords
     * @return list<list<bool>>
     */
    private function buildMatrix(array $codewords, int $version, int $mask, bool $testTypeInfo): array
    {
        $size = $version * 4 + 17;
        /** @var list<list<bool|null>> $modules */
        $modules = array_fill(0, $size, array_fill(0, $size, null));

        $this->placeFinder($modules, $size, 0, 0);
        $this->placeFinder($modules, $size, $size - 7, 0);
        $this->placeFinder($modules, $size, 0, $size - 7);
        $this->placeAlignment($modules, $size, $version);
        $this->placeTiming($modules, $size);
        $this->placeTypeInfo($modules, $size, $mask, $testTypeInfo);
        if ($version >= 7) {
            $this->placeVersionInfo($modules, $size, $version);
        }

        $inc = -1;
        $row = $size - 1;
        $bitIndex = 7;
        $byteIndex = 0;
        $dataLength = count($codewords);

        for ($col = $size - 1; $col > 0; $col -= 2) {
            $effectiveCol = $col <= 6 ? $col - 1 : $col;
            $columns = [$effectiveCol, $effectiveCol - 1];

            while (true) {
                foreach ($columns as $c) {
                    if ($modules[$row][$c] !== null) {
                        continue;
                    }
                    $dark = false;
                    if ($byteIndex < $dataLength) {
                        $dark = (($codewords[$byteIndex] >> $bitIndex) & 1) === 1;
                    }
                    if ($this->mask($mask, $row, $c)) {
                        $dark = !$dark;
                    }
                    $modules[$row][$c] = $dark;
                    --$bitIndex;
                    if ($bitIndex === -1) {
                        ++$byteIndex;
                        $bitIndex = 7;
                    }
                }

                $row += $inc;
                if ($row < 0 || $row >= $size) {
                    $row -= $inc;
                    $inc = -$inc;
                    break;
                }
            }
        }

        $result = [];
        foreach ($modules as $moduleRow) {
            $resultRow = [];
            foreach ($moduleRow as $value) {
                $resultRow[] = $value === true;
            }
            $result[] = $resultRow;
        }

        return $result;
    }

    /**
     * @param array<int, array<int, bool|null>> $modules
     */
    private function placeFinder(array &$modules, int $size, int $row, int $col): void
    {
        for ($r = -1; $r <= 7; ++$r) {
            for ($c = -1; $c <= 7; ++$c) {
                $rr = $row + $r;
                $cc = $col + $c;
                if ($rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size) {
                    continue;
                }
                $dark = ($r >= 0 && $r <= 6 && ($c === 0 || $c === 6))
                    || ($c >= 0 && $c <= 6 && ($r === 0 || $r === 6))
                    || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4);
                $modules[$rr][$cc] = $dark;
            }
        }
    }

    /**
     * @param array<int, array<int, bool|null>> $modules
     */
    private function placeAlignment(array &$modules, int $size, int $version): void
    {
        $positions = self::ALIGNMENT_PATTERNS[$version - 1];
        foreach ($positions as $row) {
            foreach ($positions as $col) {
                if ($modules[$row][$col] !== null) {
                    continue;
                }
                for ($r = -2; $r <= 2; ++$r) {
                    for ($c = -2; $c <= 2; ++$c) {
                        $dark = $r === -2 || $r === 2 || $c === -2 || $c === 2 || ($r === 0 && $c === 0);
                        $modules[$row + $r][$col + $c] = $dark;
                    }
                }
            }
        }
    }

    /**
     * @param array<int, array<int, bool|null>> $modules
     */
    private function placeTiming(array &$modules, int $size): void
    {
        for ($r = 8; $r < $size - 8; ++$r) {
            if ($modules[$r][6] === null) {
                $modules[$r][6] = $r % 2 === 0;
            }
        }
        for ($c = 8; $c < $size - 8; ++$c) {
            if ($modules[6][$c] === null) {
                $modules[6][$c] = $c % 2 === 0;
            }
        }
    }

    /**
     * @param array<int, array<int, bool|null>> $modules
     */
    private function placeTypeInfo(array &$modules, int $size, int $mask, bool $test): void
    {
        $data = (self::ECC_M << 3) | $mask;
        $bits = $this->bchTypeInfo($data);

        for ($i = 0; $i < 15; ++$i) {
            $mod = !$test && (($bits >> $i) & 1) === 1;
            if ($i < 6) {
                $modules[$i][8] = $mod;
            } elseif ($i < 8) {
                $modules[$i + 1][8] = $mod;
            } else {
                $modules[$size - 15 + $i][8] = $mod;
            }
        }

        for ($i = 0; $i < 15; ++$i) {
            $mod = !$test && (($bits >> $i) & 1) === 1;
            if ($i < 8) {
                $modules[8][$size - $i - 1] = $mod;
            } elseif ($i < 9) {
                $modules[8][15 - $i] = $mod;
            } else {
                $modules[8][15 - $i - 1] = $mod;
            }
        }

        $modules[$size - 8][8] = !$test;
    }

    /**
     * @param array<int, array<int, bool|null>> $modules
     */
    private function placeVersionInfo(array &$modules, int $size, int $version): void
    {
        $bits = $this->bchTypeNumber($version);
        for ($i = 0; $i < 18; ++$i) {
            $mod = (($bits >> $i) & 1) === 1;
            $modules[intdiv($i, 3)][$i % 3 + $size - 11] = $mod;
            $modules[$i % 3 + $size - 11][intdiv($i, 3)] = $mod;
        }
    }

    private function bchTypeInfo(int $data): int
    {
        $d = $data << 10;
        while ($this->bchDigit($d) - $this->bchDigit(0x537) >= 0) {
            $d ^= 0x537 << ($this->bchDigit($d) - $this->bchDigit(0x537));
        }

        return (($data << 10) | $d) ^ 0x5412;
    }

    private function bchTypeNumber(int $data): int
    {
        $d = $data << 12;
        while ($this->bchDigit($d) - $this->bchDigit(0x1F25) >= 0) {
            $d ^= 0x1F25 << ($this->bchDigit($d) - $this->bchDigit(0x1F25));
        }

        return ($data << 12) | $d;
    }

    private function bchDigit(int $data): int
    {
        $digit = 0;
        while ($data !== 0) {
            ++$digit;
            $data >>= 1;
        }

        return $digit;
    }

    private function mask(int $pattern, int $i, int $j): bool
    {
        return match ($pattern) {
            0 => ($i + $j) % 2 === 0,
            1 => $i % 2 === 0,
            2 => $j % 3 === 0,
            3 => ($i + $j) % 3 === 0,
            4 => (intdiv($i, 2) + intdiv($j, 3)) % 2 === 0,
            5 => (($i * $j) % 2 + ($i * $j) % 3) === 0,
            6 => ((($i * $j) % 2 + ($i * $j) % 3) % 2) === 0,
            default => ((($i * $j) % 3 + ($i + $j) % 2) % 2) === 0,
        };
    }

    /**
     * Штрафы за маску (правила 1–4 ISO/IEC 18004), выбор лучшей маски.
     *
     * @param list<list<bool>> $modules
     */
    private function penalty(array $modules): int
    {
        $size = count($modules);
        $penalty = 0;
        $dark = 0;

        for ($r = 0; $r < $size; ++$r) {
            $runLength = 1;
            for ($c = 1; $c <= $size; ++$c) {
                if ($c < $size && $modules[$r][$c] === $modules[$r][$c - 1]) {
                    ++$runLength;
                } else {
                    if ($runLength >= 5) {
                        $penalty += $runLength - 2;
                    }
                    $runLength = 1;
                }
            }
            for ($c = 0; $c < $size; ++$c) {
                if ($modules[$r][$c]) {
                    ++$dark;
                }
            }
        }

        for ($c = 0; $c < $size; ++$c) {
            $runLength = 1;
            for ($r = 1; $r <= $size; ++$r) {
                if ($r < $size && $modules[$r][$c] === $modules[$r - 1][$c]) {
                    ++$runLength;
                } else {
                    if ($runLength >= 5) {
                        $penalty += $runLength - 2;
                    }
                    $runLength = 1;
                }
            }
        }

        for ($r = 0; $r < $size - 1; ++$r) {
            for ($c = 0; $c < $size - 1; ++$c) {
                $v = $modules[$r][$c];
                if ($v === $modules[$r][$c + 1] && $v === $modules[$r + 1][$c] && $v === $modules[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        for ($r = 0; $r < $size; ++$r) {
            for ($c = 0; $c <= $size - 11; ++$c) {
                if ($this->finderLike($modules, $r, $c, true)) {
                    $penalty += 40;
                }
            }
        }
        for ($c = 0; $c < $size; ++$c) {
            for ($r = 0; $r <= $size - 11; ++$r) {
                if ($this->finderLike($modules, $r, $c, false)) {
                    $penalty += 40;
                }
            }
        }

        $percent = $dark / ($size * $size);
        $penalty += (int) (abs($percent * 100 - 50) / 5) * 10;

        return $penalty;
    }

    /**
     * @param list<list<bool>> $modules
     */
    private function finderLike(array $modules, int $row, int $col, bool $horizontal): bool
    {
        $pattern1 = [true, false, true, true, true, false, true, false, false, false, false];
        $pattern2 = [false, false, false, false, true, false, true, true, true, false, true];

        $match1 = true;
        $match2 = true;
        for ($i = 0; $i < 11; ++$i) {
            $value = $horizontal ? $modules[$row][$col + $i] : $modules[$row + $i][$col];
            if ($value !== $pattern1[$i]) {
                $match1 = false;
            }
            if ($value !== $pattern2[$i]) {
                $match2 = false;
            }
        }

        return $match1 || $match2;
    }
}
