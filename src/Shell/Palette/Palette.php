<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Browser\Key;
use Phpromium\Net\Url;
use Phpromium\Platform\Display;
use Phpromium\Shell\Tabs\TabList;

final class Palette
{
    public const MAX_SUGGESTIONS = 6;

    public readonly TextField $field;
    public private(set) bool $isOpen = false;
    /** @var list<Suggestion> */
    public private(set) array $suggestions = [];
    public private(set) int $selected = 0;
    public private(set) bool $isTyped = false;
    private bool $isListed = false;

    public function __construct(private readonly TabList $tabs, private readonly Visits $visits, public int $limit = self::MAX_SUGGESTIONS)
    {
        $this->field = new TextField();
    }

    public function open(string $text, bool $isListed = true): void
    {
        $this->isListed = $isListed;
        $this->isOpen = true;
        $this->isTyped = false;
        $this->field->fill($text);
        $this->suggest();
    }

    public function close(): void
    {
        $this->isOpen = false;
    }

    public function hasList(): bool
    {
        return $this->isOpen && $this->isListed && $this->suggestions !== [];
    }

    private function suggest(): void
    {
        $this->suggestions = Suggestions::find($this->field->text, $this->isTyped, $this->tabs, $this->visits, $this->limit);
        $this->selected = $this->isTyped && $this->suggestions !== [] && trim($this->field->text) !== '' ? 0 : -1;
    }

    public function type(Key $key, ?Display $display): void
    {
        match (true) {
            $key->hasControl && $key->is('a') => $this->field->selectAll(),
            $key->hasControl && $key->is('v') => $display?->requestClipboard(),
            $key->hasControl && $key->is('c') => $this->copy($display),
            $key->hasControl && $key->is('x') => $this->copy($display) && $this->edit(new Key(Key::DELETE, 0)),
            default => $this->edit($key),
        };
    }

    private function copy(?Display $display): bool
    {
        if ($this->field->hasSelection()) {
            $display?->offerClipboard($this->field->selectedText());
        }

        return $this->field->hasSelection();
    }

    private function edit(Key $key): void
    {
        if ($this->field->handle($key)) {
            $this->change();
        }
    }

    private function change(): void
    {
        $this->isTyped = $this->isListed = true;
        $this->suggest();
    }

    public function paste(string $text): void
    {
        $this->field->insert(trim($text));
        $this->change();
    }

    public function select(int $index): void
    {
        $this->selected = max(-1, min(count($this->suggestions) - 1, $index));
    }

    public function step(int $direction): void
    {
        $count = count($this->suggestions);
        if (!$this->isListed) {
            $this->isListed = true;
        } elseif ($count > 0) {
            $this->selected = $this->selected < 0 && $direction < 0 ? $count - 1 : ($this->selected + $direction + $count) % $count;
        }
    }

    /** @return ?array{string,?int} the address to open and the tab that already shows it */
    public function destination(): ?array
    {
        $choice = $this->suggestions[$this->selected] ?? null;
        $text = trim($this->field->text);

        return match (true) {
            $choice !== null => [$choice->url, $choice->tab],
            $text !== '' => [Url::fromUserInput($text), null],
            default => null,
        };
    }
}
