<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Jit\Codegen\Label;

final class EagerDeoptInfo extends DeoptInfo
{
    public readonly Label $entry;

    public function __construct(DeoptFrame $frame, public readonly DeoptimizeReason $reason)
    {
        parent::__construct($frame);
        $this->entry = new Label();
    }
}
