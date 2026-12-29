<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Runtime\JsObject;

final readonly class GlobalDependency implements Dependency
{
    public function __construct(private JsObject $global, private string $name, private mixed $value) {}

    public function holds(): bool
    {
        $current = $this->global->properties[$this->name] ?? null;

        return $current === $this->value || (is_float($current) && is_nan($current) && is_float($this->value) && is_nan($this->value));
    }
}
