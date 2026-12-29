<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11Setup
{
    private const FIXED_SIZE = 32;
    private const PIXMAP_FORMAT_SIZE = 8;
    private const SCREEN_SIZE = 40;
    private const DEPTH_SIZE = 8;
    private const VISUAL_SIZE = 24;
    private const TRUE_COLOR = 4;
    private const RED_MASK = 0xff0000;
    public const ALPHA_DEPTH = 32;

    public readonly int $resourceBase;
    public readonly int $minKeycode;
    public readonly int $maxKeycode;
    public readonly int $rootWindow;
    public readonly int $rootDepth;
    public readonly ?int $alphaVisual;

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
        $this->alphaVisual = self::findAlphaVisual($data, $screen + self::SCREEN_SIZE, ord($data[$screen + 39]));
    }

    private static function findAlphaVisual(string $data, int $offset, int $depthCount): ?int
    {
        for ($index = 0; $index < $depthCount; $index++) {
            ['depth' => $depth, 'count' => $count] = unpack('Cdepth/x/vcount', $data, $offset);
            $offset += self::DEPTH_SIZE;
            for ($visual = $offset, $offset += $count * self::VISUAL_SIZE; $visual < $offset; $visual += self::VISUAL_SIZE) {
                ['id' => $id, 'class' => $class, 'red' => $red] = unpack('Vid/Cclass/x3/Vred', $data, $visual);
                if ($depth === self::ALPHA_DEPTH && $class === self::TRUE_COLOR && $red === self::RED_MASK) {
                    return $id;
                }
            }
        }

        return null;
    }
}
