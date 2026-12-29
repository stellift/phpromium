<?php

declare(strict_types=1);

namespace Phpromium\Platform;

use Phpromium\Js\Runtime\Strings;
use Phpromium\Js\Runtime\UnicodeNormalizer;

final class KeyComposer
{
    private const SPACE = 0x20;
    private const CEDILLA = 0x327;
    private const ACUTE = 0x301;
    private const MARKS = [
        0xfe50 => 0x300, 0xfe51 => self::ACUTE, 0xfe52 => 0x302, 0xfe53 => 0x303, 0xfe54 => 0x304, 0xfe55 => 0x306, 0xfe56 => 0x307,
        0xfe57 => 0x308, 0xfe58 => 0x30a, 0xfe59 => 0x30b, 0xfe5a => 0x30c, 0xfe5b => self::CEDILLA, 0xfe5c => 0x328, 0xfe60 => 0x323,
    ];
    private const SPACING = [
        0x300 => 0x60, self::ACUTE => 0x27, 0x302 => 0x5e, 0x303 => 0x7e, 0x304 => 0xaf, 0x306 => 0x2d8, 0x307 => 0x2d9,
        0x308 => 0x22, 0x30a => 0xb0, 0x30b => 0x2dd, 0x30c => 0x2c7, self::CEDILLA => 0xb8, 0x328 => 0x2db, 0x323 => 0x2e,
    ];
    private const TYPED_MARKS = [
        '`' => 0x300, "'" => self::ACUTE, '^' => 0x302, '~' => 0x303, '"' => 0x308, ',' => self::CEDILLA, ';' => 0x328, '*' => 0x30a, '=' => 0x30b, '-' => 0x304,
    ];
    private const PAIRS = [
        'oc' => 0xa9, 'or' => 0xae, 'oo' => 0xb0, 'ss' => 0xdf, 'ae' => 0xe6, 'AE' => 0xc6, '/o' => 0xf8, '/O' => 0xd8, '/l' => 0x142, '/L' => 0x141,
        '<<' => 0xab, '>>' => 0xbb, '=e' => 0x20ac, '=E' => 0x20ac, '..' => 0x2026, '_a' => 0xaa, '_o' => 0xba, '!!' => 0xa1, '??' => 0xbf, 'tm' => 0x2122,
        '12' => 0xbd, '14' => 0xbc, '34' => 0xbe, '^1' => 0xb9, '^2' => 0xb2, '^3' => 0xb3, '+-' => 0xb1, 'xx' => 0xd7, '->' => 0x2192, '<-' => 0x2190,
    ];

    private ?int $mark = null;
    private ?string $sequence = null;

    public function __construct(private readonly bool $isPortuguese) {}

    public static function forEnvironment(): self
    {
        $locale = getenv('LC_ALL') ?: getenv('LC_CTYPE') ?: getenv('LANG') ?: '';

        return new self(str_starts_with($locale, 'pt'));
    }

    /** @return list<int> the keysyms to deliver for a pressed key */
    public function press(int $keysym): array
    {
        if (Keysym::isModifier($keysym)) {
            return [$keysym];
        }
        if ($keysym === Keysym::COMPOSE) {
            $this->sequence = '';
            $this->mark = null;

            return [];
        }
        if ($this->sequence !== null) {
            return $this->continueSequence($keysym);
        }
        $mark = self::MARKS[$keysym] ?? null;
        if ($this->mark === null) {
            $this->mark = $mark;

            return $mark === null ? [$keysym] : [];
        }

        return $this->finishMark($keysym, $mark);
    }

    /** @return list<int> */
    private function finishMark(int $keysym, ?int $mark): array
    {
        $pending = $this->mark;
        $spacing = Keysym::of(self::SPACING[$pending]);
        $this->mark = $mark === $pending ? null : $mark;
        if ($mark !== null) {
            return [$spacing];
        }
        $letter = Keysym::codepoint($keysym);
        if ($letter === null) {
            return [$keysym];
        }
        if ($letter === self::SPACE) {
            return [$spacing];
        }
        $composed = $this->combine($letter, $pending);

        return $composed === null ? [$spacing, $keysym] : [$composed];
    }

    private function combine(int $letter, int $mark): ?int
    {
        if ($this->isPortuguese && $mark === self::ACUTE && ($letter === ord('c') || $letter === ord('C'))) {
            $mark = self::CEDILLA;
        }
        $composed = Strings::characters(UnicodeNormalizer::compose(Strings::fromCodePoint($letter) . Strings::fromCodePoint($mark)));

        return count($composed) === 1 ? Keysym::of(Strings::codePoint($composed[0])) : null;
    }

    /** @return list<int> */
    private function continueSequence(int $keysym): array
    {
        $codepoint = Keysym::codepoint($keysym);
        if ($codepoint === null || $codepoint >= 0x80) {
            $this->sequence = null;

            return [$keysym];
        }
        $this->sequence .= chr($codepoint);
        if (strlen($this->sequence) < 2) {
            return [];
        }
        [$first, $second] = str_split($this->sequence);
        $this->sequence = null;
        $symbol = self::PAIRS[$first . $second] ?? self::PAIRS[$second . $first] ?? null;
        if ($symbol !== null) {
            return [Keysym::of($symbol)];
        }
        [$mark, $letter] = isset(self::TYPED_MARKS[$first]) ? [self::TYPED_MARKS[$first], $second] : [self::TYPED_MARKS[$second] ?? null, $first];
        $composed = $mark === null ? null : $this->combine(ord($letter), $mark);

        return $composed === null ? [] : [$composed];
    }
}
