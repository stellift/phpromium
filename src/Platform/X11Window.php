<?php

declare(strict_types=1);

namespace Phpromium\Platform;

use Closure;
use RuntimeException;

final class X11Window implements Display
{
    private const SUPPORTED_DEPTH = 24;
    private const BYTES_PER_PIXEL = 4;
    private const MAX_REQUEST_SIZE = 65535 * 4;
    private const PUT_IMAGE_HEADER_SIZE = 24;
    private const MAX_TITLE_LENGTH = 500;

    private const INPUT_OUTPUT_CLASS = 1;
    private const COPY_FROM_PARENT = 0;
    private const EVENT_MASK_ATTRIBUTE = 0x800;
    private const KEY_PRESS_MASK = 0x1;
    private const BUTTON_PRESS_MASK = 0x4;
    private const BUTTON_RELEASE_MASK = 0x8;
    private const LEAVE_WINDOW_MASK = 0x20;
    private const POINTER_MOTION_MASK = 0x40;
    private const EXPOSURE_MASK = 0x8000;
    private const VISIBILITY_CHANGE_MASK = 0x10000;
    private const STRUCTURE_NOTIFY_MASK = 0x20000;
    private const FOCUS_CHANGE_MASK = 0x200000;
    private const FULLY_COVERED = 2;
    private const FOCUS_GRABBED = 1;
    private const Z_PIXMAP = 2;
    private const CURSOR_ATTRIBUTE = 0x4000;
    private const WHITE = 0xffff;

    private const KEYCODES_CHANGED = 1;
    private const ATOM_TYPE = 4;
    private const STRING_TYPE = 31;
    private const CARDINAL_TYPE = 6;
    private const WM_NAME = 39;
    private const WM_CLASS = 67;

    private readonly X11Connection $connection;
    private KeyboardMap $keyboard;
    private readonly KeyComposer $composer;
    private bool $hasFocus = true;
    private bool $isVisible = true;
    private bool $isMapped = true;
    /** @var list<array{string,int,int}> */
    private array $typed = [];
    /** @var ?Closure(): list<string> */
    private ?Closure $drawIcon = null;
    private readonly int $window;
    private readonly int $graphicsContext;
    private readonly int $deleteWindowAtom;
    private readonly int $titleAtom;
    private readonly int $utf8StringAtom;
    private readonly Clipboard $clipboard;
    /** @var array<int,int> */
    private array $cursors = [];

    public function __construct(public int $width, public int $height)
    {
        $this->connection = new X11Connection();
        $setup = $this->connection->setup;
        if ($setup->rootDepth !== self::SUPPORTED_DEPTH) {
            throw new RuntimeException("Unsupported color depth: {$setup->rootDepth}");
        }
        $this->window = $setup->resourceBase;
        $this->graphicsContext = $setup->resourceBase + 1;
        $this->createWindow($setup->rootWindow);
        $this->describeWindow();
        $this->clipboard = new Clipboard($this->connection, $this->window, $this->utf8StringAtom);
        $this->keyboard = KeyboardMap::load($this->connection);
        $this->composer = KeyComposer::forEnvironment();
        $this->connection->request(X11Request::MapWindow, 0, pack('V', $this->window));
    }

    private function createWindow(int $parent): void
    {
        $eventMask = self::KEY_PRESS_MASK | self::BUTTON_PRESS_MASK | self::BUTTON_RELEASE_MASK | self::LEAVE_WINDOW_MASK | self::POINTER_MOTION_MASK | self::EXPOSURE_MASK | self::VISIBILITY_CHANGE_MASK | self::STRUCTURE_NOTIFY_MASK | self::FOCUS_CHANGE_MASK;
        $geometry = pack('vvvvv', 0, 0, $this->width, $this->height, 0);
        $this->connection->request(
            X11Request::CreateWindow,
            self::SUPPORTED_DEPTH,
            pack('VV', $this->window, $parent)
            . $geometry
            . pack('vVVV', self::INPUT_OUTPUT_CLASS, self::COPY_FROM_PARENT, self::EVENT_MASK_ATTRIBUTE, $eventMask),
        );
        $this->connection->request(X11Request::CreateGraphicsContext, 0, pack('VVV', $this->graphicsContext, $this->window, 0));
    }

