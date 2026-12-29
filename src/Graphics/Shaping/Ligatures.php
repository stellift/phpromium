<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Shaping;

final class Ligatures
{
    private const LIGATURE = 4;
    private const EXTENSION = 7;

    private readonly LayoutTable $table;
    /** @var list<list<array{int,array<int,int>}>> offset and coverage of the subtables of each lookup */
    private readonly array $lookups;

    public function __construct(string $data, string $feature)
    {
        $this->table = $table = new LayoutTable($data);
        $this->lookups = array_map(
            static fn(array $offsets) => array_map(static fn(int $offset) => [$offset, $table->coverage($offset + $table->reader->uint16At($offset + 2))], $offsets),
            $table->lookups($feature, self::LIGATURE, self::EXTENSION),
        );
    }

    /**
     * @param list<int> $glyphs
     * @return list<int>
     */
    public function apply(array $glyphs): array
    {
        foreach ($this->lookups as $subtables) {
            $joined = [];
            while ($glyphs !== []) {
                [$glyph, $length] = $this->match($subtables, $glyphs) ?? [$glyphs[0], 1];
                $joined[] = $glyph;
                $glyphs = array_slice($glyphs, $length);
            }
            $glyphs = $joined;
        }

        return $glyphs;
    }

    /**
     * @param list<array{int,array<int,int>}> $subtables
     * @param list<int> $glyphs
     * @return ?array{int,int}
     */
    private function match(array $subtables, array $glyphs): ?array
    {
        $reader = $this->table->reader;
        foreach ($subtables as [$offset, $coverage]) {
            if (!isset($coverage[$glyphs[0]])) {
                continue;
            }
            $set = $offset + $reader->uint16At($offset + 6 + 2 * $coverage[$glyphs[0]]);
            for ($index = 0, $count = $reader->uint16At($set); $index < $count; $index++) {
                $ligature = $set + $reader->uint16At($set + 2 + 2 * $index);
                $length = $reader->uint16At($ligature + 2);
                for ($component = 1; $component < $length && ($glyphs[$component] ?? null) === $reader->uint16At($ligature + 2 + 2 * $component); $component++);
                if ($component === $length) {
                    return [$reader->uint16At($ligature), $length];
                }
            }
        }

        return null;
    }
}
