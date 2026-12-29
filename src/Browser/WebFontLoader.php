<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\FontFace;
use Phpromium\Css\UnicodeRanges;
use Phpromium\Dom\Node;
use Phpromium\Graphics\FaceTraits;
use Phpromium\Graphics\Font;
use Phpromium\Graphics\FontRequest;
use Phpromium\Graphics\OpenTypeFile;
use Phpromium\Graphics\WebFace;
use Phpromium\Graphics\WebFontRegistry;
use Phpromium\Net\NetworkException;
use Phpromium\Net\Transfer;
use RuntimeException;

final class WebFontLoader
{
    private const TIMEOUT = 5;
    private const SUPPORTED_FORMATS = ['', 'woff2', 'woff', 'woff2-variations', 'woff-variations', 'truetype', 'opentype', 'truetype-variations', 'opentype-variations'];
    private const VISIBLE_START = 33;

    /** @var array<string,true> */
    private array $settled = [];
    /** @var array<string,int> */
    private array $attempts = [];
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

    public function isWaiting(): bool
    {
        return $this->pending !== null && $this->pending !== [];
    }

    /** @param list<FontFace> $faces */
    public function collectLoaded(array $faces, Node $document, string $baseUrl): bool
    {
        if ($faces === []) {
            return false;
        }
        $this->pending ??= array_values(array_filter(self::neededFaces($faces, $document), fn(FontFace $face) => !isset($this->settled[self::key($face)])));
        $hasLoaded = false;
        $waiting = [];
        foreach ($this->pending as $face) {
            $state = $this->advance($face, $baseUrl);
            $hasLoaded = $hasLoaded || $state === true;
            if ($state === null) {
                $waiting[] = $face;
            } else {
                $this->settled[self::key($face)] = true;
            }
        }
        $this->pending = $waiting;

        return $hasLoaded;
    }

    private static function key(FontFace $face): string
    {
        return $face->family . '|' . $face->sources[0]['url'];
    }

    private function advance(FontFace $face, string $baseUrl): ?bool
    {
        $key = self::key($face);
        $sources = array_values(array_filter($face->sources, static fn(array $source) => in_array($source['format'], self::SUPPORTED_FORMATS, true)));
        while (($source = $sources[$this->attempts[$key] ?? 0] ?? null) !== null) {
            $transfer = $this->resources->start($baseUrl, $source['url'], self::TIMEOUT);
            if (!$transfer->isDone()) {
                return null;
            }
            if ($this->register($face, $transfer)) {
                return true;
            }
            $this->attempts[$key] = ($this->attempts[$key] ?? 0) + 1;
        }

        return false;
    }

    private function register(FontFace $face, Transfer $transfer): bool
    {
        try {
            if (!$transfer->hasSucceeded()) {
                throw $transfer->error ?? new NetworkException("HTTP {$transfer->response->status} at {$transfer->response->url}");
            }
            WebFontRegistry::add($face->family, new WebFace(new OpenTypeFile($transfer->response->body), FaceTraits::fromDescriptors($face->weight, $face->style, $face->stretch)));

            return true;
        } catch (RuntimeException $error) {
            fwrite(STDERR, "font: {$error->getMessage()}\n");

            return false;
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
        foreach ($usages as [$families, $weight, $slant, $stretch]) {
            foreach (explode(',', $families) as $family) {
                $candidates = $byFamily[WebFontRegistry::normalize($family)] ?? [];
                if ($candidates !== []) {
                    $needed += self::closestFaces($candidates, Font::numericWeight($weight), $slant !== 'normal', FontRequest::parseStretch($stretch));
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
    private static function closestFaces(array $faces, int $weight, bool $isItalic, float $stretch): array
    {
        $distances = array_map(static fn(FontFace $face) => FaceTraits::fromDescriptors($face->weight, $face->style, $face->stretch)->distance($weight, $isItalic, $stretch), $faces);
        $closest = [];
        foreach (array_keys($distances, min($distances), true) as $index) {
            $closest[spl_object_id($faces[$index])] = $faces[$index];
        }

        return $closest;
    }

    /**
     * @param array<string,array{string,string,string,string}> $usages
     * @param array<int,true> $codepoints
     */
    private static function collectUsage(Node $document, array &$usages, array &$codepoints): void
    {
        $texts = [];
        foreach ($document->composedDescendants() as $node) {
            foreach ([$node, $node->before ?? null, $node->after ?? null] as $styled) {
                $families = $styled->style['font-families'] ?? '';
                if ($families === '') {
                    continue;
                }
                $usage = [$families, $styled->style['font-weight'], $styled->style['font-style'], $styled->style['font-stretch'] ?? 'normal'];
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
