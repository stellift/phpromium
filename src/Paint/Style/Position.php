<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;

final class Position
{
    private const HORIZONTAL = ['left', 'right'];
    private const VERTICAL = ['top', 'bottom'];
    private const KEYWORDS = ['left' => '0%', 'top' => '0%', 'center' => '50%', 'right' => '100%', 'bottom' => '100%'];
    private const FAR_EDGES = ['right', 'bottom'];

    /**
     * @param array{string,bool} $horizontal
     * @param array{string,bool} $vertical
     */
    private function __construct(private readonly array $horizontal, private readonly array $vertical) {}

    public static function parse(string $value): self
    {
        $parts = Splitter::split(strtolower($value), ' ');
        if (count($parts) > 2) {
            return self::parseEdgeOffsets($parts);
        }
        $first = $parts[0] ?? '0%';
        $second = $parts[1] ?? 'center';
        if (in_array($first, self::VERTICAL, true) || in_array($second, self::HORIZONTAL, true)) {
            [$first, $second] = [$second, $first];
        }

        return new self([self::KEYWORDS[$first] ?? $first, false], [self::KEYWORDS[$second] ?? $second, false]);
    }

    /** @param list<string> $parts */
    private static function parseEdgeOffsets(array $parts): self
    {
        $axes = [['50%', false], ['50%', false]];
        foreach ($parts as $index => $part) {
            if ($part === 'center' || !isset(self::KEYWORDS[$part])) {
                continue;
            }
            $offset = $parts[$index + 1] ?? '0px';
            $axes[in_array($part, self::HORIZONTAL, true) ? 0 : 1] = [
                isset(self::KEYWORDS[$offset]) ? '0px' : $offset,
                in_array($part, self::FAR_EDGES, true),
            ];
        }

        return new self(...$axes);
    }

    /** @return array{float,float} */
    public function resolve(float $freeWidth, float $freeHeight, float $fontSize): array
    {
        return [self::resolveAxis($this->horizontal, $freeWidth, $fontSize), self::resolveAxis($this->vertical, $freeHeight, $fontSize)];
    }

    /** @param array{string,bool} $axis */
    private static function resolveAxis(array $axis, float $free, float $fontSize): float
    {
        $offset = Length::resolve($axis[0], $fontSize, $free) ?? 0.0;

        return $axis[1] ? $free - $offset : $offset;
    }
}
