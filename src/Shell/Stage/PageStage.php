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
    private const VEIL_STEPS = 24;
    private const CELL = 2;

    /** @var array<string,list<string>> */
    private static array $fades = [];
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
    private ?Entrance $entrance = null;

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

    public function changeAtOnce(): void
    {
        $this->isChanging = false;
        $this->motion->place(self::DISSOLVE, 1);
    }

    public function enter(Entrance $entrance): void
    {
        $this->entrance = $entrance;
        $this->motion->animate(Entrance::MOTION, 1, Entrance::DURATION);
    }

    /** @return ?array{list<string>,int,int} the only pixels that change now, with their place in the page */
    public function enteringRows(): ?array
    {
        if ($this->entrance === null || $this->motion->value(self::VEIL) > 0 || $this->motion->isMoving(self::DISSOLVE)) {
            return null;
        }
        $rows = $this->entrance->rows($this->motion->value(Entrance::MOTION));

        return [$rows, $this->entrance->area->left, $this->entrance->area->top];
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
        if ($veil > 0 && $this->entrance === null && !$isDissolving && $key === $this->coveredKey) {
            return $this->covered;
        }
        $rows = match (true) {
            count($this->current) !== $height => Sky::rows($width, $height, $theme),
            $isDissolving => $this->dissolved(),
            default => $this->current,
        };
        if ($this->entrance !== null) {
            $this->entrance = $this->motion->isMoving(Entrance::MOTION) ? $this->entrance : null;
            $rows = $this->entrance?->cover($rows, $this->motion->value(Entrance::MOTION)) ?? $rows;
        }
        $rows = Pixels::fitWidth($rows, $width);
        if ($veil <= 0) {
            $this->covered = [];
            $this->coveredKey = '';
            return $rows;
        }
        $this->coveredKey = $isDissolving ? '' : $key;

        return $this->covered = self::cover($rows, $veil, $theme->veil);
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

    /**
     * @param array{int,int,int,float} $veil
     * @return list<string> what each byte turns into, for blue, green and red
     */
    private static function fade(int $step, array $veil): array
    {
        $share = $veil[3] * $step / self::VEIL_STEPS;
        $fade = static fn(int $target) => implode('', array_map(static fn(int $value) => chr((int) round($value + ($target - $value) * $share)), range(0, 255)));

        return self::$fades[implode(',', [$step, ...$veil])] ??= [$fade($veil[2]), $fade($veil[1]), $fade($veil[0])];
    }

    /**
     * @param list<string> $rows
     * @param array{int,int,int,float} $veil
     * @return list<string>
     */
    private static function cover(array $rows, float $share, array $veil): array
    {
        [$blue, $green, $red] = self::fade((int) round($share * self::VEIL_STEPS), $veil);
        $bytes = implode('', array_map(chr(...), range(0, 255)));
        $count = intdiv(strlen($rows[0]), 4);
        [$blueMask, $greenMask, $redMask] = [str_repeat("\xff\0\0\0", $count), str_repeat("\0\xff\0\0", $count), str_repeat("\0\0\xff\0", $count)];
        $known = [];
        foreach ($rows as $y => $row) {
            $rows[$y] = $known[$row] ??= strtr($row, $bytes, $blue) & $blueMask | strtr($row, $bytes, $green) & $greenMask | strtr($row, $bytes, $red) & $redMask;
        }

        return $rows;
    }
}
