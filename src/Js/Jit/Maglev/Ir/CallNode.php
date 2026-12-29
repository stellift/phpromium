<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

abstract class CallNode extends ValueNode
{
    /** @var array<int,true> keys of the values that this frame already keeps alive */
    public array $rooted = [];

    public function __construct(public readonly LazyDeoptInfo $lazyDeoptInfo, ValueNode ...$inputs)
    {
        parent::__construct(...$inputs);
    }

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Tagged;
    }

    public function isRequiredWhenUnused(): bool
    {
        return true;
    }

    public function expressionKey(): ?string
    {
        return null;
    }

    public function setValueLocationConstraints(): void
    {
        $this->defineAsFixed(Register::RETURN);
    }
}
