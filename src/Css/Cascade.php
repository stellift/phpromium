<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Cascade
{
    private const COMPUTED_FIRST = ['font-size' => true, 'font' => true, 'color' => true];

    /** @var array<string,string> */
    private array $userAgent = [];
    /** @var array<string,string> */
    private array $important = [];

    /** @param array<string,string> $normal */
    public function __construct(private array $normal) {}

    /** @param array<string,Declaration> $declarations */
    public function addUserAgentDeclarations(array $declarations): void
    {
        foreach ($declarations as $property => $declaration) {
            self::override($this->userAgent, $property, $declaration->value);
        }
    }

    /** @param array<string,Declaration> $declarations */
    public function addAuthorDeclarations(array $declarations): void
    {
        foreach ($declarations as $property => $declaration) {
            if ($declaration->isImportant) {
                self::override($this->important, $property, $declaration->value);
            } else {
                self::override($this->normal, $property, $declaration->value);
            }
        }
    }

    /** @param array<string,string> $values */
    private static function override(array &$values, string|int $property, string $value): void
    {
        unset($values[$property]);
        $values[$property] = $value;
    }

    /**
     * @param array<string,mixed> $parentStyle
     * @return array<string,mixed>
     */
    public function computeStyle(array $parentStyle): array
    {
        $style = new ComputedStyle($parentStyle);
        $prioritized = $remaining = [];
        foreach ([$this->userAgent, $this->normal, $this->important] as $values) {
            foreach ($values as $property => $value) {
                $property = (string) $property;
                if (CustomProperties::isCustom($property)) {
                    $style->defineCustomProperty($property, $value);
                } elseif (isset(self::COMPUTED_FIRST[$property])) {
                    $prioritized[] = [$property, $value];
                } else {
                    $remaining[] = [$property, $value];
                }
            }
        }
        foreach ([...$prioritized, ...$remaining] as [$property, $value]) {
            $style->applyDeclaration($property, $value);
        }

        return $style->finish();
    }
}
