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

    /**
     * @param list<ContainerQuery> $containerQueries
     * @param list<string> $schemeQueries media queries that depend on the color scheme
     */
    public function __construct(
        private readonly string $prelude,
        private readonly string $body,
        public readonly string $layer,
        private readonly string $baseUrl,
        public readonly array $containerQueries = [],
        public readonly array $schemeQueries = [],
    ) {
        $this->id = self::$created++;
    }

    public function isActive(): bool
    {
        return array_all($this->schemeQueries, MediaQuery::matches(...));
    }

    public function selector(int $index): ?Selector
    {
        $this->selectors ??= Selector::parseList($this->prelude) ?? [];

        return $this->selectors[$index] ?? null;
    }

    public function mayMoveBoxes(): bool
    {
        $declarations = $this->declarations();

        return $declarations->reset !== null
            || !array_all($declarations->normal + $declarations->important, static fn(string|PendingValue $value, string $property) => StyleSnapshot::isPainted($property));
    }

    public function declarations(): Declarations
    {
        return $this->declarations ??= Declarations::parse($this->body, $this->baseUrl);
    }
}
