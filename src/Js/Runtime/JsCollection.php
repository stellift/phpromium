<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Generator;

final class JsCollection extends JsObject
{
    /** @var array<string,array{mixed,mixed,int}> */
    private array $entries = [];
    private int $serial = 0;

    public function __construct(?JsObject $prototype, private readonly string $className)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return $this->className;
    }

    public function count(): int
    {
        return count($this->entries);
    }

    public function clear(): void
    {
        $this->entries = [];
    }

    public function put(mixed $key, mixed $value): void
    {
        $identity = self::identity($key);
        $this->entries[$identity] = [$key === -0.0 ? 0 : $key, $value, $this->entries[$identity][2] ?? ++$this->serial];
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

    /** @return Generator<int,array{mixed,mixed}> */
    public function visit(): Generator
    {
        $last = 0;
        do {
            $previous = $last;
            foreach ($this->entries as $identity => [, , $serial]) {
                $entry = $this->entries[$identity] ?? null;
                if ($serial > $last && $entry !== null && $entry[2] === $serial) {
                    $last = $serial;
                    yield [$entry[0], $entry[1]];
                }
            }
        } while ($last !== $previous && $this->serial > $last);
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
            $key instanceof JsBigInt => "b{$key->toString()}",
            default => 'o' . spl_object_id($key),
        };
    }
}