    private function describeWindow(): void
    {
        $protocolsAtom = $this->connection->internAtom('WM_PROTOCOLS');
        $this->deleteWindowAtom = $this->connection->internAtom('WM_DELETE_WINDOW');
        $this->titleAtom = $this->connection->internAtom('_NET_WM_NAME');
        $this->utf8StringAtom = $this->connection->internAtom('UTF8_STRING');
        $this->changeProperty($protocolsAtom, self::ATOM_TYPE, 32, pack('V', $this->deleteWindowAtom));
        $this->changeProperty(self::WM_CLASS, self::STRING_TYPE, 8, "phpromium\0Phpromium\0");
        $this->changeProperty(self::WM_NAME, self::STRING_TYPE, 8, 'phpromium');
    }

    private function changeProperty(int $property, int $type, int $bitsPerItem, string $data): void
    {
        $this->connection->changeProperty($this->window, $property, $type, $bitsPerItem, $data);
    }

    public function setTitle(string $title): void
    {
        $this->changeProperty($this->titleAtom, $this->utf8StringAtom, 8, substr($title, 0, self::MAX_TITLE_LENGTH));
    }

    /** @param Closure(): list<string> $draw gives the pixels of an opaque square image, called when the window is first idle */
    public function setIcon(Closure $draw): void
    {
        $this->drawIcon = $draw;
    }

    private function sendIcon(): void
    {
        $rows = ($this->drawIcon)();
        $this->drawIcon = null;
        $size = count($rows);
        $pixels = implode('', $rows) | str_repeat("\0\0\0\xff", $size * $size);
        $this->changeProperty($this->connection->internAtom('_NET_WM_ICON'), self::CARDINAL_TYPE, 32, pack('VV', $size, $size) . $pixels);
    }

    public function present(array $rows, int $left, int $top): void
    {
        $width = intdiv(strlen($rows[0] ?? ''), self::BYTES_PER_PIXEL);
        if ($width === 0) {
            return;
        }
        $availableSize = self::MAX_REQUEST_SIZE - self::PUT_IMAGE_HEADER_SIZE;
        $rowsPerRequest = max(1, intdiv($availableSize, $width * self::BYTES_PER_PIXEL));
        for ($start = 0, $count = count($rows); $start < $count; $start += $rowsPerRequest) {
            $this->putRows(array_slice($rows, $start, $rowsPerRequest), $width, $left, $top + $start);
        }
    }

    public function setCursor(Cursor $cursor): void
    {
        $this->cursors[$cursor->value] ??= $this->createCursor($cursor->value);
        $this->connection->request(X11Request::ChangeWindowAttributes, 0, pack('V3', $this->window, self::CURSOR_ATTRIBUTE, $this->cursors[$cursor->value]));
    }

    private function createCursor(int $glyph): int
    {
        $font = $this->window + 2;
        if ($this->cursors === []) {
            $this->connection->request(X11Request::OpenFont, 0, pack('Vvx2', $font, strlen('cursor')) . 'cursor');
        }
        $cursor = $font + 1 + count($this->cursors);
        $this->connection->request(X11Request::CreateGlyphCursor, 0, pack('V3v8', $cursor, $font, $font, $glyph, $glyph + 1, 0, 0, 0, self::WHITE, self::WHITE, self::WHITE));

        return $cursor;
    }

    public function requestClipboard(): void
    {
        $this->clipboard->request();
    }

    public function offerClipboard(string $text): void
    {
        $this->clipboard->offer($text);
    }

    public function close(): void
    {
        $this->connection->close();
    }

    /** @param list<string> $rows */
    private function putRows(array $rows, int $width, int $left, int $top): void
    {
        $target = pack('VV', $this->window, $this->graphicsContext);
        $area = pack('vvvvCCx2', $width, count($rows), $left, $top, 0, self::SUPPORTED_DEPTH);
        $this->connection->request(X11Request::PutImage, self::Z_PIXMAP, $target . $area . implode('', $rows));
    }

