<?php

declare(strict_types=1);

namespace Phpromium\Web\Storage;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\DomExceptions;

final class JsStorage extends JsObject
{
    public function __construct(?JsObject $prototype, public readonly StorageArea $area, private readonly Conversions $conversions, private readonly DomExceptions $exceptions)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'Storage';
    }

    private function isInherited(string|int $key): bool
    {
        return is_string($key) && (str_starts_with($key, "\0") || $this->prototype->has($key));
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        return $this->isInherited($key) ? parent::get($key, $receiver) : $this->area->items[$key] ?? null;
    }

    public function set(string|int $key, mixed $value): bool
    {
        if ($this->isInherited($key)) {
            return parent::set($key, $value);
        }
        $this->store((string) $key, $this->conversions->toString($value));

        return true;
    }

    public function store(string $key, string $value): void
    {
        if (!$this->area->put($key, $value)) {
            $this->exceptions->throw('QuotaExceededError', "Setting the value of '$key' exceeded the quota.");
        }
    }

    public function define(string|int $key, mixed $value, int $flags = 0): void
    {
        $this->set($key, $value);
    }

    public function hasOwn(string|int $key): bool
    {
        return isset($this->area->items[$key]);
    }

    public function delete(string|int $key): bool
    {
        $this->area->remove((string) $key);

        return true;
    }

    public function ownKeys(): array
    {
        return array_keys($this->area->items);
    }
}
