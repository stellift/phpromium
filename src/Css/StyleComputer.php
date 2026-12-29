<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class StyleComputer
{
    private const WIDE_KEYWORDS = ['inherit' => true, 'initial' => true, 'unset' => true, 'revert' => true, 'revert-layer' => true];

    public private(set) bool $usesFontUnits = false;
    public private(set) bool $followsColorScheme = false;

    /**
     * @param array<string,Keyframes> $keyframes
     * @param array<string,RegisteredProperty> $registeredProperties
     */
    public function __construct(private readonly array $keyframes, private readonly array $registeredProperties, private readonly string $pageColorScheme = '') {}

    public function isEquivalentTo(self $other): bool
    {
        return $this->keyframes === $other->keyframes && $this->registeredProperties === $other->registeredProperties && $this->pageColorScheme === $other->pageColorScheme;
    }

    public function createRoot(): StyleRecord
    {
        return new StyleRecord(InheritedProperties::INITIAL, new CustomProperties(null, [], $this->registeredProperties));
    }

    /**
     * @param list<StyleRule> $userAgentRules
     * @param list<StyleRule> $authorRules
     */
    public function compute(StyleRecord $parent, array $userAgentRules, ?Declarations $hints, array $authorRules, ?Declarations $inline, ContainerUnits $units): StyleRecord
    {
        $defaults = [];
        foreach ($userAgentRules as $rule) {
            $defaults = $rule->block->declarations()->normal + $defaults;
        }
        $layers = array_map(static fn(StyleRule $rule) => $rule->block->declarations(), $authorRules);
        if ($inline !== null) {
            $layers[] = $inline;
        }
        $prioritized = $inline === null ? self::byPriority($authorRules) : [...self::byPriority($authorRules), $inline];
        $customProperties = $this->declareCustomProperties($parent->customProperties, $layers, $prioritized);
        $values = $hints === null ? $defaults : $hints->normal + $defaults;
        foreach ($layers as $declarations) {
            $values = $declarations->reset === null
                ? $declarations->normal + $values
                : $declarations->normal + self::resetAll($values, $declarations->reset);
        }
        if (isset($values['animation-name'])) {
            $values = $this->finishAnimations($values, $customProperties);
        }
        foreach ($prioritized as $declarations) {
            $values = $declarations->important + $values;
        }

        $style = $this->resolve($values, $defaults, $parent, $customProperties, $units);

        return new StyleRecord($style, $customProperties, $units->areUsed);
    }

    /**
     * @param list<StyleRule> $rules
     * @return list<Declarations>
     */
    private static function byPriority(array $rules): array
    {
        if ($rules !== [] && $rules[0]->layerRank !== array_last($rules)->layerRank) {
            usort($rules, static fn(StyleRule $first, StyleRule $second) => $second->layerRank <=> $first->layerRank);
        }

        return array_map(static fn(StyleRule $rule) => $rule->block->declarations(), $rules);
    }

    /**
     * @param list<Declarations> $layers
     * @param list<Declarations> $prioritized
     */
    private function declareCustomProperties(CustomProperties $parent, array $layers, array $prioritized): CustomProperties
    {
        $declared = [];
        foreach ($layers as $declarations) {
            $declared = $declarations->custom === [] ? $declared : $declarations->custom + $declared;
        }
        foreach ($prioritized as $declarations) {
            $declared = $declarations->importantCustom === [] ? $declared : $declarations->importantCustom + $declared;
        }
        $hasIsolated = array_any($this->registeredProperties, static fn(RegisteredProperty $property) => !$property->isInherited);

        return $declared === [] && !$hasIsolated ? $parent : new CustomProperties($parent, $declared, $this->registeredProperties);
    }

    /**
     * @param array<string,string|PendingValue> $values
     * @return array<string,string>
     */
    private static function resetAll(array $values, string $keyword): array
    {
        return array_fill_keys(array_keys($values + InheritedProperties::INITIAL), $keyword);
    }

    /**
     * @param array<string,string|PendingValue> $values
     * @return array<string,string|PendingValue>
     */
    private function finishAnimations(array $values, CustomProperties $customProperties): array
    {
        $longhands = [];
        foreach (['name', 'fill-mode', 'iteration-count', 'direction'] as $name) {
            $value = $values["animation-$name"] ?? '';
            $text = $value instanceof PendingValue ? $this->expandPending($value, $customProperties)["animation-$name"] ?? '' : $value;
            $longhands[$name] = Splitter::split($text, ',') ?: [''];
        }
        foreach ($longhands['name'] as $index => $name) {
            [$fill, $count, $direction] = array_map(
                static fn(string $longhand) => $longhands[$longhand][$index % count($longhands[$longhand])],
                ['fill-mode', 'iteration-count', 'direction'],
            );
            $keyframes = $this->keyframes[CssString::unquote($name)] ?? null;
            if ($keyframes !== null && $count !== 'infinite' && ($fill === 'forwards' || $fill === 'both')) {
                $isReversed = $direction === 'reverse' || ($direction === 'alternate' && (int) $count % 2 === 0 && $count !== '');
                $values = $keyframes->finalDeclarations($isReversed)->normal + $values;
            }
        }

        return $values;
    }

    /** @return array<string,string> */
    private function expandPending(PendingValue $pending, CustomProperties $customProperties): array
    {
        $value = $customProperties->substitute($pending->source);

        return $value === null ? [] : Longhands::expand($pending->property, trim($value));
    }

    /**
     * @param array<string,string|PendingValue> $values
     * @param array<string,string|PendingValue> $defaults
     * @return array<string,mixed>
     */
    private function resolve(array $values, array $defaults, StyleRecord $parent, CustomProperties $customProperties, ContainerUnits $units): array
    {
        $style = $parent->inherited;
        $declared = $expanded = [];
        foreach ($values as $property => $value) {
            $isReverted = $value === 'revert' || $value === 'revert-layer';
            if ($isReverted) {
                $value = $defaults[$property] ?? 'unset';
            }
            if ($value instanceof PendingValue) {
                $expanded[spl_object_id($value)] ??= $this->expandPending($value, $customProperties);
                $value = $expanded[spl_object_id($value)][$property] ?? 'unset';
            }
            if (stripos($value, 'cq') !== false) {
                $value = $units->resolve($value);
            }
            if (isset(self::WIDE_KEYWORDS[$value])) {
                $value = self::resolveKeyword($property, $value, $parent);
            } else {
                $declared[$property] = $value;
            }
            if ($value === null) {
                unset($style[$property]);
            } else {
                $style[$property] = $value;
            }
        }

        if (!isset($values['text-decoration']) && $style['text-decoration'] !== 'none' && self::isolatesDecoration($style)) {
            $style['text-decoration'] = 'none';
        }

        $isDark = $this->usesDark($style['color-scheme'] ?? 'normal');
        if ($isDark) {
            $style['used-color-scheme'] = ColorScheme::DARK;
        }

        return $this->finish($style, $declared, $parent->style, $isDark);
    }

    /**
     * @param array<string,mixed> $style
     * @param array<string,string> $declared
     * @param array<string,mixed> $parentStyle
     * @return array<string,mixed>
     */
    private function finish(array $style, array $declared, array $parentStyle, bool $isDark): array
    {
        if (!FontUnits::areIn($declared)) {
            return ComputedValues::finish($style, $declared, $parentStyle, $isDark);
        }
        $this->usesFontUnits = true;
        $declared = FontUnits::resolveFontSize($declared, $parentStyle);
        $declared = FontUnits::resolve($declared, ComputedValues::finish($declared + $style, $declared, $parentStyle, $isDark));

        return ComputedValues::finish($declared + $style, $declared, $parentStyle, $isDark);
    }

    private function usesDark(string $declared): bool
    {
        $supported = $declared === 'normal' ? $this->pageColorScheme : $declared;
        if ($supported === '') {
            return false;
        }
        $this->followsColorScheme = $this->followsColorScheme || ColorScheme::followsUser($supported);

        return ColorScheme::usesDark($supported);
    }

    /** @param array<string,mixed> $style */
    private static function isolatesDecoration(array $style): bool
    {
        return in_array($style['position'] ?? 'static', ['absolute', 'fixed'], true)
            || ($style['float'] ?? 'none') !== 'none'
            || str_starts_with($style['display'] ?? 'inline', 'inline-');
    }

    private static function resolveKeyword(string $property, string $keyword, StyleRecord $parent): string|float|null
    {
        $isInheriting = $keyword === 'inherit' || ($keyword !== 'initial' && InheritedProperties::contains($property));

        return $isInheriting ? $parent->style[$property] ?? null : InheritedProperties::INITIAL[$property] ?? null;
    }
}
