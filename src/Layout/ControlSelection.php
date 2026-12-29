<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Dom\TextCaret;
use Phpromium\Graphics\Font;

final readonly class ControlSelection
{
    private function __construct(private int $start, private int $end) {}

    public static function of(Node $field): self
    {
        $range = TextCaret::range($field);
        if (FormControl::type($field) === 'password') {
            $value = FormControl::value($field);
            $range = array_map(static fn(int $offset) => count(Font::chars(substr($value, 0, $offset))), $range);
        }

        return new self(...$range);
    }

    public function isEmpty(): bool
    {
        return $this->start === $this->end;
    }

    /** @return ?array{float,float} left edge and width inside the visible text, which starts at the given offset */
    public function span(string $visible, int $offset, Font $font, float $size): ?array
    {
        $length = strlen($visible);
        $start = max(0, min($this->start - $offset, $length));
        $end = max(0, min($this->end - $offset, $length));
        $left = $font->width(substr($visible, 0, $start), $size);

        return $start === $end ? null : [$left, $font->width(substr($visible, 0, $end), $size) - $left];
    }
}
