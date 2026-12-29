<?php

declare(strict_types=1);

namespace Phpromium\Js\Modules;

use Phpromium\Js\Runtime\JsObject;

final class ModuleExports extends JsObject
{
    /** @var array<string,mixed> */
    private array $values = [];
    /** @var array<string,list<array{ModuleNamespace,string|int}>> */
    private array $targets = [];

    public function __construct()
    {
        parent::__construct(null);
    }

    public function set(string|int $key, mixed $value): bool
    {
        $this->values[$key] = $value;
        foreach ($this->targets[$key] ?? [] as [$namespace, $name]) {
            $namespace->publish($name, $value);
        }

        return true;
    }

    public function publishTo(ModuleNamespace $namespace, string|int $name, string $local): void
    {
        $this->targets[$local][] = [$namespace, $name];
        if (array_key_exists($local, $this->values)) {
            $namespace->publish($name, $this->values[$local]);
        }
    }
}