    /** @return list<string|bool> */
    private function focusEvent(string $packet): array
    {
        return ord($packet[8]) === self::FOCUS_GRABBED ? ['none'] : $this->attentionEvent(hasFocus: X11Event::of($packet) === X11Event::FocusIn);
    }

    /** @return list<string|bool> */
    private function attentionEvent(?bool $hasFocus = null, ?bool $isVisible = null, ?bool $isMapped = null): array
    {
        $this->hasFocus = $hasFocus ?? $this->hasFocus;
        $this->isVisible = $isVisible ?? $this->isVisible;
        $this->isMapped = $isMapped ?? $this->isMapped;

        return ['attention', $this->hasFocus && $this->isVisible && $this->isMapped];
    }

    /** @return list<string|int|bool>|null */
    public function nextEvent(float $wait): ?array
    {
        if ($this->typed !== []) {
            return array_shift($this->typed);
        }
        if ($this->drawIcon !== null && $wait > 0) {
            $this->sendIcon();
        }
        $packet = $this->connection->nextPacket($wait);
        if ($packet === null) {
            return null;
        }

        return match (X11Event::of($packet)) {
            X11Event::Error => self::reportError($packet),
            X11Event::KeyPress => $this->keyEvent($packet),
            X11Event::ButtonPress => ['press', ord($packet[1]), ...self::position($packet)],
            X11Event::ButtonRelease => ['release', ord($packet[1]), ...self::position($packet)],
            X11Event::MotionNotify => ['move', ...self::position($packet)],
            X11Event::LeaveNotify => ['leave'],
            X11Event::Expose => ['expose'],
            X11Event::FocusIn, X11Event::FocusOut => $this->focusEvent($packet),
            X11Event::VisibilityNotify => $this->attentionEvent(isVisible: ord($packet[8]) !== self::FULLY_COVERED),
            X11Event::MapNotify, X11Event::UnmapNotify => $this->attentionEvent(isMapped: X11Event::of($packet) === X11Event::MapNotify),
            X11Event::ConfigureNotify => $this->resizeEvent($packet),
            X11Event::SelectionNotify => ['paste', $this->clipboard->receive($packet)],
            X11Event::SelectionRequest => $this->shareClipboard($packet),
            X11Event::ClientMessage => $this->clientMessageEvent($packet),
            X11Event::MappingNotify => $this->reloadKeyboard($packet),
            default => ['none'],
        };
    }

    /** @return array{int,int} */
    private static function position(string $packet): array
    {
        return array_map(static fn(int $value) => $value >= 0x8000 ? $value - 0x10000 : $value, array_values(unpack('v2', $packet, 24)));
    }

    /** @return array{string} */
    private static function reportError(string $packet): array
    {
        fprintf(STDERR, "X11 error %d (opcode %d)\n", ord($packet[1]), ord($packet[10]));

        return ['none'];
    }

    /** @return array{string} */
    private function shareClipboard(string $packet): array
    {
        $this->clipboard->answer($packet);

        return ['none'];
    }

    /** @return list<string|int> */
    private function keyEvent(string $packet): array
    {
        $state = unpack('v', $packet, 28)[1];
        $keysyms = $this->composer->press($this->keyboard->keysym(ord($packet[1]), $state));
        $this->typed = array_map(static fn(int $keysym) => ['key', $keysym, $state], $keysyms);

        return array_shift($this->typed) ?? ['none'];
    }

    /** @return array{string} */
    private function reloadKeyboard(string $packet): array
    {
        if (ord($packet[4]) === self::KEYCODES_CHANGED) {
            $this->keyboard = KeyboardMap::load($this->connection);
        }

        return ['none'];
    }

    /** @return array{string} */
    private function resizeEvent(string $packet): array
    {
        ['width' => $width, 'height' => $height] = unpack('vwidth/vheight', $packet, 20);
        if ($width === $this->width && $height === $this->height) {
            return ['none'];
        }
        $this->width = $width;
        $this->height = $height;

        return ['resize'];
    }

    /** @return array{string} */
    private function clientMessageEvent(string $packet): array
    {
        return unpack('V', $packet, 12)[1] === $this->deleteWindowAtom ? ['quit'] : ['none'];
    }
}
