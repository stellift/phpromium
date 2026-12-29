<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Pixels;
use Phpromium\Shell\Theme;

final class PageStage
{
    public const DISSOLVE = 'dissolve';
    public const VEIL = 'veil';
    private const EDGE_DENSITY = 0.3;
    private const EDGE_REACH = 0.14;
    private const NIGHT_TINT = [0, 4, 16, 1.0];
    private const VEIL_DARKNESS = 0.45;
    private const DARKNESS_STEPS = 32;
    private const CELL = 2;

    /** @var array<int,array{string,string}> */
    private static array $darkenings = [];
    /** @var list<string> */
    private array $current = [];
    /** @var list<string> */
    private array $previous = [];
    /** @var array<int,string> the bits that differ between the previous and the current page */
    private array $difference = [];
    /** @var list<string> */
    private array $covered = [];
    private string $coveredKey = '';
    private bool $isChanging = false;

    public function __construct(private readonly Motion $motion) {}

    /** @param list<string> $rows */
    public function show(array $rows): void
    {
        if ($this->isChanging && $this->current !== [] && count($rows) === count($this->current)) {
            $this->previous = $this->motion->isMoving(self::DISSOLVE) ? $this->dissolved() : $this->current;
            $this->motion->place(self::DISSOLVE, 0);
            $this->motion->animate(self::DISSOLVE, 1, Motion::SLOW);
        }
        $this->isChanging = false;
        $this->current = $rows;
        $this->difference = $this->motion->isMoving(self::DISSOLVE) ? self::compare($this->previous, $rows) : [];
        $this->coveredKey = '';
    }

    public function expectChange(): void
    {
        $this->isChanging = true;
    }

    public function isEmpty(): bool
    {
        return $this->current === [];
    }

    /** @return list<string> */
    public function rows(int $width, int $height, Theme $theme): array
    {
        $isDissolving = $this->motion->isMoving(self::DISSOLVE);
        $veil = $this->motion->value(self::VEIL);
        $key = "$width:$height:$veil:$theme->name";
        if ($veil > 0 && !$isDissolving && $key === $this->coveredKey) {
            return $this->covered;
        }
        $rows = match (true) {
            count($this->current) !== $height => Sky::rows($width, $height, $theme),
            $isDissolving => $this->dissolved(),
            default => $this->current,
        };
        $rows = Pixels::fitWidth($rows, $width);
        if ($veil <= 0) {
            $this->covered = [];
            $this->coveredKey = '';
            return $rows;
        }
        $this->coveredKey = $isDissolving ? '' : $key;

        return $this->covered = self::cover($rows, Theme::pixels($theme->veil, $width), $veil);
    }

    /**
     * @param list<string> $from
     * @param list<string> $to
     * @return array<int,string>
     */
    private static function compare(array $from, array $to): array
    {
        if (count($from) !== count($to) || strlen($from[0]) !== strlen($to[0])) {
            return [];
        }
        $difference = [];
        foreach ($to as $y => $row) {
            if ($from[$y] !== $row) {
                $difference[$y] = $from[$y] ^ $row;
            }
        }

        return $difference;
    }

    /** @return list<string> */
    private function dissolved(): array
    {
        $rows = $this->current;
        $hidden = Bayer::LEVELS - Bayer::level($this->motion->value(self::DISSOLVE));
        $width = intdiv(strlen($rows[0]), 4);
        foreach ($this->difference as $y => $difference) {
            if (strlen($difference) === strlen($rows[$y])) {
                $rows[$y] ^= $difference & Bayer::mask($hidden, $y, $width, self::CELL);
            }
        }

        return $rows;
    }

    /** @return array{string,string} */
    private static function darkening(int $step): array
    {
        $remaining = 1 - self::VEIL_DARKNESS * $step / self::DARKNESS_STEPS;

        return self::$darkenings[$step] ??= [
            implode('', array_map(chr(...), range(0, 255))),
            implode('', array_map(static fn(int $value) => chr((int) ($value * $remaining)), range(0, 255))),
        ];
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private static function cover(array $rows, string $color, float $share): array
    {
        $width = intdiv(strlen($color), 4);
        [$bytes, $darkened] = self::darkening((int) round($share * self::DARKNESS_STEPS));
        $height = count($rows);
        $tint = Theme::pixels(self::NIGHT_TINT, $width);
        foreach ($rows as $y => $row) {
            $row = strtr($row, $bytes, $darkened) | $tint;
            $nearness = max(0.0, 1 - min($y, $height - 1 - $y) / ($height * self::EDGE_REACH));
            $level = Bayer::level($share * self::EDGE_DENSITY * $nearness * $nearness);
            $rows[$y] = $level === 0 ? $row : Bayer::mix($row, $color, Bayer::mask($level, $y, $width, self::CELL));
        }

        return $rows;
    }
}
