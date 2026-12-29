<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Css\Splitter;
use Phpromium\Layout\StyleLength;

final class GridTrack
{
    public float $base = 0.0;
    public float $limit = INF;
    public bool $isCollapsed = false;
    private ?string $relativeSource = null;
    private float $fontSize = 0.0;

    public function __construct(
        public readonly TrackLimit $minimum,
        public readonly float $minimumValue,
        public readonly TrackLimit $maximum,
        public readonly float $maximumValue,
        public readonly bool $isAutoFit = false,
    ) {}

    public static function parse(string $source, float $fontSize, ?float $available, bool $isAutoFit = false): self
    {
        $track = self::create($source, $fontSize, $available, $isAutoFit);
        if ($available === null && str_contains($source, '%')) {
            $track->relativeSource = $source;
            $track->fontSize = $fontSize;
        }

        return $track;
    }

    public function isUnresolved(): bool
    {
        return $this->relativeSource !== null;
    }

    public function withAvailable(float $available): self
    {
        if ($this->relativeSource === null) {
            return $this;
        }
        $track = self::create($this->relativeSource, $this->fontSize, $available, $this->isAutoFit);
        $track->isCollapsed = $this->isCollapsed;

        return $track;
    }

    private static function create(string $source, float $fontSize, ?float $available, bool $isAutoFit): self
    {
        if (preg_match('/^minmax\((.*)\)$/is', $source, $match)) {
            [$minimum, $maximum] = Splitter::split($match[1], ',') + ['auto', 'auto'];
            [$minimumKind, $minimumValue] = self::limit($minimum, $fontSize, $available);
            if ($minimumKind === TrackLimit::Flexible) {
                [$minimumKind, $minimumValue] = [TrackLimit::Auto, 0.0];
            }

            return new self($minimumKind, $minimumValue, ...self::limit($maximum, $fontSize, $available), isAutoFit: $isAutoFit);
        }
        [$kind, $value] = self::limit($source, $fontSize, $available);
        $isIntrinsic = $kind === TrackLimit::Flexible || $kind === TrackLimit::FitContent;

        return new self($isIntrinsic ? TrackLimit::Auto : $kind, $isIntrinsic ? 0.0 : $value, $kind, $value, $isAutoFit);
    }

    /** @return array{TrackLimit,float} */
    private static function limit(string $source, float $fontSize, ?float $available): array
    {
        if (preg_match('/^([\d.]+)fr$/i', $source, $match)) {
            return [TrackLimit::Flexible, (float) $match[1]];
        }
        if (preg_match('/^fit-content\((.*)\)$/i', $source, $match)) {
            return [TrackLimit::FitContent, StyleLength::resolve($match[1], $fontSize, $available) ?? INF];
        }
        $length = StyleLength::resolve($source, $fontSize, $available);

        return match (true) {
            $length !== null => [TrackLimit::Fixed, max(0.0, $length)],
            $source === 'min-content' => [TrackLimit::MinContent, 0.0],
            $source === 'max-content' => [TrackLimit::MaxContent, 0.0],
            default => [TrackLimit::Auto, 0.0],
        };
    }

    public function isFlexible(): bool
    {
        return $this->maximum === TrackLimit::Flexible;
    }

    public function hasIntrinsicMinimum(): bool
    {
        return $this->minimum !== TrackLimit::Fixed;
    }

    public function definiteSize(): float
    {
        return match (true) {
            $this->maximum === TrackLimit::Fixed => max($this->maximumValue, $this->minimumValue),
            $this->minimum === TrackLimit::Fixed => $this->minimumValue,
            default => 0.0,
        };
    }
}
