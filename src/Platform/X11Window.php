<?php

declare(strict_types=1);

namespace Phpromium\Platform;

use Closure;
use RuntimeException;

final class X11Window implements Display, ManagedWindow
{
    private const SUPPORTED_DEPTH = 24;
    private const MAX_TITLE_LENGTH = 500;

    private const INPUT_OUTPUT_CLASS = 1;
    private const COPY_FROM_PARENT = 0;
    private const BACKGROUND_ATTRIBUTE = 0x2;
    private const BORDER_ATTRIBUTE = 0x8;
    private const BIT_GRAVITY_ATTRIBUTE = 0x10;
    private const EVENT_MASK_ATTRIBUTE = 0x800;
    private const COLORMAP_ATTRIBUTE = 0x2000;
    private const NORTH_WEST = 1;
    private const KEY_PRESS_MASK = 0x1;
    private const BUTTON_PRESS_MASK = 0x4;
    private const BUTTON_RELEASE_MASK = 0x8;
    private const LEAVE_WINDOW_MASK = 0x20;
    private const POINTER_MOTION_MASK = 0x40;
    private const EXPOSURE_MASK = 0x8000;
    private const VISIBILITY_CHANGE_MASK = 0x10000;
    private const STRUCTURE_NOTIFY_MASK = 0x20000;
    private const FOCUS_CHANGE_MASK = 0x200000;
    private const PROPERTY_CHANGE_MASK = 0x400000;
    private const FULLY_COVERED = 2;
    private const FOCUS_GRABBED = 1;
    private const ANY_BUTTON_HELD = 0x1f00;
    private const LEFT_BUTTON = 1;

    private const KEYCODES_CHANGED = 1;
    private const ATOM_TYPE = 4;
    private const STRING_TYPE = 31;
    private const CARDINAL_TYPE = 6;
    private const WM_NAME = 39;
    private const WM_CLASS = 67;

    public readonly bool $hasOwnFrame;
    private readonly X11Connection $connection;
    private readonly X11WindowManager $manager;
    private readonly X11Frame $frame;
    private readonly X11Surface $surface;
    private readonly X11Cursors $cursors;
    private readonly ?X11ResizeSync $sync;
    private KeyboardMap $keyboard;
    private readonly KeyComposer $composer;
    private bool $hasFocus = true;
    private bool $isVisible = true;
    private bool $isMapped = true;
    /** @var list<list<string|int|bool>> */
    private array $waiting = [];
    /** @var ?Closure(): list<string> */
    private ?Closure $drawIcon = null;
    private readonly int $window;
    private readonly Clipboard $clipboard;
    /** @var array{int,int} */
    private array $outerSize;
    /** @var array{int,int} the pointer on the whole screen */
    private array $pointer = [0, 0];
    /** @var array{int,int} the pointer when a button went down */
    private array $grip = [0, 0];
    private bool $isOutside = false;
    private bool $hasPresented = false;
    private ?FrameLook $look = null;

    /** @param bool $drawsFrame whether to replace the title bar of the desktop, where that is possible */
    public function __construct(public int $width, public int $height, bool $drawsFrame = false)
    {
        $this->connection = new X11Connection();
        $setup = $this->connection->setup;
        if ($setup->rootDepth !== self::SUPPORTED_DEPTH) {
            throw new RuntimeException("Unsupported color depth: {$setup->rootDepth}");
        }
        $this->manager = new X11WindowManager($this->connection);
        $this->hasOwnFrame = $drawsFrame && $this->manager->supports(X11Atom::MoveResize, X11Atom::State);
        $render = $this->canHaveShadow() ? X11Render::find($this->connection) : null;
        $this->window = $this->connection->newId();
        $this->frame = new X11Frame($this->connection, $this->manager, $this->window, $this->hasOwnFrame, $render !== null);
        $this->outerSize = [$width + $this->frame->margins->across(), $height + $this->frame->margins->upright()];
        $this->createWindow($render === null ? null : $setup->alphaVisual);
        $drawable = new X11Drawable($this->connection, $this->window, $render === null ? self::SUPPORTED_DEPTH : X11Setup::ALPHA_DEPTH);
        $this->surface = $render === null ? new PlainSurface($drawable) : new FramedSurface($this->connection, $render, $drawable);
        $this->cursors = new X11Cursors($this->connection, $this->window);
        $this->sync = X11ResizeSync::find($this->connection);
        $this->describeWindow();
        $this->arrangeFrame();
        $this->clipboard = new Clipboard($this->connection, $this->window, $this->connection->atom(X11Atom::Utf8String));
        $this->keyboard = KeyboardMap::load($this->connection);
        $this->composer = KeyComposer::forEnvironment();
        $this->connection->request(X11Request::MapWindow, 0, pack('V', $this->window));
    }

