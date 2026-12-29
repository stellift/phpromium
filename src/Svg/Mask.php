<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Graphics\Canvas;

final class Mask implements Coverage
{
    private const BLACK = [0, 0, 0, 1.0];

    /** @param list<Shape> $shapes */
    public function __construct(private readonly array $shapes) {}

    public function render(int $left, int $top, int $width, int $height): array
    {
        $canvas = new Canvas($width, $height);
        $canvas->fillRect(0, 0, $width, $height, self::BLACK);
        foreach ($this->shapes as $shape) {
            Layer::render($shape)->paint($canvas, -$left, -$top);
        }

        return array_map(self::toLuminance(...), $canvas->rows);
    }

    private static function toLuminance(string $row): string
    {
        for ($offset = 0, $length = strlen($row); $offset < $length; $offset += 4) {
            $luminance = 0.0722 * ord($row[$offset]) + 0.7152 * ord($row[$offset + 1]) + 0.2126 * ord($row[$offset + 2]);
            $row[$offset] = chr((int) round($luminance));
        }

        return $row;
    }
}
