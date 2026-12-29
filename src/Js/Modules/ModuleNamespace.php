<?php

declare(strict_types=1);

namespace Phpromium\Js\Modules;

use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;

final class ModuleNamespace extends JsObject
{
    /** @var array<string|int,true> */
    private array $names = [];

    public function __construct(private readonly Engine $engine)
    {
        parent::__construct(null);
        $this->define(JsSymbol::TO_STRING_TAG, 'Module', self::HIDDEN | self::READ_ONLY | self::LOCKED);
        $this->extensible = false;
    }

    public function className(): string
    {
        return 'Module';
    }

    /** @param list<string|int> $names */
    public function reserve(array $names): void
    {
        sort($names, SORT_STRING);
        $this->names = array_fill_keys($names, true);
        $this->flags += array_fill_keys($names, self::READ_ONLY | self::LOCKED);
    }

    public function publish(string|int $name, mixed $value): void
    {
        $this->properties[$name] = $value;
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if (isset($this->names[$key]) && !array_key_exists($key, $this->properties)) {
            $this->engine->throwError('ReferenceError', "Cannot access '$key' before initialization");
        }

        return $this->properties[$key] ?? null;
    }

    public function set(string|int $key, mixed $value): bool
    {
        return false;
    }

    public function hasOwn(string|int $key): bool
    {
        return isset($this->names[$key]) || parent::hasOwn($key);
    }

    public function ownKeys(): array
    {
        return [...array_keys($this->names), JsSymbol::TO_STRING_TAG];
    }
}
