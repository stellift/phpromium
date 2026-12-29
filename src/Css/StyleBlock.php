<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class StyleBlock
{
    private static int $created = 0;

    public readonly int $id;
    /** @var ?list<Selector> */
    private ?array $selectors = null;
    private ?Declarations $declarations = null;

    /** @param list<ContainerQuery> $containerQueries */
    public function __construct(
        private readonly string $prelude,
        private readonly string $body,
        public readonly string $layer,
        private readonly string $baseUrl,
        public readonly array $containerQueries = [],
    ) {
        $this->id = self::$created++;
    }

    public function selector(int $index): ?Selector
    {
        $this->selectors ??= Selector::parseList($this->prelude) ?? [];

        return $this->selectors[$index] ?? null;
    }

    public function declarations(): Declarations
    {
        return $this->declarations ??= Declarations::parse($this->body, $this->baseUrl);
    }
}
