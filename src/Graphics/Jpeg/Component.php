<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class Component
{
    public int $blocksPerLine = 0;
    public int $blocksPerColumn = 0;
    public int $storedBlocksPerLine = 0;
    /** @var array<int,int|list<int>> */
    public array $blocks = [];
    public int $predictor = 0;
    public HuffmanTable $dcTable;
    public HuffmanTable $acTable;

    public function __construct(
        public readonly int $id,
        public readonly int $horizontalSampling,
        public readonly int $verticalSampling,
        public readonly int $quantizationId,
    ) {}
}
