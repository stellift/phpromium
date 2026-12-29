<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Dom\Node;
use Phpromium\Svg\Text\Character;
use Phpromium\Svg\Text\CharacterCollector;
use Phpromium\Svg\Text\TextBlock;
use Phpromium\Svg\Text\TextRun;
use Phpromium\Svg\Text\TextRunBuilder;
use Phpromium\Svg\Text\TextStyleResolver;

final class Compiler
{
    private const CONTAINERS = ['g', 'a', 'switch'];
    private const MAX_DEPTH = 32;
    private const MAX_ELEMENTS = 20_000;
    private const WHITE = [255, 255, 255, 1.0];
    private const REFERENCE = '/#([^)"\']+)/';

    /** @var list<Shape|TextRun> */
    private array $shapes = [];
    /** @var list<Node> */
    private array $activeMasks = [];
    private int $remainingElements = self::MAX_ELEMENTS;
    private readonly References $references;
    private readonly PaintResolver $paints;
    private ?TextStyleResolver $textStyles = null;
    private readonly float $viewWidth;
    private readonly float $viewHeight;

    private function __construct(private readonly Node $svg, private readonly float $width, private readonly float $height)
    {
        $viewBox = ViewBox::of($svg);
        $this->viewWidth = $viewBox->width ?? $width;
        $this->viewHeight = $viewBox->height ?? $height;
        $this->references = new References($svg);
        $this->paints = new PaintResolver($this->references, $this->viewWidth, $this->viewHeight);
    }

    /** @return list<Shape|TextRun> */
    public static function compile(Node $svg, float $width, float $height): array
    {
        $compiler = new self($svg, $width, $height);
        $style = StyleResolver::resolve($svg, StyleResolver::inheritedByRoot($svg));
        $matrix = ViewBox::of($svg)?->fit($width, $height, Attributes::get($svg, 'preserveAspectRatio') ?? '') ?? new Matrix();
        $compiler->addChildren($svg, new Context($matrix, $style, 1.0, []), 0);

        return $compiler->shapes;
    }

    private function addChildren(Node $node, Context $context, int $depth): void
    {
        foreach ($node->children as $child) {
            if ($child->isElement() && $depth < self::MAX_DEPTH && $this->remainingElements-- > 0) {
                $this->addElement($child, $context, $depth + 1);
            }
        }
    }

    private function addElement(Node $node, Context $parent, int $depth): void
    {
        $tag = strtolower($node->tag);
        $isShape = in_array($tag, ShapeGeometry::TAGS, true);
        if (!$isShape && $tag !== 'text' && $tag !== 'use' && $tag !== 'svg' && !in_array($tag, self::CONTAINERS, true)) {
            return;
        }
        $style = StyleResolver::resolve($node, $parent->style);
        $opacity = $parent->opacity * Numbers::fraction($style['opacity'] ?? null, 1);
        if (($style['display'] ?? '') === 'none' || $opacity <= 0) {
            return;
        }
        $matrix = $parent->matrix->multiply(TransformParser::parse($style['transform'] ?? ''));
        $context = new Context($matrix, $style, $opacity, $this->clips($style, $matrix, $parent, $depth));
        match (true) {
            $isShape => $this->addShape($node, $context),
            $tag === 'text' => $this->addText($node, $context),
            $tag === 'use' => $this->addReference($node, $context, $depth),
            $tag === 'svg' => $this->addViewport($node, $node, $context, $depth),
            default => $this->addChildren($node, $context, $depth),
        };
    }

    private function addReference(Node $use, Context $context, int $depth): void
    {
        $target = $this->references->target($use);
        if ($target === null || $target->contains($use)) {
            return;
        }
        $x = Numbers::length($use->attribute('x'), $this->viewWidth);
        $y = Numbers::length($use->attribute('y'), $this->viewHeight);
        $context = $context->withMatrix($context->matrix->multiply(Matrix::translation($x, $y)));
        if (in_array(strtolower($target->tag), ['symbol', 'svg'], true)) {
            $this->addViewport($target, $use, $context->withStyle(StyleResolver::resolve($target, $context->style)), $depth);
        } else {
            $this->addElement($target, $context, $depth + 1);
        }
    }

