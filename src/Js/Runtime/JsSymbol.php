<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use WeakReference;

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

    private const REGISTERED = "\0@for:";

    /** @var array<string,WeakReference<JsSymbol>> */
    private static array $living = [];
    private static int $counter = 0;

    private function __construct(public readonly string $key, public readonly ?string $description)
    {
        self::$living[$key] = WeakReference::create($this);
    }

    public function __destruct()
    {
        unset(self::$living[$this->key]);
    }

    public static function create(?string $description): self
    {
        return new self("\0@" . ++self::$counter . ($description === null ? '' : ":$description"), $description);
    }

    public static function wellKnown(string $key): self
    {
        return self::fromKey($key);
    }

    public static function registered(string $name): self
    {
        return self::fromKey(self::REGISTERED . $name);
    }

    public static function fromKey(string $key): ?self
    {
        if (!str_starts_with($key, "\0@")) {
            return null;
        }
        $living = (self::$living[$key] ?? null)?->get();
        if ($living !== null) {
            return $living;
        }

        return new self($key, str_starts_with($key, "\0@@") ? 'Symbol.' . substr($key, 3) : explode(':', $key, 2)[1] ?? null);
    }

    public function registeredName(): ?string
    {
        return str_starts_with($this->key, self::REGISTERED) ? $this->description : null;
    }

    public function describe(): string
    {
        return "Symbol({$this->description})";
    }
}
