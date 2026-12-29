<?php

declare(strict_types=1);

namespace Phpromium\Web\Events;

use Phpromium\Js\Runtime\JsObject;

final class JsEvent extends JsObject
{
    public const NONE = 0;
    public const CAPTURING = 1;
    public const AT_TARGET = 2;
    public const BUBBLING = 3;

    public bool $isTrusted = false;
    public bool $isDefaultPrevented = false;
    public bool $isPropagationStopped = false;
    public bool $isImmediatelyStopped = false;
    public bool $isDispatching = false;
    public bool $isPassive = false;
    public int $phase = self::NONE;
    public ?JsObject $target = null;
    public ?JsObject $currentTarget = null;
    /** @var list<EventPathStep> */
    public array $path = [];

    /** @param array<string,mixed> $details */
    public function __construct(?JsObject $prototype, public string $type, public array $details, public readonly float $timeStamp)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'Event';
    }

    public function is(string $flag): bool
    {
        return ($this->details[$flag] ?? false) === true;
    }

    public function preventDefault(): void
    {
        $this->isDefaultPrevented = $this->isDefaultPrevented || ($this->is('cancelable') && !$this->isPassive);
    }
}
