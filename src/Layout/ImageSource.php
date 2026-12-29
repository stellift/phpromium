<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Length;
use Phpromium\Css\MediaQuery;
use Phpromium\Css\Splitter;
use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;

final class ImageSource
{
    private const CANDIDATE = '/\s*([^\s,]\S*[^\s,]|[^\s,])(?:\s+([\d.]+)([wx]))?\s*(?:,|$)/';
    private const SIZE = '/^(.*?)\s*((?:calc|min|max|clamp)\(.*\)|[\d.]+[a-z]+|0)$/is';
    private const SUPPORTED_TYPE = '~^\s*(?:$|image/(?:png|apng|jpe?g|webp|gif|svg\+xml)\b)~i';
    private const FONT_SIZE = 16.0;

    private function __construct(public readonly string $reference, public readonly float $density) {}

    public static function of(Node $image): self
    {
        $source = trim($image->attribute('src') ?? '');
        $picture = $image->parent?->tag === 'picture' ? self::pictureSource($image->parent, $image) : null;
        $descriptor = $picture ?? $image;
        $candidates = $descriptor->attribute('srcset') ?? '';

        return $candidates === ''
            ? new self($source, 1.0)
            : self::choose(self::parseCandidates($candidates, $descriptor->attribute('sizes') ?? ''), $picture === null ? $source : '') ?? new self($source, 1.0);
    }

    /** @return list<string> other references for the same picture, for when the chosen one cannot be decoded */
    public static function alternatives(Node $image): array
    {
        $chosen = self::of($image)->reference;
        $references = [trim($image->attribute('src') ?? '')];
        $sources = $image->parent?->tag === 'picture' ? array_filter($image->parent->children, static fn(Node $child) => $child->tag === 'source') : [];
        foreach ([$image, ...$sources] as $descriptor) {
            foreach (self::parseCandidates($descriptor->attribute('srcset') ?? '', $descriptor->attribute('sizes') ?? '') as [$reference]) {
                $references[] = $reference;
            }
        }

        return array_values(array_diff(array_unique($references), [$chosen, '']));
    }

    private static function pictureSource(Node $picture, Node $image): ?Node
    {
        foreach ($picture->children as $child) {
            if ($child === $image) {
                return null;
            }
            if (
                $child->tag === 'source'
                && ($child->attribute('srcset') ?? '') !== ''
                && preg_match(self::SUPPORTED_TYPE, $child->attribute('type') ?? '')
                && MediaQuery::matches($child->attribute('media') ?? '')
            ) {
                return $child;
            }
        }

        return null;
    }

    /** @return list<array{string,float,bool}> */
    private static function parseCandidates(string $source, string $sizes): array
    {
        preg_match_all(self::CANDIDATE, $source, $matches, PREG_SET_ORDER);
        $slot = null;
        $candidates = [];
        foreach ($matches as $match) {
            $usesWidth = ($match[3] ?? '') === 'w';
            $density = (float) ($match[2] ?? 1);
            if ($usesWidth) {
                $density /= $slot ??= self::slotWidth($sizes);
            }
            if ($density > 0) {
                $candidates[] = [$match[1], $density, $usesWidth];
            }
        }

        return $candidates;
    }

    private static function slotWidth(string $sizes): float
    {
        foreach (Splitter::split($sizes, ',') as $size) {
            if (preg_match(self::SIZE, $size, $match) && MediaQuery::matches($match[1])) {
                return max(1.0, Length::resolve($match[2], self::FONT_SIZE, null) ?? Viewport::$width);
            }
        }

        return max(1.0, Viewport::$width);
    }

    /** @param list<array{string,float,bool}> $candidates */
    private static function choose(array $candidates, string $fallback): ?self
    {
        if ($fallback !== '' && !array_any($candidates, static fn(array $candidate) => $candidate[2] || $candidate[1] === 1.0)) {
            $candidates[] = [$fallback, 1.0, false];
        }
        $best = null;
        foreach ($candidates as [$reference, $density]) {
            $isBetter = $best === null || ($best->density < 1 ? $density > $best->density : $density >= 1 && $density < $best->density);
            $best = $isBetter ? new self($reference, $density) : $best;
        }

        return $best;
    }
}
