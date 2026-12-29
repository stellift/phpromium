<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Closure;

final class OptimizationState
{
    private const MAX_DEOPTIMIZATIONS = 10;

    /** @var array<int|string,NativeCode> */
    public array $codes = [];
    /** @var array<int|string,array<int,int>> */
    public array $observedTypes = [];
    public ?Closure $fallback = null;
    public int $interpreterEntries = 0;
    public bool $isGeneric = false;
    private int $deoptimizations = 0;
    public private(set) bool $isDisabled = false;

    public function recordDeoptimization(): void
    {
        $this->codes = [];
        $this->isDisabled = $this->isDisabled || ++$this->deoptimizations >= self::MAX_DEOPTIMIZATIONS;
    }

    public function disable(): void
    {
        $this->codes = [];
        $this->isDisabled = true;
    }
}
