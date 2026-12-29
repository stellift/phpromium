<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class SheetParser
{
    private const COMMENT = '~/\*[^*]*+(?:\*(?!/)[^*]*+)*+(?:\*/|$)~';
    private const MAX_DEPTH = 12;
    private const AT_RULE = '/^@([\w-]+)\s*(.*)$/s';
    private const PROPERTY_BLOCK = '/^--[\w-]+\s*:/';

    private int $anonymousLayers = 0;
    /** @var list<ContainerQuery> */
    private array $containerQueries = [];
    /** @var list<string> */
    private array $schemeQueries = [];

    private function __construct(private readonly Sheet $sheet) {}

    public static function parse(string $css, string $baseUrl = '', string $layer = ''): Sheet
    {
        $sheet = new Sheet($baseUrl);
        if (str_contains($css, '/*')) {
            $css = preg_replace(self::COMMENT, '', $css) ?? $css;
        }
        (new self($sheet))->parseRules(preg_replace('/^\xef\xbb\xbf|<!--|-->/', '', $css) ?? $css, $layer, 0);

        return $sheet;
    }

    private function parseRules(string $source, string $layer, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            return;
        }
        foreach (BlockReader::read($source) as [$prelude, $body]) {
            if ($prelude[0] === '@') {
                $this->parseAtRule($prelude, $body, $layer, $depth, null);
            } elseif ($body !== null) {
                $this->parseStyleRule($prelude, $body, $layer, $depth);
            }
        }
    }

    private function parseAtRule(string $prelude, ?string $body, string $layer, int $depth, ?string $parent): void
    {
        if (!preg_match(self::AT_RULE, $prelude, $match)) {
            return;
        }
        [, $name, $condition] = $match;
        $name = strtolower($name);
        if ($body === null) {
            $this->parseStatement($name, $condition, $layer);
            return;
        }
        if ($name === 'layer') {
            $layer = $this->declareLayer($condition, $layer);
        }
        $containerQuery = $name === 'container' ? ContainerQuery::parse($condition) : null;
        $followsScheme = $name === 'media' && MediaQuery::dependsOnColorScheme($condition);
        $isActive = match ($name) {
            'media' => $followsScheme || MediaQuery::matches($condition),
            'supports' => SupportsQuery::matches($condition),
            'container' => $containerQuery !== null,
            'layer' => true,
            default => false,
        };
        if ($isActive) {
            $outerQueries = $this->containerQueries;
            $outerSchemeQueries = $this->schemeQueries;
            $this->schemeQueries = $followsScheme ? [...$outerSchemeQueries, $condition] : $outerSchemeQueries;
            $this->containerQueries = $containerQuery === null ? $outerQueries : [...$outerQueries, $containerQuery];
            $parent === null ? $this->parseRules($body, $layer, $depth + 1) : $this->parseStyleRule($parent, $body, $layer, $depth + 1);
            $this->containerQueries = $outerQueries;
            $this->schemeQueries = $outerSchemeQueries;
        } else {
            $this->parseDescriptors($name, $condition, $body);
        }
    }

    private function parseStatement(string $name, string $condition, string $layer): void
    {
        if ($name === 'import') {
            $import = ImportRule::parse($condition);
            if ($import !== null) {
                $this->sheet->imports[] = $import;
            }
        } elseif ($name === 'layer') {
            foreach (Splitter::split($condition, ',') as $declared) {
                $this->declareLayer($declared, $layer);
            }
        }
    }

    private function declareLayer(string $name, string $parent): string
    {
        $name = trim($name) === '' ? "\0" . $this->sheet->id . '-' . $this->anonymousLayers++ : trim($name);
        $path = $parent === '' ? $name : "$parent.$name";
        $this->sheet->layers[$path] = true;

        return $path;
    }

    private function parseDescriptors(string $name, string $argument, string $body): void
    {
        $isKnown = $name === 'font-face' || $name === 'keyframes' || $name === 'property';
        $target = $isKnown && $this->schemeQueries !== [] ? $this->sheet->addVariant($this->schemeQueries) : $this->sheet;
        if ($name === 'font-face') {
            $face = FontFace::parse($body, $this->sheet->baseUrl);
            if ($face !== null) {
                $target->fontFaces[] = $face;
            }
        } elseif ($name === 'keyframes') {
            $target->keyframes[CssString::unquote($argument)] = Keyframes::parse($body, $this->sheet->baseUrl);
        } elseif ($name === 'property') {
            $property = RegisteredProperty::parse($argument, $body);
            $target->properties[$property->name] = $property;
        }
    }

    private function parseStyleRule(string $prelude, string $body, string $layer, int $depth): void
    {
        if (!str_contains($body, '{')) {
            $this->addBlock($prelude, $body, $layer);
            return;
        }
        if ($depth > self::MAX_DEPTH) {
            return;
        }
        $declarations = '';
        foreach (BlockReader::read($body) as [$nestedPrelude, $nestedBody]) {
            if ($nestedPrelude[0] === '@') {
                $this->addBlock($prelude, $declarations, $layer);
                $declarations = '';
                $this->parseAtRule($nestedPrelude, $nestedBody, $layer, $depth, $prelude);
            } elseif ($nestedBody === null) {
                $declarations .= "$nestedPrelude;";
            } elseif (!preg_match(self::PROPERTY_BLOCK, $nestedPrelude)) {
                $this->addBlock($prelude, $declarations, $layer);
                $declarations = '';
                $this->parseStyleRule(NestedSelector::resolve($nestedPrelude, $prelude), $nestedBody, $layer, $depth + 1);
            }
        }
        $this->addBlock($prelude, $declarations, $layer);
    }

    private function addBlock(string $prelude, string $body, string $layer): void
    {
        if ($body !== '') {
            $this->sheet->rules->add(new StyleBlock($prelude, $body, $layer, $this->sheet->baseUrl, $this->containerQueries, $this->schemeQueries), $prelude);
        }
    }
}