    private function canHaveShadow(): bool
    {
        return $this->hasOwnFrame && $this->connection->setup->alphaVisual !== null && $this->manager->supports(X11Atom::FrameExtents) && $this->manager->isCompositing();
    }

    private function createWindow(?int $alphaVisual): void
    {
        $root = $this->connection->setup->rootWindow;
        $eventMask = self::KEY_PRESS_MASK | self::BUTTON_PRESS_MASK | self::BUTTON_RELEASE_MASK | self::LEAVE_WINDOW_MASK | self::POINTER_MOTION_MASK | self::EXPOSURE_MASK | self::VISIBILITY_CHANGE_MASK | self::STRUCTURE_NOTIFY_MASK | self::FOCUS_CHANGE_MASK | self::PROPERTY_CHANGE_MASK;
        $attributes = [self::BIT_GRAVITY_ATTRIBUTE => self::NORTH_WEST, self::EVENT_MASK_ATTRIBUTE => $eventMask];
        if ($alphaVisual !== null) {
            $colormap = $this->connection->newId();
            $this->connection->request(X11Request::CreateColormap, 0, pack('V3', $colormap, $root, $alphaVisual));
            $attributes += [self::BACKGROUND_ATTRIBUTE => 0, self::BORDER_ATTRIBUTE => 0, self::COLORMAP_ATTRIBUTE => $colormap];
            ksort($attributes);
        }
        $this->connection->request(
            X11Request::CreateWindow,
            $alphaVisual === null ? self::SUPPORTED_DEPTH : X11Setup::ALPHA_DEPTH,
            pack('VVvvvvvv', $this->window, $root, 0, 0, ...[...$this->outerSize, 0, self::INPUT_OUTPUT_CLASS])
            . pack('VV', $alphaVisual ?? self::COPY_FROM_PARENT, array_sum(array_keys($attributes)))
            . pack('V*', ...$attributes),
        );
    }

    private function describeWindow(): void
    {
        $protocols = [X11Atom::DeleteWindow, ...($this->sync === null ? [] : [X11Atom::SyncRequest])];
        $this->changeProperty($this->connection->atom(X11Atom::Protocols), self::ATOM_TYPE, 32, pack('V*', ...array_map($this->connection->atom(...), $protocols)));
        $this->changeProperty(self::WM_CLASS, self::STRING_TYPE, 8, "phpromium\0Phpromium\0");
        $this->changeProperty(self::WM_NAME, self::STRING_TYPE, 8, 'phpromium');
        $this->sync?->announce($this->window);
        $this->frame->announce();
    }

    private function changeProperty(int $property, int $type, int $bitsPerItem, string $data): void
    {
        $this->connection->changeProperty($this->window, $property, $type, $bitsPerItem, $data);
    }

    private function arrangeFrame(): void
    {
        $this->width = max(1, $this->outerSize[0] - $this->frame->margins->across());
        $this->height = max(1, $this->outerSize[1] - $this->frame->margins->upright());
        $this->frame->arrange($this->width, $this->height);
        $this->surface->arrange($this->width, $this->height, $this->frame->margins);
        $this->hasPresented = false;
    }

    public function setTitle(string $title): void
    {
        $this->changeProperty($this->connection->atom(X11Atom::Title), $this->connection->atom(X11Atom::Utf8String), 8, substr($title, 0, self::MAX_TITLE_LENGTH));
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
        $this->changeProperty($this->connection->atom(X11Atom::Icon), self::CARDINAL_TYPE, 32, pack('VV', $size, $size) . $pixels);
    }

    public function present(array $rows, int $left, int $top): void
    {
        $this->surface->present($rows, $left, $top);
        $this->hasPresented = true;
    }

    public function dress(FrameLook $look): void
    {
        $this->look = $look;
        $this->surface->dress($this->frame->state->isActive ? $look : $look->resting());
    }

    public function minimize(): void
    {
        $this->manager->minimize($this->window);
    }

    public function toggleMaximized(): void
    {
        $this->manager->toggleMaximized($this->window);
    }

    public function toggleFullScreen(): void
    {
        $this->manager->toggleFullScreen($this->window);
    }

    public function startMove(): void
    {
        $this->manager->drag($this->window, ...$this->grip);
    }

    public function showMenu(): void
    {
        $this->manager->showMenu($this->window, ...$this->pointer);
    }

