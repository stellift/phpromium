<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class StyleRecord
{
    public static int $created = 0;

    /** @var array<string,StyleRecord> */
    public array $children = [];
    /** @var array<string,mixed> */
    public readonly array $inherited;
    /** @var array<string,mixed> */
    public readonly array $textStyle;

    /** @param array<string,mixed> $style */
    public function __construct(public readonly array $style, public readonly CustomProperties $customProperties, public readonly bool $usesContainerUnits = false)
    {
        self::$created++;
        $this->inherited = InheritedProperties::select($style);
        $this->textStyle = $this->inherited + ['display' => 'inline'];
    }
}
