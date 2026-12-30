<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Background;

use Phpromium\Js\Syntax\PreparsedFunction;
use Phpromium\Js\Syntax\Preparser;

final class ParallelPreparser
{
    private const PART_LENGTH = 200_000;
    private const SHORT_LENGTH = 5_000;
    private const LONGEST_PART = 1_200_000;
    private const TAIL_LENGTH = 500;
    private const FUNCTION_BORDER = '~\};\n(?=(?:(?:[\w$]+\.)?[\w$]+=)+(?:(?:async )?function\b|class\b))~';
    private const LINE_BORDER = '~;\n(?=(?:[\w$]+\.)*+[\w$]++[=(])~';
    private const LINES_PER_PART = 4;
    private const BLOCK_BORDER = '~;\n\}catch\(\w+\)\{[^\n]*\}\ntry\{~';

    /** @return ?array<int,PreparsedFunction> the same functions as a scan of the whole source finds, in another order */
    public static function scan(string $source, int $processCount): ?array
    {
        $ends = self::statementEnds($source, intdiv(strlen($source), self::PART_LENGTH));
        $preparser = $ends === [] ? null : Preparser::scanUntil($source, $ends[0]);
        if ($preparser === null) {
            return Preparser::scan($source);
        }
        $tasks = [];
        for ($process = 0; $process < min($processCount, count($ends) - 1); $process++) {
            $tasks[] = ForkedTask::start(static fn() => serialize(self::scanParts($source, $ends, $process, $processCount)));
        }
        $parts = [];
        foreach ($tasks as $task) {
            $parts += unserialize($task?->result() ?? '', ['allowed_classes' => [PreparsedFunction::class]]) ?: [];
        }
        $reached = $ends[0];
        foreach (array_slice($ends, 1) as $index => $end) {
            if ($reached >= $end) {
                continue;
            }
            [$reached, $statements] = $reached === $ends[$index] && isset($parts[$index]) ? $parts[$index] : [$end, null];
            if ($statements !== null) {
                $preparser->skipStatements($statements, $reached);
            } elseif (!$preparser->advance($end)) {
                $reached = -1;
            }
        }

        return $preparser->finish();
    }

    /**
     * @param list<int> $ends
     * @return array<int,array{int,array}> the end and what the preparser finds in every part that consists of whole statements
     */
    private static function scanParts(string $source, array $ends, int $first, int $step): array
    {
        $parts = [];
        $groups = self::groups($ends);
        for ($group = $first; $group < count($groups); $group += $step) {
            foreach ($groups[$group] as $index) {
                $start = $ends[$index];
                $following = array_filter(array_slice($ends, $index + 1), static fn(int $end) => $end - $start >= self::SHORT_LENGTH && $end - $start <= self::LONGEST_PART);
                $parts[$index] = Preparser::scanStatements($source, $start, $following);
                if ($parts[$index] !== null) {
                    break;
                }
            }
        }

        return array_filter($parts);
    }

    /**
     * @param list<int> $ends
     * @return list<list<int>> numbers of the ends that lie close together
     */
    private static function groups(array $ends): array
    {
        $groups = [];
        foreach ($ends as $index => $end) {
            if ($index > 0 && $end - $ends[$index - 1] < self::SHORT_LENGTH) {
                $groups[count($groups) - 1][] = $index;
            } else {
                $groups[] = [$index];
            }
        }

        return $groups;
    }

    /** @return list<int> offsets that probably lie between two statements, sorted */
    private static function statementEnds(string $source, int $partCount): array
    {
        if ($partCount < 2) {
            return [];
        }
        $partLength = intdiv(strlen($source), $partCount);
        preg_match_all(self::BLOCK_BORDER, $source, $matches, PREG_OFFSET_CAPTURE);
        $borders = array_map(static fn(array $match) => [$match[1] + 1, $match[1] + strrpos($match[0], "\n"), $match[1] + strlen($match[0])], $matches[0]);
        $ends = [];
        $next = $lastPart = 0;
        for ($part = 0; $part < $partCount; $part++) {
            if (preg_match(self::FUNCTION_BORDER, $source, $match, PREG_OFFSET_CAPTURE, $partLength * $part) !== 1 || $match[0][1] > $partLength * ($part + 1)) {
                array_push($ends, ...self::lineEnds($source, $partLength * $part));
                continue;
            }
            $end = $match[0][1] + 2;
            while (isset($borders[$next]) && $borders[$next][0] < $end) {
                $next++;
            }
            array_push($ends, $end, ...array_slice($borders[$next - 1] ?? [], 1), ...array_slice($borders[$next] ?? [], 0, 2));
        }
        foreach ($borders as [$end, $between]) {
            $part = intdiv($end, $partLength);
            if ($part > $lastPart) {
                array_push($ends, $end, $between);
                $lastPart = $part;
            }
        }
        $ends = [...$ends, ...self::lastStatementEnds($source)];
        sort($ends);

        return array_values(array_unique($ends));
    }

    /** @return list<int> */
    private static function lineEnds(string $source, int $offset): array
    {
        $ends = [];
        while (count($ends) < self::LINES_PER_PART && preg_match(self::LINE_BORDER, $source, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $ends[] = $offset = $match[0][1] + 1;
        }

        return $ends;
    }

    /** @return list<int> */
    private static function lastStatementEnds(string $source): array
    {
        $tail = max(0, strlen($source) - self::TAIL_LENGTH);
        preg_match_all('~;(?=\s*+\}(?:catch|\)))~', $source, $matches, PREG_OFFSET_CAPTURE, $tail);

        return array_map(static fn(array $match) => $match[1] + 1, $matches[0]);
    }
}
