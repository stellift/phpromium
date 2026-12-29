<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Iterator;

final class JsIterator extends JsObject
{
    private bool $started = false;

    public function __construct(?JsObject $prototype, private readonly Iterator $source)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'Iterator';
    }

    public function advance(): bool
    {
        if ($this->started) {
            $this->source->next();
        }
        $this->started = true;

        return $this->source->valid();
    }

    public function current(): mixed
    {
        return $this->source->current();
    }
}
