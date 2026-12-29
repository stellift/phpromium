<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class KeyboardMap
{
    private const SHIFT_MASK = 0x01;
    private const CAPS_LOCK_MASK = 0x02;
    private const NUM_LOCK_MASK = 0x10;
    private const ALT_GR_MASK = 0x80;
    private const SECOND_GROUP_MASK = 0x2000;
    private const SECOND_GROUP_COLUMN = 2;
    private const ALT_GR_COLUMN = 4;
    private const CASE_DISTANCE = 32;

    /** @param list<int> $keysyms */
    public function __construct(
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
        $keysym = Keysym::simplify($this->lookUp($keycode, $state));

        return $state & self::CAPS_LOCK_MASK ? self::swapCase($keysym) : $keysym;
    }

    private function lookUp(int $keycode, int $state): int
    {
        $firstKeysym = ($keycode - $this->minKeycode) * $this->keysymsPerKeycode;
        $keypadCharacter = $this->keysyms[$firstKeysym + 1] ?? 0;
        if ($state & self::NUM_LOCK_MASK && !($state & self::SHIFT_MASK) && Keysym::isKeypadCharacter($keypadCharacter)) {
            return $keypadCharacter;
        }
        $group = match (true) {
            ($state & self::ALT_GR_MASK) !== 0 => self::ALT_GR_COLUMN,
            ($state & self::SECOND_GROUP_MASK) !== 0 => self::SECOND_GROUP_COLUMN,
            default => 0,
        };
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
            $keysym >= ord('a') && $keysym <= ord('z'), $keysym >= 0xe0 && $keysym <= 0xfe && $keysym !== 0xf7 => $keysym - self::CASE_DISTANCE,
            $keysym >= ord('A') && $keysym <= ord('Z'), $keysym >= 0xc0 && $keysym <= 0xde && $keysym !== 0xd7 => $keysym + self::CASE_DISTANCE,
            default => $keysym,
        };
    }
}
