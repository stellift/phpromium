<?php

declare(strict_types=1);

namespace Phpromium\Shell\Start;

enum Swatch: string
{
    case Ice = 'ice';
    case Cobalt = 'cobalt';
    case Crimson = 'crimson';
    case Night = 'night';
    case Snow = 'snow';

    private const HOVERS = ['ice' => '#a3e1ff', 'cobalt' => '#1546d1', 'crimson' => '#c0163c', 'night' => '#1c2a4a', 'snow' => '#d5e4f3'];

    public function color(): string
    {
        return match ($this) {
            self::Ice => '#73d2ff',
            self::Cobalt => '#1e5bff',
            self::Crimson => '#e0244e',
            self::Night => '#070c18',
            self::Snow => '#f1f6fb',
        };
    }

    public function hover(): string
    {
        return self::HOVERS[$this->value];
    }

    public function ink(): string
    {
        return $this === self::Ice || $this === self::Snow ? '#070c18' : '#ffffff';
    }

    public function quietInk(): string
    {
        return match ($this) {
            self::Ice => '#24425c',
            self::Night => '#a9b9d3',
            self::Snow => '#4d5d78',
            default => '#ffffff',
        };
    }

    public static function stylesheet(): string
    {
        $rules = '';
        foreach (self::cases() as $swatch) {
            $rules .= ".$swatch->value{background:{$swatch->color()};color:{$swatch->ink()}}a.$swatch->value:hover,input.$swatch->value[type=submit]:hover{background:{$swatch->hover()}}"
                . ".$swatch->value::placeholder{color:{$swatch->quietInk()}}";
        }

        return $rules;
    }

    /** @return array{int,int,int,float} */
    public function channels(): array
    {
        [$red, $green, $blue] = sscanf($this->color(), '#%02x%02x%02x');

        return [$red, $green, $blue, 1.0];
    }
}
