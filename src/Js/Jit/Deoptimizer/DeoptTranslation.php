<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Runtime\ScriptFunction;

final readonly class DeoptTranslation
{
    /**
     * @param non-empty-list<FrameTranslation> $frames
     * @param list<mixed> $literals
     */
    public function __construct(
        public array $frames,
        public ?DeoptimizeReason $reason,
        public ?ScriptFunction $target,
        public array $literals,
    ) {}
}
