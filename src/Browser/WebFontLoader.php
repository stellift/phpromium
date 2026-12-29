<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\FontFace;
use Phpromium\Css\UnicodeRanges;
use Phpromium\Dom\Node;
use Phpromium\Graphics\FaceTraits;
use Phpromium\Graphics\Font;
use Phpromium\Graphics\OpenTypeFile;
use Phpromium\Graphics\WebFace;
use Phpromium\Graphics\WebFontRegistry;
use RuntimeException;

final class WebFontLoader
{
    private const TIMEOUT = 5;
    private const SUPPORTED_FORMATS = ['', 'woff2', 'woff', 'woff2-variations', 'woff-variations', 'truetype', 'opentype', 'truetype-variations', 'opentype-variations'];
    private const VISIBLE_START = 33;

    /** @var array<string,true> */
    private array $requested = [];
    /** @var ?list<FontFace> */
    private ?array $pending = null;

    public function __construct(private readonly ResourceLoader $resources)
    {
        WebFontRegistry::clear();
    }

    public function forgetPlan(): void
    {
        $this->pending = null;
    }

    /** @param list<FontFace> $faces */
    public function loadNext(array $faces, Node $document, string $baseUrl): bool
    {
        if ($faces === []) {
            return false;
        }
        $this->pending ??= self::neededFaces($faces, $document);
        while (($face = array_shift($this->pending)) !== null) {
            $key = $face->family . '|' . $face->sources[0]['url'];
            if (!isset($this->requested[$key])) {
                $this->requested[$key] = true;
                $this->load($face, $baseUrl);
                return true;
            }
        }

        return false;
    }

    private function load(FontFace $face, string $baseUrl): void
    {
        foreach ($face->sources as ['url' => $url, 'format' => $format]) {
            if (!in_array($format, self::SUPPORTED_FORMATS, true)) {
                continue;
            }
            try {
                $file = new OpenTypeFile($this->resources->load($baseUrl, $url, self::TIMEOUT)->body);
                WebFontRegistry::add($face->family, new WebFace($file, FaceTraits::fromDescriptors($face->weight, $face->style)));
                return;
            } catch (RuntimeException $error) {
                fwrite(STDERR, "font: {$error->getMessage()}\n");
            }
        }
    }

    /**
     * @param list<FontFace> $faces
     * @return list<FontFace>
     */
    private static function neededFaces(array $faces, Node $document): array
    {
        $byFamily = [];
        foreach ($faces as $face) {
            $byFamily[WebFontRegistry::normalize($face->family)][] = $face;
        }
        $usages = $codepoints = [];
        self::collectUsage($document, $usages, $codepoints);
        $needed = [];
        foreach ($usages as [$families, $weight, $slant]) {
            foreach (explode(',', $families) as $family) {
                $candidates = $byFamily[WebFontRegistry::normalize($family)] ?? [];
                if ($candidates !== []) {
                    $needed += self::closestFaces($candidates, Font::numericWeight($weight), $slant !== 'normal');
                    break;
                }
            }
        }

        return array_values(array_filter($needed, static fn(FontFace $face) => UnicodeRanges::includeAny($face->unicodeRange, $codepoints)));
    }

    /**
     * @param list<FontFace> $faces
     * @return array<int,FontFace>
     */
    private static function closestFaces(array $faces, int $weight, bool $isItalic): array
    {
        $distances = array_map(static fn(FontFace $face) => FaceTraits::fromDescriptors($face->weight, $face->style)->distance($weight, $isItalic), $faces);
        $closest = [];
        foreach (array_keys($distances, min($distances), true) as $index) {
            $closest[spl_object_id($faces[$index])] = $faces[$index];
        }

        return $closest;
    }

    /**
     * @param array<string,array{string,string,string}> $usages
     * @param array<int,true> $codepoints
     */
    private static function collectUsage(Node $document, array &$usages, array &$codepoints): void
    {
        $texts = [];
        foreach ($document->descendants() as $node) {
            foreach ([$node, $node->before ?? null, $node->after ?? null] as $styled) {
                $families = $styled->style['font-families'] ?? '';
                if ($families === '') {
                    continue;
                }
                $usage = [$families, $styled->style['font-weight'], $styled->style['font-style']];
                $usages[implode('|', $usage)] = $usage;
                $texts[] = $styled === $node && $node->tag === Node::TEXT ? $node->text : ($styled === $node ? '' : $styled->textContent());
            }
        }
        foreach (array_unique(preg_split('//u', implode('', $texts), -1, PREG_SPLIT_NO_EMPTY) ?: []) as $character) {
            $codepoint = Font::chars($character)[0];
            if ($codepoint >= self::VISIBLE_START) {
                $codepoints[$codepoint] = true;
            }
        }
    }
}
