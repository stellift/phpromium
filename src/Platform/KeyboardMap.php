<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class KeyboardMap
{
    private const SHIFT_MASK = 0x01;
    private const CAPS_LOCK_MASK = 0x02;
    private const ALT_GR_MASK = 0x80;
    private const ALT_GR_COLUMN = 4;
    private const CASE_DISTANCE = 32;

    /** @param list<int> $keysyms */
    private function __construct(
        private readonly int $minKeycode,
        private readonly int $keysymsPerKeycode,
        private readonly array $keysyms,
    ) {}

    public static function load(X11Connection $connection): self
    {
        $minKeycode = $connection->setup->minKeycode;
        $keycodeCount = $connection->setup->maxKeycode - $minKeycode + 1;
        $connection->request(X11Request::GetKeyboardMapping, 0, pack('CCx2', $minKeycode, $keycodeCount));
        $reply = $connection->awaitReply();

        return new self($minKeycode, ord($reply[1]), array_values(unpack('V*', substr($reply, 32))));
    }

    public function keysym(int $keycode, int $state): int
    {
        $keysym = $this->lookUp($keycode, $state);

        return $state & self::CAPS_LOCK_MASK ? self::swapCase($keysym) : $keysym;
    }

    private function lookUp(int $keycode, int $state): int
    {
        $firstKeysym = ($keycode - $this->minKeycode) * $this->keysymsPerKeycode;
        $group = $state & self::ALT_GR_MASK ? self::ALT_GR_COLUMN : 0;
        $shift = $state & self::SHIFT_MASK;
        foreach ([$group + $shift, $group, $shift, 0] as $column) {
            $keysym = $this->keysyms[$firstKeysym + $column] ?? 0;
            if ($keysym !== 0) {
                return $keysym;
            }
        }

        return 0;
    }

    private static function swapCase(int $keysym): int
    {
        return match (true) {
            $keysym >= ord('a') && $keysym <= ord('z') => $keysym - self::CASE_DISTANCE,
            $keysym >= ord('A') && $keysym <= ord('Z') => $keysym + self::CASE_DISTANCE,
            default => $keysym,
        };
    }
}
