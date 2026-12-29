<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Browser\Key;
use Phpromium\Shell\Tabs\TabList;

final class Palette
{
    public const MAX_SUGGESTIONS = 6;

    public readonly TextField $field;
    public private(set) bool $isOpen = false;
    public private(set) bool $opensTab = false;
    /** @var list<Suggestion> */
    public private(set) array $suggestions = [];
    public private(set) int $selected = 0;
    private bool $isTyped = false;

    public function __construct(private readonly TabList $tabs, private readonly Visits $visits, public int $limit = self::MAX_SUGGESTIONS)
    {
        $this->field = new TextField();
    }

    public function open(string $text, bool $opensTab): void
    {
        $this->isOpen = true;
        $this->opensTab = $opensTab;
        $this->isTyped = false;
        $this->field->fill($text);
        $this->suggest();
    }

    public function close(): void
    {
        $this->isOpen = false;
    }

    private function suggest(): void
    {
        $this->suggestions = Suggestions::find($this->field->text, $this->isTyped, $this->tabs, $this->visits, $this->limit);
        $this->selected = $this->isTyped && $this->suggestions !== [] ? 0 : -1;
    }

    public function edit(Key $key): void
    {
        if ($this->field->handle($key)) {
            $this->isTyped = true;
            $this->suggest();
        }
    }

    public function paste(string $text): void
    {
        $this->field->insert(trim($text));
        $this->isTyped = true;
        $this->suggest();
    }

    public function select(int $index): void
    {
        $this->selected = max(-1, min(count($this->suggestions) - 1, $index));
    }

    public function step(int $direction): void
    {
        $count = count($this->suggestions);
        if ($count > 0) {
            $this->selected = $this->selected < 0 && $direction < 0 ? $count - 1 : ($this->selected + $direction + $count) % $count;
        }
    }

    public function choice(): ?Suggestion
    {
        return $this->suggestions[$this->selected] ?? null;
    }
}
