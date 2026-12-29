<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Gif;

final class LzwDecoder
{
    private const MAX_CODE_SIZE = 12;

    public static function decode(string $data, int $minimumCodeSize, int $expectedLength): string
    {
        $clear = 1 << $minimumCodeSize;
        $end = $clear + 1;
        $initial = [...array_map(chr(...), range(0, $clear - 1)), '', ''];
        $dictionary = $initial;
        $codeSize = $minimumCodeSize + 1;
        $previous = '';
        $buffer = $available = $produced = 0;
        $output = [];
        foreach (unpack('C*', $data) as $byte) {
            $buffer |= $byte << $available;
            $available += 8;
            while ($available >= $codeSize) {
                $code = $buffer & (1 << $codeSize) - 1;
                $buffer >>= $codeSize;
                $available -= $codeSize;
                if ($code === $clear) {
                    $dictionary = $initial;
                    $codeSize = $minimumCodeSize + 1;
                    $previous = '';
                    continue;
                }
                $size = count($dictionary);
                if ($code === $end || $code > $size || ($code === $size && $previous === '') || $produced >= $expectedLength) {
                    break 2;
                }
                $sequence = $code === $size ? $previous . $previous[0] : $dictionary[$code];
                $output[] = $sequence;
                $produced += strlen($sequence);
                if ($previous !== '' && $size < 1 << self::MAX_CODE_SIZE) {
                    $dictionary[] = $previous . $sequence[0];
                    if ($size + 1 === 1 << $codeSize && $codeSize < self::MAX_CODE_SIZE) {
                        $codeSize++;
                    }
                }
                $previous = $sequence;
            }
        }

        return substr(implode('', $output), 0, $expectedLength);
    }
}
