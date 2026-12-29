<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ComputedStyle
{
    private const RESET_KEYWORDS = ['initial', 'unset', 'revert'];
    private const LIGHT_DARK = '/light-dark\(\s*((?:[^(),]|\([^()]*\))+),(?:[^()]|\([^()]*\))*\)/';

    /** @var array<string,mixed> */
    private readonly array $defaults;
    /** @var array<string,mixed> */
    private array $values;

    /** @param array<string,mixed> $parentStyle */
    public function __construct(private readonly array $parentStyle)
    {
        $defaults = array_intersect_key($parentStyle, Stylesheet::INITIAL) + Stylesheet::INITIAL;
        foreach ($parentStyle as $property => $value) {
            if (CustomProperties::isCustom((string) $property)) {
                $defaults[$property] = $value;
            }
        }
        $this->defaults = $this->values = $defaults;
    }

    public function defineCustomProperty(string $property, string $value): void
    {
        $this->values[$property] = $value;
    }

    public function applyDeclaration(string $property, string $value): void
    {
        $value = $this->substituteFunctions($value);
        if ($value === null) {
            return;
        }
        if ($value === 'inherit') {
            $this->copyFrom($this->parentStyle, $property);
        } elseif (in_array($value, self::RESET_KEYWORDS, true)) {
            unset($this->values[$property]);
            $this->copyFrom($this->defaults, $property);
        } else {
            $this->assign($property, $value);
        }
    }

    /** @param array<string,mixed> $source */
    private function copyFrom(array $source, string $property): void
    {
        if (isset($source[$property])) {
            $this->values[$property] = $source[$property];
        }
    }

    private function substituteFunctions(string $value): ?string
    {
        if (str_contains($value, 'var(')) {
            $value = CustomProperties::substitute($value, $this->values);
        }
        if ($value !== null && str_contains($value, 'light-dark(')) {
            $value = preg_replace(self::LIGHT_DARK, '$1', $value);
        }

        return $value;
    }

    private function assign(string $property, string $value): void
    {
        $parentFontSize = $this->parentStyle['font-size'] ?? Stylesheet::INITIAL['font-size'];
        foreach (Longhands::expand($property, $value, $this->values['color'], $parentFontSize) as $longhand => $longhandValue) {
            $this->values[$longhand] = $longhandValue;
        }
    }

    /** @return array<string,mixed> */
    public function finish(): array
    {
        $this->values['display'] ??= 'inline';
        $lineHeight = $this->values['line-height'];
        if (preg_match('/(em|%)$/', $lineHeight)) {
            $fontSize = $this->values['font-size'];
            $this->values['line-height'] = Length::resolve($lineHeight, $fontSize, $fontSize) . 'px';
        }

        return $this->values;
    }
}
