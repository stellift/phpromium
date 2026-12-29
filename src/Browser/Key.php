<?php

declare(strict_types=1);

namespace Phpromium\Browser;

final class Key
{
    public const BACKSPACE = 0xff08;
    public const TAB = 0xff09;
    public const BACK_TAB = 0xfe20;
    public const ENTER = 0xff0d;
    public const KEYPAD_ENTER = 0xff8d;
    public const ESCAPE = 0xff1b;
    public const HOME = 0xff50;
    public const LEFT = 0xff51;
    public const UP = 0xff52;
    public const RIGHT = 0xff53;
    public const DOWN = 0xff54;
    public const PAGE_UP = 0xff55;
    public const PAGE_DOWN = 0xff56;
    public const END = 0xff57;
    public const DELETE = 0xffff;
    public const F5 = 0xffc2;
    public const F6 = 0xffc3;
    public const F11 = 0xffc8;
    public const SPACE = 0x20;

    private const SHIFT = 1;
    private const CONTROL = 4;
    private const ALT = 8;
    private const ALT_GRAPH = 0x80;
    private const UNICODE_OFFSET = 0x1000000;
    private const NAMES = [
        self::BACKSPACE => 'Backspace', self::TAB => 'Tab', self::BACK_TAB => 'Tab', self::ENTER => 'Enter', self::KEYPAD_ENTER => 'Enter', self::ESCAPE => 'Escape', self::HOME => 'Home',
        self::LEFT => 'ArrowLeft', self::UP => 'ArrowUp', self::RIGHT => 'ArrowRight', self::DOWN => 'ArrowDown', self::PAGE_UP => 'PageUp',
        self::PAGE_DOWN => 'PageDown', self::END => 'End', self::DELETE => 'Delete', self::F5 => 'F5', self::F6 => 'F6', self::F11 => 'F11',
    ];
    private const CODES = ['Backspace' => 8, 'Tab' => 9, 'Enter' => 13, 'Escape' => 27, 'PageUp' => 33, 'PageDown' => 34, 'End' => 35, 'Home' => 36, 'ArrowLeft' => 37, 'ArrowUp' => 38, 'ArrowRight' => 39, 'ArrowDown' => 40, 'Delete' => 46, 'F5' => 116, 'F6' => 117, 'F11' => 122];

    public readonly string $text;
    public readonly bool $hasControl;
    public readonly bool $hasAlt;
    public readonly bool $hasShift;

    public function __construct(public readonly int $symbol, int $modifiers)
    {
        $this->hasControl = ($modifiers & self::CONTROL) !== 0 && ($modifiers & self::ALT_GRAPH) === 0;
        $this->hasAlt = ($modifiers & self::ALT) !== 0;
        $this->hasShift = ($modifiers & self::SHIFT) !== 0;
        $this->text = self::toText($symbol);
    }

    private static function toText(int $symbol): string
    {
        $codePoint = match (true) {
            $symbol >= 32 && $symbol < 256 => $symbol,
            $symbol > self::UNICODE_OFFSET && $symbol < self::UNICODE_OFFSET + 0x110000 => $symbol - self::UNICODE_OFFSET,
            default => 0,
        };

        return $codePoint === 0 ? '' : \Phpromium\Js\Runtime\Strings::fromCodePoint($codePoint);
    }

    public function isEnter(): bool
    {
        return $this->symbol === self::ENTER || $this->symbol === self::KEYPAD_ENTER;
    }

    public function is(string $letter): bool
    {
        return $this->text === $letter;
    }

    /** @return array<string,mixed> */
    public function toEventProperties(): array
    {
        $name = self::NAMES[$this->symbol] ?? ($this->text === '' ? 'Unidentified' : $this->text);
        $isLetter = preg_match('/^[a-z]$/i', $name) === 1;
        $code = self::CODES[$name] ?? ($this->text === '' ? 0 : ord(strtoupper($this->text)[0]));

        return [
            'key' => $name,
            'code' => $isLetter ? 'Key' . strtoupper($name) : ($this->symbol === self::SPACE ? 'Space' : $name),
            'keyCode' => $code,
            'which' => $code,
            'ctrlKey' => $this->hasControl,
            'altKey' => $this->hasAlt,
            'shiftKey' => $this->hasShift,
            'metaKey' => false,
        ];
    }
}
