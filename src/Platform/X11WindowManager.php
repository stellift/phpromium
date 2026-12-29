<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11WindowManager
{
    private const ATOM_TYPE = 4;
    private const CARDINAL_TYPE = 6;
    private const WINDOW_TYPE = 33;
    private const REDIRECT_AND_NOTIFY_MASK = 0x180000;
    private const BITS_PER_ITEM = 32;
    private const MESSAGE_ITEMS = 5;
    private const FROM_APPLICATION = 1;
    private const TOGGLE = 2;
    private const ICONIC = 3;
    private const LEFT_BUTTON = 1;
    private const MOVE = 8;

    /** @var array<int,true> */
    private readonly array $supported;

    public function __construct(private readonly X11Connection $connection)
    {
        $root = $connection->setup->rootWindow;
        $isRunning = $this->read($root, X11Atom::SupportingWindow, self::WINDOW_TYPE) !== [];
        $this->supported = $isRunning ? array_fill_keys($this->read($root, X11Atom::Supported, self::ATOM_TYPE), true) : [];
    }

    /** @return list<int> */
    private function read(int $window, X11Atom $property, int $type): array
    {
        return $this->connection->readNumbers($window, $this->connection->atom($property), $type);
    }

    public function supports(X11Atom ...$features): bool
    {
        return array_all($features, fn(X11Atom $feature) => isset($this->supported[$this->connection->atom($feature)]));
    }

    public function isCompositing(): bool
    {
        $this->connection->request(X11Request::GetSelectionOwner, 0, pack('V', $this->connection->atom(X11Atom::Compositor)));

        return unpack('V', $this->connection->awaitReply(), 8)[1] !== 0;
    }

    public function stateOf(int $window): WindowState
    {
        $states = array_fill_keys($this->read($window, X11Atom::State, self::ATOM_TYPE), true);
        $has = fn(X11Atom $state) => isset($states[$this->connection->atom($state)]);
        $isAcross = $has(X11Atom::MaximizedHorizontally);
        $isUpright = $has(X11Atom::MaximizedVertically);
        $constraints = $this->supports(X11Atom::EdgeConstraints) ? $this->read($window, X11Atom::EdgeConstraints, self::CARDINAL_TYPE) : [];

        return new WindowState(
            !$this->supports(X11Atom::Focused) || $has(X11Atom::Focused),
            $isAcross && $isUpright,
            $has(X11Atom::FullScreen),
            $constraints[0] ?? WindowState::constraints($isAcross, $isUpright),
        );
    }

    public function minimize(int $window): void
    {
        $this->send($window, X11Atom::ChangeState, [self::ICONIC]);
    }

    public function toggleMaximized(int $window): void
    {
        $this->send($window, X11Atom::State, [self::TOGGLE, $this->connection->atom(X11Atom::MaximizedVertically), $this->connection->atom(X11Atom::MaximizedHorizontally), self::FROM_APPLICATION]);
    }

    public function toggleFullScreen(int $window): void
    {
        $this->send($window, X11Atom::State, [self::TOGGLE, $this->connection->atom(X11Atom::FullScreen), 0, self::FROM_APPLICATION]);
    }

    /** @param ?ResizeEdge $edge nothing to move the whole window */
    public function drag(int $window, int $rootX, int $rootY, ?ResizeEdge $edge = null): void
    {
        $this->releasePointer();
        $this->send($window, X11Atom::MoveResize, [$rootX, $rootY, $edge->value ?? self::MOVE, self::LEFT_BUTTON, self::FROM_APPLICATION]);
    }

    public function showMenu(int $window, int $rootX, int $rootY): void
    {
        if ($this->supports(X11Atom::ShowMenu)) {
            $this->releasePointer();
            $this->send($window, X11Atom::ShowMenu, [0, $rootX, $rootY]);
        }
    }

    private function releasePointer(): void
    {
        $this->connection->request(X11Request::UngrabPointer, 0, pack('V', 0));
    }

    /** @param list<int> $items */
    private function send(int $window, X11Atom $message, array $items): void
    {
        $event = pack('CCvVVV5', X11Event::ClientMessage->value, self::BITS_PER_ITEM, 0, $window, $this->connection->atom($message), ...array_pad($items, self::MESSAGE_ITEMS, 0));
        $this->connection->request(X11Request::SendEvent, 0, pack('VV', $this->connection->setup->rootWindow, self::REDIRECT_AND_NOTIFY_MASK) . $event);
    }
}
