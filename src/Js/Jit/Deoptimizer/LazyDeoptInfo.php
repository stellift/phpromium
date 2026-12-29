<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Runtime\ScriptFunction;

final class LazyDeoptInfo extends DeoptInfo
{
    public function __construct(DeoptFrame $frame, public readonly ?ScriptFunction $target = null)
    {
        parent::__construct($frame);
    }
}
