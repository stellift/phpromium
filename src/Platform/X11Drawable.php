<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11Drawable
{
    private const BYTES_PER_PIXEL = 4;
    private const MAX_REQUEST_SIZE = 65535 * 4;
    private const HEADER_SIZE = 24;
    private const Z_PIXMAP = 2;

    private readonly int $graphicsContext;

    public function __construct(private readonly X11Connection $connection, public readonly int $id, private readonly int $depth)
    {
        $this->graphicsContext = $connection->newId();
        $connection->request(X11Request::CreateGraphicsContext, 0, pack('VVV', $this->graphicsContext, $id, 0));
    }

    /** @param list<string> $rows */
    public function put(array $rows, int $left, int $top): void
    {
        $width = intdiv(strlen($rows[0] ?? ''), self::BYTES_PER_PIXEL);
        if ($width === 0) {
            return;
        }
        $target = pack('VV', $this->id, $this->graphicsContext);
        $rowsPerRequest = max(1, intdiv(self::MAX_REQUEST_SIZE - self::HEADER_SIZE, $width * self::BYTES_PER_PIXEL));
        for ($start = 0, $count = count($rows); $start < $count; $start += $rowsPerRequest) {
            $part = array_slice($rows, $start, $rowsPerRequest);
            $area = pack('vvvvCCx2', $width, count($part), $left, $top + $start, 0, $this->depth);
            $this->connection->request(X11Request::PutImage, self::Z_PIXMAP, $target . $area . implode('', $part));
        }
    }

    public function free(): void
    {
        $this->connection->request(X11Request::FreeGraphicsContext, 0, pack('V', $this->graphicsContext));
        $this->connection->request(X11Request::FreePixmap, 0, pack('V', $this->id));
    }
}