    private function addViewport(Node $node, Node $sizeSource, Context $context, int $depth): void
    {
        $width = Numbers::length($sizeSource->attribute('width') ?? $node->attribute('width') ?? '100%', $this->viewWidth);
        $height = Numbers::length($sizeSource->attribute('height') ?? $node->attribute('height') ?? '100%', $this->viewHeight);
        $origin = $node === $sizeSource
            ? Matrix::translation(Numbers::length($node->attribute('x'), $this->viewWidth), Numbers::length($node->attribute('y'), $this->viewHeight))
            : new Matrix();
        $fit = ViewBox::of($node)?->fit($width, $height, Attributes::get($node, 'preserveAspectRatio') ?? '') ?? new Matrix();
        $this->addChildren($node, $context->withMatrix($context->matrix->multiply($origin)->multiply($fit)), $depth);
    }

    private function addShape(Node $node, Context $context): void
    {
        $style = $context->style;
        if ($style['visibility'] !== 'visible') {
            return;
        }
        $subpaths = ShapeGeometry::build($node, $context->matrix, $this->viewWidth, $this->viewHeight);
        $contours = array_column($subpaths, 'points');
        if ($contours === []) {
            return;
        }
        $fill = $this->paints->resolve($style['fill'], $style, $context->matrix, $contours);
        if ($fill !== null) {
            $this->emit($contours, $fill, $context, 'fill-opacity', $style['fill-rule'] === 'evenodd');
        }
        $this->addStroke($subpaths, $contours, $context);
    }

    /**
     * @param list<Subpath> $subpaths
     * @param list<list<array{float,float}>> $box contours that relative gradients cover
     */
    private function addStroke(array $subpaths, array $box, Context $context): void
    {
        $style = $context->style;
        $stroke = $this->paints->resolve($style['stroke'], $style, $context->matrix, $box);
        $strokeStyle = $stroke === null ? null : StyleResolver::stroke($style, $context->matrix->meanScale(), hypot($this->viewWidth, $this->viewHeight) / M_SQRT2);
        if ($strokeStyle !== null) {
            $this->emit(Stroker::outline($subpaths, $strokeStyle), $stroke, $context, 'stroke-opacity', false);
        }
    }

    private function addText(Node $node, Context $context): void
    {
        $block = $this->textBlock($node, $context->style);
        $cells = $block->cells($context->matrix);
        foreach ($block->groups() as $characters) {
            $paint = $characters[0]->style->paint;
            if ($paint['visibility'] === 'visible') {
                $this->addCharacters($characters, $cells, $context->withStyle($paint));
            }
        }
    }

    /** @param array<string,string> $style */
    private function textBlock(Node $text, array $style): TextBlock
    {
        $this->textStyles ??= new TextStyleResolver($this->svg);
        $collector = new CharacterCollector($this->textStyles, $this->references, $this->viewWidth, $this->viewHeight);
        $collector->collect($text, $this->textStyles->ofText($text, $style));

        return TextBlock::arrange($collector);
    }

    /**
     * @param non-empty-list<Character> $characters
     * @param list<list<array{float,float}>> $cells
     */
    private function addCharacters(array $characters, array $cells, Context $context): void
    {
        $style = $context->style;
        $matrix = $context->matrix;
        $decoration = TextBlock::decoration($characters, $matrix);
        $fill = $this->paints->resolve($style['fill'], $style, $matrix, $cells);
        if ($fill !== null) {
            $this->emit(array_column($decoration, 'points'), $fill, $context, 'fill-opacity', false);
            $color = $fill->uniformColor();
            if ($color !== null && $context->clips === [] && $this->activeMasks === [] && $this->isInside($cells) && TextRunBuilder::accepts($matrix, $characters)) {
                $color[3] *= $context->opacity * Numbers::fraction($style['fill-opacity'], 1);
                array_push($this->shapes, ...TextRunBuilder::build($characters, $matrix, $color));
            } else {
                $this->emit(array_column(TextBlock::outlineOf($characters, $matrix), 'points'), $fill, $context, 'fill-opacity', false);
            }
        }
        if ($style['stroke'] !== 'none') {
            $this->addStroke([...$decoration, ...TextBlock::outlineOf($characters, $matrix)], $cells, $context);
        }
    }

