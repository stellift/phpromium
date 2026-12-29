<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11Cursors
{
    private const CURSOR_ATTRIBUTE = 0x4000;
    private const FONT = 'cursor';
    private const WHITE = 0xffff;

    private ?int $font = null;
    /** @var array<int,int> */
    private array $cursors = [];
    private Cursor $wanted = Cursor::Arrow;
    private ?ResizeEdge $edge = null;
    private ?Cursor $shown = null;

    public function __construct(private readonly X11Connection $connection, private readonly int $window) {}

    public function use(Cursor $cursor): void
    {
        $this->wanted = $cursor;
        $this->show();
    }

    /** @param ?ResizeEdge $edge its cursor wins over the wanted one */
    public function useEdge(?ResizeEdge $edge): void
    {
        $this->edge = $edge;
        $this->show();
    }

    private function show(): void
    {
        $cursor = $this->edge?->cursor() ?? $this->wanted;
        if ($cursor === $this->shown) {
            return;
        }
        $this->shown = $cursor;
        $this->cursors[$cursor->value] ??= $this->create($cursor->value);
        $this->connection->request(X11Request::ChangeWindowAttributes, 0, pack('V3', $this->window, self::CURSOR_ATTRIBUTE, $this->cursors[$cursor->value]));
    }

    private function create(int $glyph): int
    {
        $this->font ??= $this->openFont();
        $cursor = $this->connection->newId();
        $this->connection->request(X11Request::CreateGlyphCursor, 0, pack('V3v8', $cursor, $this->font, $this->font, $glyph, $glyph + 1, 0, 0, 0, self::WHITE, self::WHITE, self::WHITE));

        return $cursor;
    }

    private function openFont(): int
    {
        $font = $this->connection->newId();
        $this->connection->request(X11Request::OpenFont, 0, pack('Vvx2', $font, strlen(self::FONT)) . self::FONT);

        return $font;
    }
}
