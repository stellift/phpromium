<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

final class ListFormat
{
    private readonly string $language;
    private readonly string $type;
    private readonly string $style;

    public function __construct(public readonly string $locale, Options $options)
    {
        $this->language = Locales::language($locale);
        $this->type = $options->choice('type', ['conjunction', 'disjunction', 'unit'], 'conjunction');
        $this->style = $options->choice('style', ['long', 'short', 'narrow'], 'long');
    }

    /** @param list<string> $items */
    public function format(array $items): string
    {
        return implode('', array_column($this->formatToParts($items), 1));
    }

    /**
     * @param list<string> $items
     * @return list<array{string,string}>
     */
    public function formatToParts(array $items): array
    {
        $last = count($items) - 1;
        $parts = [];
        foreach ($items as $index => $item) {
            if ($index > 0) {
                $parts[] = ['literal', $index < $last ? ', ' : $this->lastSeparator($last === 1)];
            }
            $parts[] = ['element', $item];
        }

        return $parts;
    }

    private function lastSeparator(bool $isPair): string
    {
        if ($this->type === 'unit') {
            return ', ';
        }
        [$word, $comma] = LocaleData::LISTS[$this->language][$this->type];

        return ($isPair ? '' : $comma) . " $word ";
    }

    /** @return array<string,mixed> */
    public function resolvedOptions(): array
    {
        return ['locale' => $this->locale, 'type' => $this->type, 'style' => $this->style];
    }
}