    /** @param list<list<array{float,float}>> $contours */
    private function isInside(array $contours): bool
    {
        [$left, $top, $right, $bottom] = Contours::bounds($contours);

        return $left >= 0 && $top >= 0 && $right <= $this->width && $bottom <= $this->height;
    }

    /** @param list<list<array{float,float}>> $contours */
    private function emit(array $contours, Paint $paint, Context $context, string $opacityProperty, bool $isEvenOdd): void
    {
        $opacity = $context->opacity * Numbers::fraction($context->style[$opacityProperty], 1);
        $contours = Contours::clipToBox($contours, [0.0, 0.0, $this->width, $this->height]);
        $clips = [];
        foreach ($context->clips as $clip) {
            $box = $clip instanceof Clip ? Contours::asBox($clip->contours) : null;
            if ($box === null) {
                $clips[] = $clip;
            } else {
                $contours = Contours::clipToBox($contours, $box);
            }
        }
        if ($contours !== [] && $opacity > 0) {
            $this->shapes[] = new Shape($contours, $paint, $opacity, $isEvenOdd, $clips);
        }
    }

    /**
     * @param array<string,string> $style
     * @return list<Coverage>
     */
    private function clips(array $style, Matrix $matrix, Context $parent, int $depth): array
    {
        $clipPath = $this->referenced($style['clip-path'] ?? '', 'clippath');
        $mask = $this->referenced($style['mask'] ?? '', 'mask');

        return array_values(array_filter([
            ...$parent->clips,
            $clipPath === null || Attributes::get($clipPath, 'clipPathUnits') === 'objectBoundingBox' ? null : $this->clip($clipPath, $style, $matrix),
            $mask === null || in_array($mask, $this->activeMasks, true) || Attributes::get($mask, 'maskContentUnits') === 'objectBoundingBox' ? null : $this->mask($mask, $matrix, $depth),
        ]));
    }

    private function referenced(string $value, string $tag): ?Node
    {
        $node = preg_match(self::REFERENCE, $value, $match) ? $this->references->find($match[1]) : null;

        return $node !== null && strtolower($node->tag) === $tag ? $node : null;
    }

    private function mask(Node $mask, Matrix $matrix, int $depth): Coverage
    {
        $outer = $this->shapes;
        $this->shapes = [];
        $this->activeMasks[] = $mask;
        $style = StyleResolver::resolve($mask, StyleResolver::inheritedByRoot($mask));
        $this->addChildren($mask, new Context($matrix, $style, 1.0, []), $depth);
        $shapes = $this->shapes;
        $this->shapes = $outer;
        array_pop($this->activeMasks);
        if (str_contains($mask->attribute('style') ?? '', 'mask-type:alpha')) {
            $shapes = array_map(static fn(Shape $shape) => $shape->withPaint(new SolidPaint(self::WHITE)), $shapes);
        }
        $isPlain = count($shapes) === 1 && $shapes[0]->clips === [] && $shapes[0]->opacity === 1.0 && $shapes[0]->paint->uniformColor() === self::WHITE;

        return $isPlain ? new Clip($shapes[0]->contours, $shapes[0]->isEvenOdd) : new Mask($shapes);
    }

    /** @param array<string,string> $style */
    private function clip(Node $clipPath, array $style, Matrix $matrix): Clip
    {
        $matrix = $matrix->multiply(TransformParser::parse($clipPath->attribute('transform') ?? ''));
        $contours = [];
        $isEvenOdd = false;
        foreach ($clipPath->elements() as $child) {
            $childStyle = StyleResolver::resolve($child, $style);
            $isEvenOdd = $isEvenOdd || $childStyle['clip-rule'] === 'evenodd';
            $shape = strtolower($child->tag) === 'use' ? $this->references->target($child) ?? $child : $child;
            $childMatrix = $matrix->multiply(TransformParser::parse($childStyle['transform'] ?? ''));
            $subpaths = strtolower($shape->tag) === 'text'
                ? $this->textBlock($shape, $childStyle)->outline($childMatrix)
                : ShapeGeometry::build($shape, $childMatrix, $this->viewWidth, $this->viewHeight);
            array_push($contours, ...array_column($subpaths, 'points'));
        }

        return new Clip($contours, $isEvenOdd);
    }
}
