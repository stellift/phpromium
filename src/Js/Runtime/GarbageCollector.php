<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Bytecode\Cache\CodeCache;

final class GarbageCollector
{
    private const MIN_GROWTH = 48 * 1024 * 1024;
    private const MAX_GROWTH = 256 * 1024 * 1024;
    private const GROWTH_FACTOR = 0.2;
    private const WORTHWHILE_FRACTION = 0.25;
    private const TIGHT_GROWTH = 24 * 1024 * 1024;
    private const TIGHT_FRACTION = 0.75;

    private int $threshold;
    private int $growth = self::MIN_GROWTH;
    private readonly int $comfortableSize;

    public function __construct(private readonly CodeCache $codeCache)
    {
        gc_disable();
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $this->comfortableSize = $limit > 0 ? (int) ($limit * self::TIGHT_FRACTION) : PHP_INT_MAX;
        $this->schedule();
    }

    public function collectIfGrown(): void
    {
        $before = memory_get_usage();
        if ($before > $this->threshold) {
            $this->codeCache->releaseUnusedInstructions();
            gc_collect_cycles();
            gc_mem_caches();
            $isWorthwhile = $before - memory_get_usage() >= $this->growth * self::WORTHWHILE_FRACTION;
            $this->growth = $isWorthwhile ? self::MIN_GROWTH : min($this->growth * 2, self::MAX_GROWTH);
            $this->schedule();
        }
    }

    private function schedule(): void
    {
        $used = memory_get_usage();
        $relaxed = $used + max($this->growth, (int) ($used * self::GROWTH_FACTOR));
        $this->threshold = max($used + self::TIGHT_GROWTH, min($relaxed, $this->comfortableSize));
    }
}
