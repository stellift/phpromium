<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;
use Phpromium\Graphics\RoundedRectangle;

final class CornerRadii
{
    private const PROPERTIES = ['border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius'];
    private const ZERO_VALUES = ['0', '0px', '0%', ''];

    /** @param list<array{string,string}> $corners */
    private function __construct(private readonly array $corners, private readonly float $fontSize) {}

    /** @param array<string,mixed> $style */
    public static function fromStyle(array $style): ?self
    {
        $corners = [];
        $isRounded = false;
        foreach (self::PROPERTIES as $property) {
            $value = $style[$property] ?? '0';
            $isRounded = $isRounded || !in_array($value, self::ZERO_VALUES, true);
            $parts = Splitter::split(str_replace('/', ' ', $value), ' ');
            $corners[] = [$parts[0] ?? '0', $parts[1] ?? $parts[0] ?? '0'];
        }

        return $isRounded ? new self($corners, $style['font-size']) : null;
    }

    /** @param array<string,mixed> $style */
    public static function outline(array $style, float $left, float $top, float $width, float $height): RoundedRectangle
    {
        return self::fromStyle($style)?->shape($left, $top, $width, $height) ?? new RoundedRectangle($left, $top, $left + $width, $top + $height);
    }

    public function shape(float $left, float $top, float $width, float $height): RoundedRectangle
    {
        $radii = array_map(fn(array $corner) => [
            max(0.0, Length::resolve($corner[0], $this->fontSize, $width) ?? 0.0),
            max(0.0, Length::resolve($corner[1], $this->fontSize, $height) ?? 0.0),
        ], $this->corners);

        return RoundedRectangle::fitted($left, $top, $left + $width, $top + $height, $radii);
    }
}
