<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

final class LineBreaker
{
    public const TOLERANCE = 0.02;

    /** @var list<InlineItem> */
    public private(set) array $line = [];
    public private(set) float $width = 0.0;
    public private(set) bool $hasContent = false;
    /** @var list<InlineItem> */
    private array $pending = [];
    private float $pendingWidth = 0.0;
    private ?InlineItem $space = null;
    /** @var list<InlineItem> */
    private array $segment = [];
    private float $segmentWidth = 0.0;
    private ?InlineItem $segmentContent = null;
    private ?int $trailingSpace = null;

    public function hasSegment(): bool
    {
        return $this->segmentContent !== null;
    }

    public function hasUncommittedItems(): bool
    {
        return $this->segment !== [] || $this->pending !== [];
    }

    public function segmentWidth(): float
    {
        return $this->segmentWidth;
    }

    public function occupiedWidth(): float
    {
        return $this->width + $this->pendingWidth + $this->segmentWidth;
    }

    public function add(InlineItem $item): void
    {
        $this->segment[] = $item;
        $this->segmentWidth += $item->width;
        if ($item->kind !== InlineKind::Open && $item->kind !== InlineKind::Absolute) {
            $this->segmentContent ??= $item;
            $this->trailingSpace = null;
        }
    }

    public function addUnbreakableSpace(InlineItem $item): void
    {
        if ($this->trailingSpace === null) {
            $this->trailingSpace = count($this->segment);
            $this->segment[] = $item;
            $this->segmentWidth += $item->width;
        }
    }

    public function addSpace(InlineItem $item): void
    {
        $isPreserved = $item->kind === InlineKind::PreservedSpace;
        if (!$isPreserved && ($this->space !== null || !$this->hasContent)) {
            $this->space = $this->space !== null && $item->wraps ? $item : $this->space;
            return;
        }
        $this->space = $item;
        $this->hasContent = true;
        $this->pending[] = $item;
        $this->pendingWidth += $item->width;
    }

    public function addClose(InlineItem $item): void
    {
        if ($this->segment !== []) {
            $this->segment[] = $item;
            $this->segmentWidth += $item->width;
        } elseif ($this->pending !== []) {
            $this->pending[] = $item;
            $this->pendingWidth += $item->width;
        } else {
            $this->line[] = $item;
            $this->width += $item->width;
        }
        $this->hasContent = $this->hasContent || $item->width > 0;
    }

    public function canBreakBeforeSegment(): bool
    {
        return $this->hasContent && ($this->space?->wraps ?? ($this->segmentContent->wraps || $this->segmentContent->breaksBefore));
    }

    public function overflows(float $available): bool
    {
        return $this->occupiedWidth() > $available + self::TOLERANCE;
    }

    public function commitSegment(): void
    {
        $trailing = $this->trailingSpace === null ? [] : array_splice($this->segment, $this->trailingSpace);
        array_push($this->line, ...$this->pending, ...$this->segment);
        $this->width += $this->pendingWidth + $this->segmentWidth;
        $this->hasContent = $this->hasContent || $this->segmentContent !== null;
        $this->resetPending();
        $this->resetSegment();
        if ($trailing !== []) {
            $this->pending = $trailing;
            $this->pendingWidth = array_sum(array_column($trailing, 'width'));
            $this->width -= $this->pendingWidth;
            $this->space = $trailing[0];
        }
    }

    /** @return list<InlineItem> */
    public function takeTrailingOpenings(): array
    {
        $start = count($this->segment);
        while ($this->segment[$start - 1]->kind === InlineKind::Open) {
            $this->segmentWidth -= $this->segment[--$start]->width;
        }

        return array_splice($this->segment, $start);
    }

    /** @return list<InlineItem> */
    public function takeSegment(): array
    {
        $segment = $this->segment;
        $this->resetSegment();

        return $segment;
    }

    public function endLine(): void
    {
        foreach ($this->pending as $item) {
            if ($item->kind !== InlineKind::Space) {
                $this->line[] = $item;
                $this->width += $item->kind === InlineKind::Close ? $item->width : 0.0;
            }
        }
        $this->resetPending();
    }

    public function startLine(): void
    {
        $this->line = [];
        $this->width = 0.0;
        $this->hasContent = false;
    }

    private function resetPending(): void
    {
        $this->pending = [];
        $this->pendingWidth = 0.0;
        $this->space = null;
    }

    private function resetSegment(): void
    {
        $this->segment = [];
        $this->segmentWidth = 0.0;
        $this->segmentContent = null;
        $this->trailingSpace = null;
    }
}
