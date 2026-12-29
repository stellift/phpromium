<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Runtime\ScriptFunction;

final readonly class FrameTranslation
{
    /** @param array<int,int> $registers what TranslationArrayBuilder wrote about each live register */
    public function __construct(
        public ScriptFunction $function,
        public int $pc,
        public array $registers,
        public ?int $resultRegister,
        public bool $isLoopEntry,
        public ?int $scopeRegister,
        public int $handler,
        public bool $isConstructing,
        public bool $isSuperCall,
    ) {}
}
