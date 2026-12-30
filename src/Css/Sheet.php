<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Sheet
{
    private static int $created = 0;

    public readonly int $id;
    public readonly RuleIndex $rules;
    /** @var list<ImportRule> */
    public array $imports = [];
    /** @var list<FontFace> */
    public array $fontFaces = [];
    /** @var array<string,Keyframes> */
    public array $keyframes = [];
    /** @var array<string,true> in order of appearance */
    public array $layers = [];
    /** @var array<string,RegisteredProperty> */
    public array $properties = [];

    /** @var list<Sheet> descriptors that depend on the color scheme */
    private array $variants = [];

    /** @param list<string> $schemeQueries */
    public function __construct(public readonly string $baseUrl, private readonly array $schemeQueries = [])
    {
        $this->id = self::$created++;
        $this->rules = new RuleIndex();
    }

    /** @param list<string> $schemeQueries */
    public function addVariant(array $schemeQueries): self
    {
        return $this->variants[] = new self($this->baseUrl, $schemeQueries);
    }

    public function hasRules(): bool
    {
        return !$this->rules->isEmpty() || $this->layers !== [];
    }

    /** @return non-empty-list<self> */
    public function withActiveVariants(): array
    {
        return [$this, ...array_filter($this->variants, static fn(self $variant) => array_all($variant->schemeQueries, MediaQuery::matches(...)))];
    }
}