    public function setCursor(Cursor $cursor): void
    {
        $this->cursors->use($cursor);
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
        if ($this->waiting !== []) {
            return array_shift($this->waiting);
        }
        if ($this->hasPresented || $wait > 0) {
            $this->sync?->confirm();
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
            X11Event::ButtonPress => $this->pressEvent($packet),
            X11Event::ButtonRelease => $this->isOutside ? ['none'] : ['release', ord($packet[1]), ...$this->position($packet)],
            X11Event::MotionNotify => $this->moveEvent($packet),
            X11Event::LeaveNotify => ['leave'],
            X11Event::Expose => $this->exposeEvent(),
            X11Event::PropertyNotify => $this->stateEvent($packet),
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
    private static function numbers(string $packet, int $offset): array
    {
        return array_map(static fn(int $value) => $value >= 0x8000 ? $value - 0x10000 : $value, array_values(unpack('v2', $packet, $offset)));
    }

    /** @return array{int,int} */
    private function position(string $packet): array
    {
        $this->pointer = self::numbers($packet, 20);
        [$x, $y] = self::numbers($packet, 24);

        return [$x - $this->frame->margins->left, $y - $this->frame->margins->top];
    }

    private function contains(int $x, int $y): bool
    {
        return $x >= 0 && $y >= 0 && $x < $this->width && $y < $this->height;
    }

    /** @return list<string|int> */
    private function moveEvent(string $packet): array
    {
        [$x, $y] = $this->position($packet);
        if ((unpack('v', $packet, 28)[1] & self::ANY_BUTTON_HELD) !== 0) {
            return $this->isOutside ? ['none'] : ['move', $x, $y];
        }
        $wasOutside = $this->isOutside;
        $edge = $this->frame->edgeAt($x, $y, $this->width, $this->height);
        $this->isOutside = $edge !== null || !$this->contains($x, $y);
        $this->cursors->useEdge($edge);

        return $this->isOutside ? [$wasOutside ? 'none' : 'leave'] : ['move', $x, $y];
    }

    /** @return list<string|int> */
    private function pressEvent(string $packet): array
    {
        $button = ord($packet[1]);
        [$x, $y] = $this->position($packet);
        $this->grip = $this->pointer;
        $edge = $this->frame->edgeAt($x, $y, $this->width, $this->height);
        $this->isOutside = $edge !== null || !$this->contains($x, $y);
        if ($edge !== null && $button === self::LEFT_BUTTON) {
            $this->manager->drag($this->window, ...[...$this->pointer, $edge]);
        }

        return $this->isOutside ? ['none'] : ['press', $button, $x, $y];
    }

    /** @return array{string} */
    private function exposeEvent(): array
    {
        $this->surface->invalidate();

        return ['expose'];
    }

    /** @return list<string|int|bool> */
    private function stateEvent(string $packet): array
    {
        $property = unpack('V', $packet, 8)[1];
        $isState = $property === $this->connection->atom(X11Atom::State) || $property === $this->connection->atom(X11Atom::EdgeConstraints);
        if (!$isState || !$this->frame->follow()) {
            return ['none'];
        }
        $this->look === null || $this->dress($this->look);
        $state = $this->frame->state;
        $resize = $this->followSize();
        $resize === ['none'] || $this->waiting[] = $resize;

        return ['window', $state->isActive, $state->isMaximized, $state->isFullScreen];
    }

    /** @return list<string|int> */
    private function followSize(): array
    {
        $margins = $this->frame->margins;
        if ($this->width + $margins->across() === $this->outerSize[0] && $this->height + $margins->upright() === $this->outerSize[1]) {
            return ['none'];
        }
        $this->arrangeFrame();

        return ['resize', $this->width, $this->height];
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
        $this->waiting = array_map(static fn(int $keysym) => ['key', $keysym, $state], $keysyms);

        return array_shift($this->waiting) ?? ['none'];
    }

    /** @return array{string} */
    private function reloadKeyboard(string $packet): array
    {
        if (ord($packet[4]) === self::KEYCODES_CHANGED) {
            $this->keyboard = KeyboardMap::load($this->connection);
        }

        return ['none'];
    }

    /** @return list<string|int> */
    private function resizeEvent(string $packet): array
    {
        $this->outerSize = array_values(unpack('v2', $packet, 20));

        return $this->followSize();
    }

    /** @return array{string} */
    private function clientMessageEvent(string $packet): array
    {
        ['message' => $message, 'low' => $low, 'high' => $high] = unpack('Vmessage/x4/Vlow/Vhigh', $packet, 12);
        if ($message === $this->connection->atom(X11Atom::SyncRequest)) {
            $this->hasPresented = false;
            $this->sync?->expect($low, $high);
        }

        return [$message === $this->connection->atom(X11Atom::DeleteWindow) ? 'quit' : 'none'];
    }
}
