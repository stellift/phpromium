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

    public function __construct(public readonly string $baseUrl)
    {
        $this->id = self::$created++;
        $this->rules = new RuleIndex();
    }
}
