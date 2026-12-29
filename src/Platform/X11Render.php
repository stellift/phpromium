<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11Render
{
    private const QUERY_VERSION = 0;
    private const QUERY_FORMATS = 1;
    private const CREATE_PICTURE = 4;
    private const SET_CLIP = 6;
    private const FREE_PICTURE = 7;
    private const COMPOSITE = 8;
    private const SOURCE = 1;
    private const VERSION = [0, 11];
    private const HEADER_SIZE = 32;
    private const FORMAT_SIZE = 28;
    private const DIRECT = 1;
    private const COLOR_SHIFTS = [16, 8, 0];

    private function __construct(private readonly X11Connection $connection, private readonly X11Extension $extension, private readonly int $opaqueFormat, private readonly int $alphaFormat) {}

    public static function find(X11Connection $connection): ?self
    {
        $extension = X11Extension::find($connection, X11Extension::RENDER);
        if ($extension === null) {
            return null;
        }
        $extension->ask(self::QUERY_VERSION, pack('VV', ...self::VERSION));
        $reply = $extension->ask(self::QUERY_FORMATS, '');
        $formats = [];
        for ($index = 0, $count = unpack('V', $reply, 8)[1]; $index < $count; $index++) {
            $format = unpack('Vid/Ctype/Cdepth/x2/vred/vredMask/vgreen/vgreenMask/vblue/vblueMask/valpha/valphaMask', $reply, self::HEADER_SIZE + $index * self::FORMAT_SIZE);
            if ($format['type'] === self::DIRECT && [$format['red'], $format['green'], $format['blue']] === self::COLOR_SHIFTS && $format['redMask'] === 0xff) {
                $formats["{$format['depth']}:{$format['alphaMask']}"] ??= $format['id'];
            }
        }

        return isset($formats['24:0'], $formats['32:255']) ? new self($connection, $extension, $formats['24:0'], $formats['32:255']) : null;
    }

    public function picture(int $drawable, bool $hasAlpha): int
    {
        $picture = $this->connection->newId();
        $this->extension->request(self::CREATE_PICTURE, pack('V4', $picture, $drawable, $hasAlpha ? $this->alphaFormat : $this->opaqueFormat, 0));

        return $picture;
    }

    public function free(int $picture): void
    {
        $this->extension->request(self::FREE_PICTURE, pack('V', $picture));
    }

    /** @param list<array{int,int,int,int}> $rectangles left, top, width and height */
    public function clip(int $picture, array $rectangles): void
    {
        $this->extension->request(self::SET_CLIP, pack('Vvv', $picture, 0, 0) . X11Shape::pack($rectangles));
    }

    public function copy(int $from, int $to, int $left, int $top, int $targetLeft, int $targetTop, int $width, int $height): void
    {
        $this->extension->request(self::COMPOSITE, pack('Cx3V3v8', self::SOURCE, $from, 0, $to, $left, $top, 0, 0, $targetLeft, $targetTop, $width, $height));
    }
}
