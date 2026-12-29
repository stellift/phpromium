<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Css\Splitter;

final class GridTemplate
{
    private const MAX_REPETITIONS = 1000;

    /** @var list<GridTrack> */
    public private(set) array $tracks = [];
    /** @var array<string,list<int>> */
    public private(set) array $lines = [];
    public private(set) bool $isInherited = false;

    public function __construct(string $source, private readonly float $fontSize, private readonly ?float $available, private readonly float $gap, private readonly float $minimum = 0.0, private readonly float $maximum = INF)
    {
        if ($source === 'none' || $source === '' || str_starts_with($source, 'subgrid')) {
            return;
        }
        $tokens = self::tokenize($source);
        $fixedSize = $this->fixedSize($tokens);
        foreach ($tokens as $token) {
            if (preg_match('/^repeat\((.*)\)$/is', $token, $match)) {
                $this->addRepeat($match[1], $fixedSize);
            } else {
                $this->addToken($token, false);
            }
        }
    }

    public static function create(string $source, float $fontSize, ?float $available, float $gap, ?InheritedTracks $inherited, float $minimum = 0.0, float $maximum = INF): self
    {
        $template = new self($inherited === null ? $source : 'none', $fontSize, $available, $gap, $minimum, $maximum);
        if ($inherited !== null) {
            $template->isInherited = true;
            $template->tracks = array_map(static fn(float $size) => new GridTrack(TrackLimit::Fixed, $size, TrackLimit::Fixed, $size), $inherited->sizes);
            $template->lines = $inherited->lines;
            $template->nameInheritedLines(substr($source, strlen('subgrid')));
        }

        return $template;
    }

    private function nameInheritedLines(string $names): void
    {
        preg_match_all('/\[([^\]]*)\]/', $names, $groups);
        foreach (array_slice($groups[1], 0, count($this->tracks) + 1) as $line => $group) {
            foreach (preg_split('/\s+/', $group, -1, PREG_SPLIT_NO_EMPTY) as $name) {
                $this->nameLine($name, $line);
            }
        }
    }

    /** @return array{?int,int} */
    public function limit(?int $start, int $span): array
    {
        $count = count($this->tracks);
        if (!$this->isInherited) {
            return [$start, $span];
        }
        if ($start === null) {
            return [null, min($span, $count)];
        }
        $first = max(0, min($start, $count - 1));

        return [$first, max(1, min($start + $span, $count) - $first)];
    }

    /** @return list<string> */
    private static function tokenize(string $source): array
    {
        $source = preg_replace_callback('/\[([^\]]*)\]/', static fn(array $match) => ' [' . preg_replace('/\s+/', ',', trim($match[1])) . '] ', $source);

        return Splitter::split($source, ' ');
    }

    /** @param list<string> $tokens */
    private function fixedSize(array $tokens): float
    {
        $size = 0.0;
        foreach ($tokens as $token) {
            if ($token[0] !== '[' && !str_starts_with($token, 'repeat(')) {
                $size += GridTrack::parse($token, $this->fontSize, $this->available)->definiteSize() + $this->gap;
            }
        }

        return $size;
    }

    private function addRepeat(string $arguments, float $fixedSize): void
    {
        $parts = Splitter::split($arguments, ',');
        $count = strtolower(array_shift($parts) ?? '1');
        $tokens = self::tokenize(implode(',', $parts));
        $isAutomatic = $count === 'auto-fill' || $count === 'auto-fit';
        $repetitions = $isAutomatic ? $this->automaticRepetitions($tokens, $fixedSize) : (int) $count;
        for ($index = max(1, min(self::MAX_REPETITIONS, $repetitions)); $index > 0; $index--) {
            foreach ($tokens as $token) {
                $this->addToken($token, $count === 'auto-fit');
            }
        }
    }

    /** @param list<string> $tokens */
    private function automaticRepetitions(array $tokens, float $fixedSize): int
    {
        $size = $this->fixedSize($tokens);
        if ($size <= 0) {
            return 1;
        }
        $available = $this->available ?? ($this->maximum === INF ? null : $this->maximum);
        if ($available === null) {
            return (int) ceil(($this->minimum - $fixedSize + $this->gap - 0.01) / $size);
        }

        return (int) floor(($available - $fixedSize + $this->gap + 0.01) / $size);
    }

    private function addToken(string $token, bool $isAutoFit): void
    {
        if ($token[0] !== '[') {
            $this->tracks[] = GridTrack::parse($token, $this->fontSize, $this->available, $isAutoFit);
            return;
        }
        foreach (explode(',', trim($token, '[]')) as $name) {
            $this->lines[$name][] = count($this->tracks);
        }
    }

    public function nameLine(string $name, int $line): void
    {
        $this->lines[$name][] = $line;
        sort($this->lines[$name]);
    }
}
