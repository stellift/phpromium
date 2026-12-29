<?php

declare(strict_types=1);

namespace Phpromium\Layout\Flex;

use Phpromium\Layout\Alignment;
use Phpromium\Layout\Box;
use Phpromium\Layout\BoxLayout;
use Phpromium\Layout\Constraints;
use Phpromium\Layout\ContentSpace;
use Phpromium\Layout\LayoutContext;

final class FlexItemFactory
{
    public function __construct(
        private readonly LayoutContext $context,
        private readonly BoxLayout $boxes,
        private readonly Box $container,
        private readonly ContentSpace $space,
        private readonly bool $isRow,
        private readonly bool $isSingleLine,
    ) {}

    public function create(Box $box): FlexItem
    {
        $width = $this->space->width;
        $horizontal = $box->margin('left', $width) + $box->margin('right', $width);
        $vertical = $box->margin('top', $width) + $box->margin('bottom', $width);
        $own = $box->style['align-self'] ?? 'auto';
        $alignment = $own === 'auto' ? $this->container->style['align-items'] ?? 'normal' : $own;
        [$base, $minimum, $maximum] = $this->isRow ? $this->rowSizes($box) : $this->columnSizes($box, $alignment, $horizontal);

        return new FlexItem(
            box: $box,
            base: $base,
            edges: $this->isRow ? $box->edges($width)->horizontal : $box->edges($width)->vertical,
            hypothetical: max($minimum, min($maximum, $base)),
            minimum: $minimum,
            maximum: $maximum,
            grow: (float) ($box->style['flex-grow'] ?? 0),
            shrink: (float) ($box->style['flex-shrink'] ?? 1),
            mainMargins: $this->isRow ? $horizontal : $vertical,
            crossMargins: $this->isRow ? $vertical : $horizontal,
            alignment: $alignment,
        );
    }

    /** @return array{float,float,float} */
    private function rowSizes(Box $box): array
    {
        $container = $this->space->width;
        $edges = $box->edges($container)->horizontal;
        $specified = $this->specifiedWidth($box, $edges);
        $base = $this->basis($box, $container, $edges) ?? (self::ignoresSize($box, $container) ? null : $specified) ?? $this->context->intrinsic->contentSizes($box)[1];
        $maximum = $this->keywordOrLength($box, 'max-width', $edges) ?? INF;
        $minimum = $this->keywordOrLength($box, 'min-width', $edges);
        if ($minimum === null) {
            $minimum = $box->isScrollContainer() ? $edges : min($this->context->intrinsic->contentSizes($box)[0], $specified ?? INF, $maximum);
        }

        return [$base, $minimum, max($minimum, $maximum)];
    }

    private function keywordOrLength(Box $box, string $property, float $edges): ?float
    {
        return match ($box->style[$property] ?? 'auto') {
            'auto', 'none' => null,
            'min-content' => $this->context->intrinsic->contentSizes($box)[0],
            'max-content', 'fit-content' => $this->context->intrinsic->contentSizes($box)[1],
            default => $box->borderBoxLength($property, $this->space->width, $edges),
        };
    }

    private function specifiedWidth(Box $box, float $edges): ?float
    {
        if ($box->isReplaced) {
            return $this->context->replaced->size($box, new Constraints($this->space->width, $this->space->percentageHeight))[0];
        }
        $width = $this->keywordOrLength($box, 'width', $edges);
        if ($width !== null || !isset($box->style['aspect-ratio'])) {
            return $width;
        }
        $ratio = $box->aspectRatio();
        $vertical = $box->edges($this->space->width)->vertical;
        $height = $box->borderBoxLength('height', $this->space->percentageHeight, $vertical);

        return $ratio === null || $height === null ? null : $height * $ratio;
    }

    private static function ignoresSize(Box $box, ?float $container): bool
    {
        $basis = $box->style['flex-basis'] ?? 'auto';

        return $basis === 'content' || ($container === null && str_contains($basis, '%'));
    }

    private static function hasHeightRules(Box $box): bool
    {
        $style = $box->style;

        return ($style['height'] ?? 'auto') !== 'auto' || ($style['min-height'] ?? 'auto') !== 'auto' || ($style['max-height'] ?? 'none') !== 'none';
    }

    private static function hasDefiniteBase(Box $box): bool
    {
        $basis = $box->style['flex-basis'] ?? 'auto';

        return $box->length($basis === 'auto' ? 'height' : 'flex-basis', null) !== null;
    }

    private function basis(Box $box, ?float $container, float $edges): ?float
    {
        $basis = $box->style['flex-basis'] ?? 'auto';

        return $basis === 'auto' || $basis === 'content' ? null : $box->borderBoxLength('flex-basis', $container, $edges);
    }

    /** @return array{float,float,float} */
    private function columnSizes(Box $box, string $alignment, float $margins): array
    {
        $container = $this->space->percentageHeight;
        $this->context->isHeightQueried = $this->context->isHeightQueried || str_contains($box->style['flex-basis'] ?? '', '%');
        $edges = $box->edges($this->space->width)->vertical;
        $specified = $box->borderBoxLength('height', $container, $edges);
        $base = $this->basis($box, $container, $edges) ?? (self::ignoresSize($box, $container) ? null : $specified);
        $maximum = $box->borderBoxLength('max-height', $container, $edges) ?? INF;
        $minimum = $box->borderBoxLength('min-height', $container, $edges);
        $needsContent = $base === null || ($minimum === null && !$box->isScrollContainer());
        $content = $needsContent ? $this->contentHeight($box, $alignment, $margins) : 0.0;
        $minimum ??= $box->isScrollContainer() ? $edges : min($content, $specified ?? INF, $maximum);

        return [$base ?? $content, $minimum, max($minimum, $maximum)];
    }

    private function contentHeight(Box $box, string $alignment, float $margins): float
    {
        $fragment = $this->boxes->layout($box, $this->columnConstraints($box, $alignment, $margins, null, self::hasHeightRules($box)));
        $fromRatio = $box->isReplaced || isset($box->style['aspect-ratio']);

        return $fromRatio ? $fragment->height : $fragment->naturalHeight;
    }

    public function columnConstraints(Box $box, string $alignment, float $margins, ?float $height, bool $ignoresHeight = false): Constraints
    {
        $container = $this->space->width;
        $isStretched = $this->isSingleLine && Alignment::stretches($alignment) && !$box->isReplaced
            && ($box->style['width'] ?? 'auto') === 'auto' && !$box->hasAutoMargin('left') && !$box->hasAutoMargin('right');
        $width = $isStretched ? $this->context->sizer->limitWidth($box, $container - $margins, $container, $box->edges($container)) : null;

        return new Constraints($container, $this->space->percentageHeight, $width, $height, !$isStretched, $ignoresHeight, null, $this->space->percentageHeight === null && !self::hasDefiniteBase($box));
    }
}
