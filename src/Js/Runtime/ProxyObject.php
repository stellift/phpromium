<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

interface ProxyObject
{
    public function target(): JsObject;

    public function revoke(): void;

    public function storeOwn(string|int $key, mixed $value): bool;

    public function describeOwn(string|int $key): ?JsObject;

    public function defineOwn(string|int $key, JsObject $descriptor): bool;
}
