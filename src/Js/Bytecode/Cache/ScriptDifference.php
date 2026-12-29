<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

final readonly class ScriptDifference
{
    private const MAX_LINES = 16;
    private const MAX_COPIES = 4;
    private const MAX_LINE_LENGTH = 65_536;
    private const STRING = '"(?:[^"\\\\\n]++|\\\\.)*+"|\'(?:[^\'\\\\\n]++|\\\\.)*+\'';
    private const NUMBER = '-?+(?:0[xX][\da-fA-F]++|\d++(?:\.\d++)?+)(?![\w.])';
    private const LIST = '(?<list>\[(?:[\s,]++|' . self::NUMBER . '|' . self::STRING . '|(?&list))*+\])';
    private const CONSTANT = '~(?<=[=(,:?])(?:' . self::LIST . '|' . self::STRING . ')~';

    /** @param list<array{int,string,string}> $constants offset and text in the old source, text in the new source */
    private function __construct(public array $constants) {}

    /** @return ?self null unless the sources differ in nothing but strings and in lists of strings and numbers */
    public static function between(string $old, string $new): ?self
    {
        $oldLines = explode("\n", $old);
        $newLines = explode("\n", $new);
        if (count($oldLines) !== count($newLines)) {
            return null;
        }
        $constants = [];
        $changedCount = $offset = 0;
        foreach ($oldLines as $number => $line) {
            if ($line !== $newLines[$number]) {
                $found = ++$changedCount > self::MAX_LINES ? null : self::compareLines($line, $newLines[$number], $offset);
                if ($found === null) {
                    return null;
                }
                array_push($constants, ...$found);
            }
            $offset += strlen($line) + 1;
        }

        return array_all($constants, static fn(array $constant) => self::isOrdered($old, $constant[1])) ? new self($constants) : null;
    }

    /** @return bool whether code must use every copy of the constant in the order of the source */
    private static function isOrdered(string $source, string $constant): bool
    {
        $count = substr_count($source, $constant);
        $assignment = '~[;}\n][\w$.]++=' . preg_quote($constant, '~') . '(?:;|\.\w++\()~';

        return $count === 1 || ($count <= self::MAX_COPIES && preg_match_all($assignment, $source) === $count);
    }

    /** @return ?list<array{int,string,string}> */
    private static function compareLines(string $old, string $new, int $offset): ?array
    {
        if (strlen($old) > self::MAX_LINE_LENGTH || strlen($new) > self::MAX_LINE_LENGTH) {
            return null;
        }
        preg_match_all(self::CONSTANT, $old, $oldConstants, PREG_OFFSET_CAPTURE);
        preg_match_all(self::CONSTANT, $new, $newConstants);
        if (count($oldConstants[0]) !== count($newConstants[0]) || preg_replace(self::CONSTANT, '[]', $old) !== preg_replace(self::CONSTANT, '[]', $new)) {
            return null;
        }
        $changed = [];
        foreach ($oldConstants[0] as $index => [$text, $position]) {
            if ($text !== $newConstants[0][$index]) {
                $changed[] = [$offset + $position, $text, $newConstants[0][$index]];
            }
        }

        return $changed;
    }
}
