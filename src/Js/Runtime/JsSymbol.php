<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsSymbol
{
    public const ITERATOR = "\0@@iterator";
    public const ASYNC_ITERATOR = "\0@@asyncIterator";
    public const HAS_INSTANCE = "\0@@hasInstance";
    public const TO_PRIMITIVE = "\0@@toPrimitive";
    public const TO_STRING_TAG = "\0@@toStringTag";

    /** @var array<string,JsSymbol> */
    private static array $byKey = [];
    private static int $counter = 0;

    private function __construct(public readonly string $key, public readonly ?string $description)
    {
        self::$byKey[$key] = $this;
    }

    public static function create(?string $description): self
    {
        return new self("\0@" . ++self::$counter, $description);
    }

    public static function wellKnown(string $key): self
    {
        return self::$byKey[$key] ?? new self($key, 'Symbol.' . substr($key, 3));
    }

    public static function registered(string $name): self
    {
        return self::$byKey["\0@for:$name"] ?? new self("\0@for:$name", $name);
    }

    public static function fromKey(string $key): ?self
    {
        return self::$byKey[$key] ?? null;
    }

    public function describe(): string
    {
        return "Symbol({$this->description})";
    }
}
