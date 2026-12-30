<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Bytecode\Cache\CodeCache;

final class GarbageCollector
{
    private const MIN_GROWTH = 96 * 1024 * 1024;
    private const MAX_GROWTH = 256 * 1024 * 1024;
    private const FIRST_GROWTH = 512 * 1024 * 1024;
    private const GROWTH_FACTOR = 0.2;
    private const WORTHWHILE_FRACTION = 0.25;
    private const TIGHT_GROWTH = 24 * 1024 * 1024;
    private const TIGHT_FRACTION = 0.75;

    private int $threshold;
    private int $cycleThreshold;
    private int $growth = self::FIRST_GROWTH;
    private readonly int $comfortableSize;

    public function __construct(private readonly CodeCache $codeCache)
    {
        gc_disable();
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $this->comfortableSize = $limit > 0 ? (int) ($limit * self::TIGHT_FRACTION) : PHP_INT_MAX;
        $this->schedule();
        $this->scheduleCycles();
    }

    public function collectIfGrown(): void
    {
        if (memory_get_usage() > $this->threshold) {
            $this->codeCache->releaseUnusedInstructions();
            if (memory_get_usage() > $this->cycleThreshold) {
                $this->collectCycles();
            }
            gc_mem_caches();
            $this->schedule();
        }
    }

    private function collectCycles(): void
    {
        $before = memory_get_usage();
        gc_collect_cycles();
        $isWorthwhile = $before - memory_get_usage() >= $this->growth * self::WORTHWHILE_FRACTION;
        $this->growth = $isWorthwhile ? self::MIN_GROWTH : min($this->growth * 2, self::MAX_GROWTH);
        $this->scheduleCycles();
    }

    private function schedule(): void
    {
        $this->threshold = $this->thresholdAfter(self::MIN_GROWTH);
    }

    private function scheduleCycles(): void
    {
        $this->cycleThreshold = $this->thresholdAfter($this->growth);
    }

    private function thresholdAfter(int $growth): int
    {
        $used = memory_get_usage();
        $relaxed = $used + max($growth, (int) ($used * self::GROWTH_FACTOR));

        return max($used + self::TIGHT_GROWTH, min($relaxed, $this->comfortableSize));
    }
}
