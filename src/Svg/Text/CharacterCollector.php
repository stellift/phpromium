<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Dom\Node;
use Phpromium\Svg\Attributes;
use Phpromium\Svg\Matrix;
use Phpromium\Svg\Numbers;
use Phpromium\Svg\PathBuilder;
use Phpromium\Svg\PathParser;
use Phpromium\Svg\References;
use Phpromium\Svg\TransformParser;

final class CharacterCollector
{
    private const SPANS = ['tspan', 'a', 'textpath'];
    private const REPLACEMENT = "\u{fffd}";
    private const MAX_CHARACTERS = 20_000;
    private const MAX_DEPTH = 32;

    /** @var list<Character> */
    public array $characters = [];
    /** @var list<array{int,int,float,bool}> first character, end, wanted length and whether glyphs stretch, inner spans first */
    public array $lengths = [];
    private bool $endsWithSpace = true;

    public function __construct(
        private readonly TextStyleResolver $styles,
        private readonly References $references,
        private readonly float $viewWidth,
        private readonly float $viewHeight,
    ) {}

    public function collect(Node $text, TextStyle $style): void
    {
        $this->addElement($text, $style, 0);
        $last = array_key_last($this->characters);
        if ($last !== null && $this->endsWithSpace && !$this->characters[$last]->style->keepsSpaces) {
            array_pop($this->characters);
        }
    }

    private function addElement(Node $node, TextStyle $style, int $depth): void
    {
        $start = count($this->characters);
        foreach ($node->children as $child) {
            if ($child->tag === Node::TEXT) {
                $this->addText($child->text, $style);
            } elseif ($depth < self::MAX_DEPTH && in_array(strtolower($child->tag), self::SPANS, true) && ($child->style['display'] ?? $child->attribute('display')) !== 'none') {
                $this->addElement($child, $this->styles->ofSpan($child, $style), $depth + 1);
            }
        }
        $this->place($node, $style, $start);
        if (strtolower($node->tag) === 'textpath') {
            $this->follow($node, $style, $start);
        }
        $length = Attributes::get($node, 'textLength');
        if ($length !== null) {
            $this->lengths[] = [
                $start,
                count($this->characters),
                TextStyleResolver::length($length, $style->size, $this->viewWidth),
                Attributes::get($node, 'lengthAdjust') === 'spacingAndGlyphs',
            ];
        }
    }

    private function addText(string $text, TextStyle $style): void
    {
        $text = strtr($text, "\t\r\n\f", '    ');
        if (!$style->keepsSpaces) {
            $text = preg_replace('/ {2,}/', ' ', $text);
            $text = $this->endsWithSpace ? ltrim($text, ' ') : $text;
        }
        if ($text === '' || count($this->characters) >= self::MAX_CHARACTERS) {
            return;
        }
        foreach (self::split($text) as $part) {
            $this->characters[] = new Character($part, $style);
        }
        $this->endsWithSpace = str_ends_with($text, ' ');
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        if (preg_match('/[\x80-\xff]/', $text) !== 1) {
            return str_split($text);
        }
        $isValid = preg_match('//u', $text) === 1;
        preg_match_all('/\X/u', $isValid ? $text : preg_replace('/[\x80-\xff]+/', self::REPLACEMENT, $text), $matches);

        return $matches[0];
    }

    private function place(Node $node, TextStyle $style, int $start): void
    {
        $end = count($this->characters);
        $lists = [
            [$this->lengthList($node, 'x', $style, $this->viewWidth), 'absoluteX'],
            [$this->lengthList($node, 'y', $style, $this->viewHeight), 'absoluteY'],
        ];
        foreach ($lists as [$values, $property]) {
            foreach ($values as $index => $value) {
                if ($start + $index < $end) {
                    $this->characters[$start + $index]->$property ??= $value;
                }
            }
        }
        foreach ([['dx', $this->viewWidth, 'offsetX'], ['dy', $this->viewHeight, 'offsetY']] as [$name, $base, $property]) {
            foreach ($this->lengthList($node, $name, $style, $base) as $index => $value) {
                if ($start + $index < $end) {
                    $this->characters[$start + $index]->$property = $this->characters[$start + $index]->$property ?: $value;
                }
            }
        }
        $rotations = Numbers::parseList($node->attribute('rotate') ?? '');
        for ($index = $rotations === [] ? $end : $start; $index < $end; $index++) {
            $this->characters[$index]->rotation = $this->characters[$index]->rotation ?: $rotations[$index - $start] ?? array_last($rotations);
        }
    }

    /** @return list<float> */
    private function lengthList(Node $node, string $name, TextStyle $style, float $base): array
    {
        $source = trim($node->attribute($name) ?? '');

        return $source === '' ? [] : array_map(
            static fn(string $value) => TextStyleResolver::length($value, $style->size, $base),
            preg_split('/\s*,\s*|\s+/', $source, -1, PREG_SPLIT_NO_EMPTY),
        );
    }

    private function follow(Node $node, TextStyle $style, int $start): void
    {
        $path = $this->references->target($node);
        if ($path === null || strtolower($path->tag) !== 'path') {
            array_splice($this->characters, $start);

            return;
        }
        $builder = new PathBuilder(TransformParser::parse($path->attribute('transform') ?? '') ?? new Matrix());
        PathParser::build($path->attribute('d') ?? '', $builder);
        $track = new PathTrack($builder->finish());
        $offset = TextStyleResolver::length(Attributes::get($node, 'startOffset') ?? '0', $style->size, $track->length);
        foreach (array_slice($this->characters, $start) as $index => $character) {
            $character->track = $track;
            $character->trackStart = $index === 0 ? $offset : null;
        }
    }
}
