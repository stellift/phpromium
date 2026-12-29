<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Js\Runtime\JsObject;

final class JsEvent extends JsObject
{
    public bool $isDefaultPrevented = false;
    public bool $isPropagationStopped = false;
    public bool $isImmediatelyStopped = false;

    /** @param array<string,mixed> $details */
    public function __construct(?JsObject $prototype, public readonly string $type, array $details)
    {
        parent::__construct($prototype);
        $this->properties = $details + ['type' => $type, 'target' => null, 'currentTarget' => null, 'bubbles' => false, 'cancelable' => false, 'timeStamp' => microtime(true) * 1000];
    }

    public function className(): string
    {
        return 'Event';
    }

    public function bubbles(): bool
    {
        return $this->properties['bubbles'] === true;
    }
}
