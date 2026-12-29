<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11Setup
{
    private const FIXED_SIZE = 32;
    private const PIXMAP_FORMAT_SIZE = 8;

    public readonly int $resourceBase;
    public readonly int $minKeycode;
    public readonly int $maxKeycode;
    public readonly int $rootWindow;
    public readonly int $rootDepth;

    public function __construct(string $data)
    {
        $this->resourceBase = unpack('V', $data, 4)[1];
        $this->minKeycode = ord($data[26]);
        $this->maxKeycode = ord($data[27]);
        $vendorLength = unpack('v', $data, 16)[1];
        $formatCount = ord($data[21]);
        $screen = self::FIXED_SIZE + ($vendorLength + 3 & ~3) + self::PIXMAP_FORMAT_SIZE * $formatCount;
        $this->rootWindow = unpack('V', $data, $screen)[1];
        $this->rootDepth = ord($data[$screen + 38]);
    }
}
