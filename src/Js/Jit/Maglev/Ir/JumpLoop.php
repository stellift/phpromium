<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\Input;

final class JumpLoop extends UnconditionalControlNode
{
    /** @var list<Input> */
    public array $usedNodeInputs = [];
}
