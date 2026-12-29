<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsCollection extends JsObject
{
    /** @var array<string,array{mixed,mixed}> */
    public array $entries = [];

    public function __construct(?JsObject $prototype, private readonly string $className)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return $this->className;
    }

    public function put(mixed $key, mixed $value): void
    {
        $this->entries[self::identity($key)] = [$key, $value];
    }

    public function contains(mixed $key): bool
    {
        return isset($this->entries[self::identity($key)]);
    }

    public function lookup(mixed $key): mixed
    {
        return $this->entries[self::identity($key)][1] ?? null;
    }

    public function remove(mixed $key): bool
    {
        $identity = self::identity($key);
        $existed = isset($this->entries[$identity]);
        unset($this->entries[$identity]);

        return $existed;
    }

    private static function identity(mixed $key): string
    {
        return match (true) {
            is_string($key) => "s$key",
            is_int($key) => "n$key",
            is_float($key) && is_nan($key) => 'nan',
            is_float($key) => $key === floor($key) && abs($key) < 2 ** 53 ? 'n' . (int) $key : "f$key",
            is_bool($key) => $key ? 'true' : 'false',
            $key === null => 'undefined',
            default => 'o' . spl_object_id($key),
        };
    }
}
