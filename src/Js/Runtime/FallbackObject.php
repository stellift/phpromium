<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Closure;

final class FallbackObject extends JsObject
{
    /** @param Closure(string): ?JsObject $lookUp called for the keys that no object of the prototype chain has */
    public function __construct(?JsObject $prototype, private readonly Closure $lookUp)
    {
        parent::__construct($prototype);
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        return parent::has($key) ? parent::get($key, $receiver ?? $this) : ($this->lookUp)((string) $key);
    }

    public function has(string|int $key): bool
    {
        return parent::has($key) || ($this->lookUp)((string) $key) !== null;
    }
}
