<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\IntrinsicSizer;

final class InlineIntrinsicSizer
{
    /**
     * @param list<InlineItem> $items
     * @return array{float,float}
     */
    public static function measure(array $items, IntrinsicSizer $intrinsic): array
    {
        $minimum = $maximum = $segment = $line = $space = $unbroken = 0.0;
        $hasContent = false;
        foreach ($items as $item) {
            switch ($item->kind) {
                case InlineKind::Word:
                    $minimum = max($minimum, $segment);
                    $segment = ($item->breaksBefore ? 0.0 : $segment + $unbroken) + $item->width;
                    $line += $space + $item->width;
                    $space = $unbroken = 0.0;
                    $hasContent = true;
                    break;
                case InlineKind::Run:
                    $minimum = max($minimum, $segment);
                    $segment = $item->run->widest;
                    $line += $space + $item->width;
                    $space = $unbroken = 0.0;
                    $hasContent = true;
                    break;
                case InlineKind::PreservedSpace:
                    $isBreakable = $item->box->style['white-space'] === 'break-spaces';
                    $minimum = max($minimum, $segment + ($isBreakable ? $item->width / max(1, strlen($item->text)) : 0.0));
                    $line += $space + $item->width;
                    $segment = $space = $unbroken = 0.0;
                    $hasContent = true;
                    break;
                case InlineKind::Open:
                case InlineKind::Close:
                    $segment += $item->width;
                    $line += $item->width;
                    break;
                case InlineKind::Space:
                    if ($item->wraps) {
                        $minimum = max($minimum, $segment);
                        $segment = $unbroken = 0.0;
                    } elseif ($hasContent && $space === 0.0) {
                        $unbroken = $item->width;
                    }
                    $space = $hasContent ? $item->width : 0.0;
                    break;
                case InlineKind::Atomic:
                case InlineKind::Floating:
                    [$boxMinimum, $boxMaximum] = $intrinsic->outerSizes($item->box);
                    $minimum = max($minimum, $segment, $boxMinimum);
                    $segment = $item->wraps ? 0.0 : $segment + $unbroken + $boxMinimum;
                    $line += $space + $boxMaximum;
                    $space = $unbroken = 0.0;
                    $hasContent = $hasContent || $item->kind === InlineKind::Atomic;
                    break;
                case InlineKind::LineBreak:
                    $minimum = max($minimum, $segment);
                    $maximum = max($maximum, $line);
                    $segment = $line = $space = $unbroken = 0.0;
                    $hasContent = false;
                    break;
                case InlineKind::Absolute:
                    break;
            }
        }
        $minimum = max($minimum, $segment);

        return [$minimum, max($maximum, $line, $minimum)];
    }
}
