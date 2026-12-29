<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

final class ButtonLayout
{
    /** @param list<ToolbarControl> $buttons the window buttons from left to right */
    public function __construct(public readonly array $buttons = ToolbarControl::WINDOW, public readonly bool $isLeft = false) {}

    /** @param string $text the names left of the title, a colon, and the names right of it */
    public static function parse(string $text): self
    {
        [$left, $right] = array_map(self::buttons(...), explode(':', "$text:", 3));

        return count($left) > count($right) ? new self($left, true) : new self($right);
    }

    /** @return list<ToolbarControl> */
    private static function buttons(string $names): array
    {
        $buttons = array_filter(array_map(ToolbarControl::tryFrom(...), explode(',', $names)));

        return array_values(array_filter($buttons, static fn(ToolbarControl $button) => $button->isOfWindow()));
    }
}
