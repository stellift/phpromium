<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Declarations
{
    private const MAX_INLINE = 5000;
    private const IMPORTANT = '/!\s*important\s*$/i';
    private const ENVIRONMENT = '/(?<![\w-])env\(\s*([\w-]+)[^(),]*(?:,((?:[^()]|(\((?:[^()]|(?3))*\)))*))?\)/i';

    /** @var array<string,Declarations> */
    private static array $inline = [];

    /** @var array<string,string|PendingValue> */
    public private(set) array $normal = [];
    /** @var array<string,string|PendingValue> */
    public private(set) array $important = [];
    /** @var array<string,string> */
    public private(set) array $custom = [];
    /** @var array<string,string> */
    public private(set) array $importantCustom = [];
    public private(set) ?string $reset = null;

    private function __construct() {}

    public static function parse(string $body, string $baseUrl): self
    {
        $declarations = new self();
        foreach (Splitter::split($body, ';') as $source) {
            $colon = strpos($source, ':');
            $property = $colon === false ? null : PropertyNames::normalize(substr($source, 0, $colon));
            if ($property !== null && $property !== '') {
                $declarations->add($property, trim(substr($source, $colon + 1)), $baseUrl);
            }
        }

        return $declarations;
    }

    public static function parseInline(string $body, string $baseUrl): self
    {
        if (count(self::$inline) > self::MAX_INLINE) {
            self::$inline = [];
        }

        return self::$inline["$baseUrl\0$body"] ??= self::parse($body, $baseUrl);
    }

    /** @param array<string,string> $values */
    public static function fromValues(array $values): self
    {
        $declarations = new self();
        foreach ($values as $property => $value) {
            $declarations->add($property, $value, '');
        }

        return $declarations;
    }

    private function add(string $property, string $value, string $baseUrl): void
    {
        $isImportant = str_contains($value, '!') && preg_match(self::IMPORTANT, $value, $match);
        if ($isImportant) {
            $value = rtrim(substr($value, 0, -strlen($match[0])));
        }
        if (str_contains($value, '(')) {
            $value = self::substituteEnvironment(UrlReference::absolutize($value, $baseUrl));
        }
        if (CustomProperties::isCustom($property)) {
            $isImportant ? $this->importantCustom[$property] = $value : $this->custom[$property] = $value;
        } elseif ($property === 'all') {
            $this->reset = strtolower($value);
            $this->normal = [];
        } else {
            $longhands = str_contains($value, 'var(')
                ? array_fill_keys(Longhands::namesOf($property), new PendingValue($property, $value))
                : Longhands::expand($property, $value);
            $isImportant ? $this->important = $longhands + $this->important : $this->normal = $longhands + $this->normal;
        }
    }

    private static function substituteEnvironment(string $value): string
    {
        return stripos($value, 'env(') === false
            ? $value
            : preg_replace_callback(self::ENVIRONMENT, static fn(array $match) => str_starts_with($match[1], 'safe-area') ? '0px' : trim($match[2] ?? ''), $value) ?? $value;
    }
}
