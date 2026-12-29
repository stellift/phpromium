<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Jit\Maglev\Input;
use Phpromium\Js\Jit\Maglev\Ir\TaggingConversion;

abstract class DeoptInfo
{
    /** @var list<Input> */
    public array $inputs = [];

    public function __construct(public readonly DeoptFrame $frame) {}

    public function resolveInputs(): void
    {
        $this->inputs = [];
        foreach ($this->frame->withParents() as $frame) {
            foreach ($frame->registers as $node) {
                $node = $node->resolve();
                $this->inputs[] = new Input($node instanceof TaggingConversion ? $node->input()->resolve() : $node);
            }
        }
    }
}
