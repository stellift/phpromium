<?php

declare(strict_types=1);

namespace Phpromium\Web\Events;

use Phpromium\Js\Runtime\JsObject;

final readonly class EventPathStep
{
    public function __construct(public JsObject $current, public JsObject $target, public mixed $relatedTarget) {}
}
