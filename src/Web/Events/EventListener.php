<?php

declare(strict_types=1);

namespace Phpromium\Web\Events;

use Phpromium\Js\Runtime\JsObject;

final class EventListener
{
    public bool $isRemoved = false;

    public function __construct(
        public JsObject $callback,
        public readonly bool $isCapture = false,
        public readonly bool $isOnce = false,
        public readonly bool $isPassive = false,
        public readonly bool $isHandler = false,
    ) {}
}
