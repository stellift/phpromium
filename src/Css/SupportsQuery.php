<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class SupportsQuery
{
    /** @var array<string,bool> */
    private static array $results = [];

    public static function matches(string $query): bool
    {
        return self::$results[$query] ??= Condition::evaluate($query, self::testFeature(...)) === true;
    }

    private static function testFeature(string $feature, string $function): bool
    {
        if ($function === 'selector') {
            return SelectorParser::parse($feature) !== null;
        }
        if ($function !== '' || !str_contains($feature, ':')) {
            return false;
        }
        [$property, $value] = array_map(trim(...), explode(':', $feature, 2));

        return self::supports($property, $value);
    }

    public static function supports(string $property, string $value): bool
    {
        if (CustomProperties::isCustom($property)) {
            return true;
        }
        $property = PropertyNames::normalize($property);
        $value = trim(preg_replace('/!\s*important\s*$/i', '', $value));

        return $property !== null
            && PropertyNames::isSupported($property)
            && (str_contains($value, 'var(') || Longhands::expand($property, $value) !== []);
    }
}
