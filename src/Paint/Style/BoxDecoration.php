<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;
use Phpromium\Layout\BoxGeometry;

final class BoxDecoration
{
    /**
     * @param list<Shadow> $shadows
     * @param list<BackgroundLayer> $layers
     * @param array{float,float,float,float} $borders
     * @param array{float,float,float,float} $paddings
     */
    private function __construct(
        public readonly ?CornerRadii $radii,
        public readonly array $shadows,
        public readonly array $layers,
        public readonly string $colorClip,
        public readonly array $borders,
        public readonly array $paddings,
        public readonly float $fontSize,
    ) {}

    /** @param array<string,mixed> $style */
    public static function fromStyle(array $style, BoxGeometry $box): ?self
    {
        $radii = CornerRadii::fromStyle($style);
        $fontSize = $style['font-size'];
        $shadows = isset($style['box-shadow']) ? Shadow::parseList($style['box-shadow'], $fontSize, $style['color']) : [];
        $layers = isset($style['background-image']) ? BackgroundLayer::fromStyle($style) : [];
        $clips = explode(',', $style['background-clip'] ?? 'border-box');
        $colorClip = trim($clips[count($clips) - 1]);
        if ($radii === null && $shadows === [] && $layers === [] && $colorClip === 'border-box') {
            return null;
        }

        return self::inBox($radii, $shadows, $layers, $colorClip, $style, $box);
    }

    /** @param array<string,mixed> $style */
    public static function ofMask(array $style, BoxGeometry $box): ?self
    {
        $layers = array_filter(BackgroundLayer::fromStyle($style, 'mask'), static fn(BackgroundLayer $layer) => !str_starts_with($layer->url ?? '', '#'));

        return $layers === [] ? null : self::inBox(null, [], array_values($layers), 'border-box', $style, $box);
    }

    /**
     * @param list<Shadow> $shadows
     * @param list<BackgroundLayer> $layers
     * @param array<string,mixed> $style
     */
    private static function inBox(?CornerRadii $radii, array $shadows, array $layers, string $colorClip, array $style, BoxGeometry $box): self
    {
        $fontSize = $style['font-size'];
        $padding = static fn(string $side) => max(0.0, Length::resolve($style["padding-$side"] ?? null, $fontSize, $box->width) ?? 0.0);

        return new self(
            $radii,
            $shadows,
            $layers,
            $colorClip,
            [$box->borderTop, $box->borderRight, $box->borderBottom, $box->borderLeft],
            [$padding('top'), $padding('right'), $padding('bottom'), $padding('left')],
            $fontSize,
        );
    }

    /** @param array<string,mixed> $style */
    public static function ofCanvas(array $style): ?self
    {
        $layers = isset($style['background-image']) ? BackgroundLayer::fromStyle($style) : [];
        $none = [0.0, 0.0, 0.0, 0.0];

        return $layers === [] ? null : new self(null, [], $layers, 'border-box', $none, $none, $style['font-size']);
    }

    public function clipsToText(): bool
    {
        return $this->colorClip === 'text' || array_any($this->layers, static fn(BackgroundLayer $layer) => $layer->clip === 'text');
    }

    /** @return array{float,float,float,float} */
    public function insets(string $boxName): array
    {
        return match ($boxName) {
            'padding-box' => $this->borders,
            'content-box' => array_map(static fn(float $border, float $padding) => $border + $padding, $this->borders, $this->paddings),
            default => [0.0, 0.0, 0.0, 0.0],
        };
    }
}
