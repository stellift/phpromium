<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;

final class LineClamp
{
    private function __construct(private int $remaining) {}

    public static function of(Box $box): ?self
    {
        $lines = $box->isAnonymous || $box->isText ? 0 : (int) ($box->style['-webkit-line-clamp'] ?? $box->style['line-clamp'] ?? 0);

        return $lines > 0 && $box->clips() ? new self($lines) : null;
    }

    public function consumeLine(): void
    {
        $this->remaining--;
    }

    public function isLastLine(): bool
    {
        return $this->remaining === 1;
    }

    public function isExhausted(): bool
    {
        return $this->remaining <= 0;
    }
}
