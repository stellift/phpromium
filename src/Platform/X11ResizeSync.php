<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11ResizeSync
{
    private const CARDINAL_TYPE = 6;
    private const INITIALIZE = 0;
    private const CREATE_COUNTER = 2;
    private const SET_COUNTER = 3;
    private const VERSION = [3, 1];

    private int $counter = 0;
    /** @var ?array{int,int} */
    private ?array $requested = null;

    private function __construct(private readonly X11Connection $connection, private readonly X11Extension $extension) {}

    public static function find(X11Connection $connection): ?self
    {
        $extension = X11Extension::find($connection, X11Extension::SYNC);
        $extension?->ask(self::INITIALIZE, pack('CCx2', ...self::VERSION));

        return $extension === null ? null : new self($connection, $extension);
    }

    public function announce(int $window): void
    {
        $this->counter = $this->connection->newId();
        $this->extension->request(self::CREATE_COUNTER, pack('V3', $this->counter, 0, 0));
        $this->connection->changeProperty($window, $this->connection->atom(X11Atom::SyncCounter), self::CARDINAL_TYPE, 32, pack('V', $this->counter));
    }

    public function expect(int $low, int $high): void
    {
        $this->requested = [$low, $high];
    }

    public function confirm(): void
    {
        if ($this->requested !== null) {
            [$low, $high] = $this->requested;
            $this->requested = null;
            $this->extension->request(self::SET_COUNTER, pack('V3', $this->counter, $high, $low));
        }
    }
}
