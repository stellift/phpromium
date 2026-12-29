<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Browser\Key;

final class TextField
{
    /** @var list<string> */
    private array $characters = [];
    public private(set) int $caret = 0;
    private int $anchor = 0;

    public string $text {
        get => implode('', $this->characters);
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        preg_match_all('/\X/u', $text, $characters);

        return $characters[0];
    }

    public function fill(string $text): void
    {
        $this->characters = self::split($text);
        $this->selectAll();
    }

    public function selectAll(): void
    {
        $this->anchor = 0;
        $this->caret = count($this->characters);
    }

    public function selectWord(int $position): void
    {
        $this->place($position + 1);
        $start = $this->wordStart();
        $this->place($start);
        $this->place($this->wordEnd(), true);
    }

    /** @return array{int,int} */
    public function selection(): array
    {
        return [min($this->anchor, $this->caret), max($this->anchor, $this->caret)];
    }

    public function hasSelection(): bool
    {
        return $this->anchor !== $this->caret;
    }

    public function selectedText(): string
    {
        return $this->part(...$this->selection());
    }

    public function part(int $start, int $end): string
    {
        return implode('', array_slice($this->characters, $start, $end - $start));
    }

    public function insert(string $text): void
    {
        $added = self::split((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $text));
        [$start, $end] = $this->selection();
        array_splice($this->characters, $start, $end - $start, $added);
        $this->characters = self::split($this->text);
        $this->place(min(count($this->characters), $start + count($added)));
    }

    public function place(int $position, bool $isSelecting = false): void
    {
        $this->caret = max(0, min(count($this->characters), $position));
        $this->anchor = $isSelecting ? $this->anchor : $this->caret;
    }

    public function handle(Key $key): bool
    {
        $isSelecting = $key->hasShift;
        $byWord = $key->hasControl;
        [$start, $end] = $this->selection();
        $collapses = $this->hasSelection() && !$isSelecting && !$byWord;
        match ($key->symbol) {
            Key::LEFT => $this->place($collapses ? $start : ($byWord ? $this->wordStart() : $this->caret - 1), $isSelecting),
            Key::RIGHT => $this->place($collapses ? $end : ($byWord ? $this->wordEnd() : $this->caret + 1), $isSelecting),
            Key::HOME => $this->place(0, $isSelecting),
            Key::END => $this->place(count($this->characters), $isSelecting),
            Key::BACKSPACE => $this->erase($byWord ? $this->wordStart() : $this->caret - 1),
            Key::DELETE => $this->erase($byWord ? $this->wordEnd() : $this->caret + 1),
            default => $key->hasControl || $key->hasAlt || $key->text === '' ? null : $this->insert($key->text),
        };

        return in_array($key->symbol, [Key::BACKSPACE, Key::DELETE], true) || ($key->text !== '' && !$key->hasControl && !$key->hasAlt);
    }

    private function erase(int $to): void
    {
        if (!$this->hasSelection()) {
            $this->place($to, true);
        }
        $this->insert('');
    }

    private function wordStart(): int
    {
        $position = $this->caret;
        while ($position > 0 && !self::isWord($this->characters[$position - 1])) {
            $position--;
        }
        while ($position > 0 && self::isWord($this->characters[$position - 1])) {
            $position--;
        }

        return $position;
    }

    private function wordEnd(): int
    {
        $position = $this->caret;
        $count = count($this->characters);
        while ($position < $count && !self::isWord($this->characters[$position])) {
            $position++;
        }
        while ($position < $count && self::isWord($this->characters[$position])) {
            $position++;
        }

        return $position;
    }

    private static function isWord(string $character): bool
    {
        return preg_match('/^[\p{L}\p{N}_]/u', $character) === 1;
    }
}
