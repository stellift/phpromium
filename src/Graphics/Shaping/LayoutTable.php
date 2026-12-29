<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Shaping;

use Phpromium\Graphics\BinaryReader;

final class LayoutTable
{
    private const PREFERRED_SCRIPTS = ['latn', 'DFLT'];

    public readonly BinaryReader $reader;

    public function __construct(private readonly string $data)
    {
        $this->reader = new BinaryReader($data);
    }

    /**
     * @return list<list<int>> subtable offsets of each lookup of the feature with the wanted type
     */
    public function lookups(string $feature, int $type, int $extensionType): array
    {
        $list = $this->reader->uint16At(8);
        $lookups = [];
        foreach ($this->lookupIndexes($feature) as $index) {
            $lookup = $list + $this->reader->uint16At($list + 2 + 2 * $index);
            $subtables = $this->subtables($lookup, $type, $extensionType);
            if ($subtables !== []) {
                $lookups[] = $subtables;
            }
        }

        return $lookups;
    }

    /** @return list<int> */
    private function subtables(int $lookup, int $type, int $extensionType): array
    {
        $lookupType = $this->reader->uint16At($lookup);
        $subtables = [];
        for ($index = 0, $count = $this->reader->uint16At($lookup + 4); $index < $count; $index++) {
            $subtable = $lookup + $this->reader->uint16At($lookup + 6 + 2 * $index);
            if ($lookupType === $type) {
                $subtables[] = $subtable;
            } elseif ($lookupType === $extensionType && $this->reader->uint16At($subtable + 2) === $type) {
                $subtables[] = $subtable + $this->reader->uint32At($subtable + 4);
            }
        }

        return $subtables;
    }

    /** @return list<int> */
    private function lookupIndexes(string $feature): array
    {
        $language = $this->defaultLanguage();
        if ($language === null) {
            return [];
        }
        $features = $this->reader->uint16At(6);
        $indexes = [];
        for ($index = 0, $count = $this->reader->uint16At($language + 4); $index < $count; $index++) {
            $record = $features + 2 + 6 * $this->reader->uint16At($language + 6 + 2 * $index);
            if (substr($this->data, $record, 4) !== $feature) {
                continue;
            }
            $table = $features + $this->reader->uint16At($record + 4);
            for ($lookup = 0, $lookupCount = $this->reader->uint16At($table + 2); $lookup < $lookupCount; $lookup++) {
                $indexes[$this->reader->uint16At($table + 4 + 2 * $lookup)] = true;
            }
        }
        ksort($indexes);

        return array_keys($indexes);
    }

    private function defaultLanguage(): ?int
    {
        $list = $this->reader->uint16At(4);
        $scripts = [];
        for ($index = 0, $count = $this->reader->uint16At($list); $index < $count; $index++) {
            $record = $list + 2 + 6 * $index;
            $scripts[substr($this->data, $record, 4)] = $list + $this->reader->uint16At($record + 4);
        }
        foreach ([...self::PREFERRED_SCRIPTS, ...array_keys($scripts)] as $tag) {
            $default = isset($scripts[$tag]) ? $this->reader->uint16At($scripts[$tag]) : 0;
            if ($default !== 0) {
                return $scripts[$tag] + $default;
            }
        }

        return null;
    }

    /** @return array<int,int> coverage index by glyph */
    public function coverage(int $offset): array
    {
        $count = $this->reader->uint16At($offset + 2);
        $indexes = [];
        if ($this->reader->uint16At($offset) === 1) {
            for ($index = 0; $index < $count; $index++) {
                $indexes[$this->reader->uint16At($offset + 4 + 2 * $index)] = $index;
            }

            return $indexes;
        }
        for ($range = 0; $range < $count; $range++) {
            $record = $offset + 4 + 6 * $range;
            $index = $this->reader->uint16At($record + 4);
            for ($glyph = $this->reader->uint16At($record), $last = $this->reader->uint16At($record + 2); $glyph <= $last; $glyph++) {
                $indexes[$glyph] = $index++;
            }
        }

        return $indexes;
    }

    /** @return array<int,int> class by glyph */
    public function classes(int $offset): array
    {
        $classes = [];
        if ($this->reader->uint16At($offset) === 1) {
            $first = $this->reader->uint16At($offset + 2);
            for ($index = 0, $count = $this->reader->uint16At($offset + 4); $index < $count; $index++) {
                $classes[$first + $index] = $this->reader->uint16At($offset + 6 + 2 * $index);
            }

            return $classes;
        }
        for ($range = 0, $count = $this->reader->uint16At($offset + 2); $range < $count; $range++) {
            $record = $offset + 4 + 6 * $range;
            $class = $this->reader->uint16At($record + 4);
            for ($glyph = $this->reader->uint16At($record), $last = $this->reader->uint16At($record + 2); $glyph <= $last; $glyph++) {
                $classes[$glyph] = $class;
            }
        }

        return $classes;
    }
}
