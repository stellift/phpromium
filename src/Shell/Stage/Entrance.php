<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Icons\Mark;
use Phpromium\Shell\Start\Poster;
use Phpromium\Svg\Document;
use Phpromium\Svg\Drawing;

final class Entrance
{
    public const MOTION = 'entrance';
    public const DURATION = 0.55;
    private const DELAY = 0.18;
    private const DIRECTIONS = [[0, 1], [0, -1], [1, 0]];

    /** @var list<Drawing> */
    private array $pieces;

    /**
     * @param PixelBounds $area the tile, in page pixels
     * @param array{float,float,float,float} $mark the left, top, width and height of the finished mark
     */
    public function __construct(public readonly PixelBounds $area, private readonly array $mark, private readonly Poster $poster)
    {
        [, , $width, $height] = $mark;
        $this->pieces = array_map(
            static fn(Mark $piece) => Drawing::compile(Document::parse($piece->alone($poster->body, $poster->band, ''))->root, $width, $height),
            Mark::cases(),
        );
    }

    /** @return list<string> */
    public function rows(float $progress): array
    {
        $area = $this->area;
        $canvas = new Canvas($area->right - $area->left, $area->bottom - $area->top);
        $canvas->fillRect(0, 0, $canvas->width, $canvas->height, $this->poster->ground->channels());
        [$left, $top, $width, $height] = $this->mark;
        $time = 1 - (1 - $progress) ** (1 / 3);
        foreach ($this->pieces as $index => $piece) {
            $remaining = 1 - max(0.0, min(1.0, ($time - $index * self::DELAY) / (1 - 2 * self::DELAY)));
            $distance = $remaining ** 3;
            [$across, $down] = self::DIRECTIONS[$index];
            $piece->paint($canvas, $left - $area->left + $across * $distance * $width, $top - $area->top + $down * $distance * $height);
        }

        return $canvas->rows;
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    public function cover(array $rows, float $progress): array
    {
        foreach ($this->rows($progress) as $index => $row) {
            $y = $this->area->top + $index;
            if (isset($rows[$y])) {
                $rows[$y] = substr_replace($rows[$y], $row, $this->area->left * 4, strlen($row));
            }
        }

        return $rows;
    }
}
