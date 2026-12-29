<?php

declare(strict_types=1);

namespace Phpromium\Layout\Markers;

use Phpromium\Dom\Node;
use Phpromium\Layout\Inline\InlineMetrics;
use Phpromium\Layout\TextStyle;
use Phpromium\Svg\Document;

final class MarkerSymbol
{
    private const BULLETS = ['disc' => true, 'circle' => true, 'square' => true];
    private const DISCLOSURES = [
        'disclosure-closed' => '<path d="M0 0L.84 .5L0 1Z"/>',
        'disclosure-open' => '<path d="M0 .1H1L.5 .94Z"/>',
    ];
    private const DISCLOSURE_SIZE = .66;
    private const DISCLOSURE_MARGIN = .4;
    private const OUTSIDE_PADDING = 8;
    private const MAX_DRAWINGS = 256;

    /** @var array<string,Node> */
    private static array $drawings = [];

    /**
     * @param float $size including the margin of one pixel around a bullet
     * @param float $bottom distance from the lower edge up to the baseline
     */
    private function __construct(
        public readonly float $size,
        public readonly float $bottom,
        public readonly float $marginLeft,
        public readonly float $marginRight,
        private readonly string $markup,
    ) {}

    /** @param array<string,mixed> $style */
    public static function of(array $style, InlineMetrics $metrics): ?self
    {
        $type = strtolower($style['list-style-type']);
        $color = 'rgba(' . implode(',', TextStyle::color($style)) . ')';
        if (isset(self::DISCLOSURES[$type])) {
            $size = $metrics->size * self::DISCLOSURE_SIZE;

            return new self($size, 0.0, 0.0, $metrics->size * self::DISCLOSURE_MARGIN, "viewBox=\"0 0 1 1\" fill=\"$color\">" . self::DISCLOSURES[$type]);
        }

        return isset(self::BULLETS[$type]) ? self::bullet($type, $color, $metrics) : null;
    }

    private static function bullet(string $type, string $color, InlineMetrics $metrics): self
    {
        $ascent = (int) $metrics->contentAscent;
        $extent = intdiv($ascent * 2, 3);
        $diameter = intdiv($extent + 1, 2);
        $top = intdiv(3 * ($ascent - $extent), 2);
        $size = $diameter + 2;
        $radius = $diameter / 2;
        $center = $radius + 1;
        $shape = match ($type) {
            'disc' => "fill=\"$color\"><circle cx=\"$center\" cy=\"$center\" r=\"$radius\"/>",
            'circle' => "fill=\"none\" stroke=\"$color\"><circle cx=\"$center\" cy=\"$center\" r=\"$radius\"/>",
            'square' => "fill=\"$color\"><path d=\"M1 1h{$diameter}v{$diameter}h-{$diameter}z\"/>",
        };

        return new self($size, $ascent - $top - $diameter - 1, -1.0, $metrics->size, "viewBox=\"0 0 $size $size\" $shape");
    }

    public static function outsideOffset(InlineMetrics $metrics): float
    {
        return intdiv((int) $metrics->contentAscent * 2, 3) + self::OUTSIDE_PADDING;
    }

    public function drawing(): Node
    {
        if (count(self::$drawings) > self::MAX_DRAWINGS) {
            self::$drawings = [];
        }

        return self::$drawings[$this->markup] ??= Document::parse("<svg xmlns=\"http://www.w3.org/2000/svg\" {$this->markup}</svg>")->root;
    }
}
