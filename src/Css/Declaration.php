<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class Declaration
{
    private const VENDOR_VALUE = '/^-(webkit|moz|ms|o)-/';

    private function __construct(public string $value, public bool $isImportant) {}

    /** @return array<string,Declaration> */
    public static function parseBlock(string $body): array
    {
        if (str_contains($body, '{')) {
            $body = preg_replace('/[^{};]*\{[^{}]*\}/', '', $body);
        }
        $declarations = [];
        foreach (Splitter::split($body, ';') as $source) {
            $colon = strpos($source, ':');
            if ($colon === false || $colon === 0) {
                continue;
            }
            $property = self::normalizeProperty(substr($source, 0, $colon));
            $declaration = self::parseValue(substr($source, $colon + 1));
            $overridden = $declarations[$property] ?? null;
            if (!$declaration->isSupportedBy($property) || ($overridden?->isImportant && !$declaration->isImportant)) {
                continue;
            }
            unset($declarations[$property]);
            $declarations[$property] = $declaration;
        }

        return $declarations;
    }

    private static function normalizeProperty(string $source): string
    {
        $property = trim($source);

        return CustomProperties::isCustom($property) ? $property : strtolower($property);
    }

    private static function parseValue(string $source): self
    {
        $marker = stripos($source, '!important');

        return new self(trim($marker === false ? $source : substr($source, 0, $marker)), $marker !== false);
    }

    private function isSupportedBy(string $property): bool
    {
        return CustomProperties::isCustom($property)
            || ($this->value !== '' && !preg_match(self::VENDOR_VALUE, $this->value));
    }
}
