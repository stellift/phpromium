<?php

declare(strict_types=1);

namespace Phpromium\Platform;

interface Display
{
    public int $width { get; }
    public int $height { get; }

    public function setTitle(string $title): void;

    /** @param list<string> $rows pixels of an area of the window, all rows of the same width */
    public function present(array $rows, int $left, int $top): void;

    public function setCursor(Cursor $cursor): void;

    public function requestClipboard(): void;

    public function offerClipboard(string $text): void;

    public function close(): void;

    /** @return list<string|int|bool>|null */
    public function nextEvent(float $wait): ?array;
}
