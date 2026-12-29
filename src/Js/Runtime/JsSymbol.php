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
    public const UNSCOPABLES = "\0@@unscopables";
    public const SPECIES = "\0@@species";
    public const IS_CONCAT_SPREADABLE = "\0@@isConcatSpreadable";
    public const MATCH = "\0@@match";
    public const MATCH_ALL = "\0@@matchAll";
    public const REPLACE = "\0@@replace";
    public const SEARCH = "\0@@search";
    public const SPLIT = "\0@@split";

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

    public function registeredName(): ?string
    {
        return str_starts_with($this->key, "\0@for:") ? $this->description : null;
    }

    public function describe(): string
    {
        return "Symbol({$this->description})";
    }
}
