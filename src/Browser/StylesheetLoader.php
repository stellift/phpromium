<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\ImportRule;
use Phpromium\Css\MediaQuery;
use Phpromium\Css\Sheet;
use Phpromium\Css\SheetParser;
use Phpromium\Css\Stylesheet;
use Phpromium\Dom\Node;
use Phpromium\Net\Url;
use RuntimeException;

final class StylesheetLoader
{
    private const MAX_REQUESTS = 60;
    private const TIMEOUT = 6;
    private const MAX_IMPORT_DEPTH = 5;
    private const COLOR_SCHEMES = '/^[a-z-]+(?:\s+[a-z-]+)*$/i';

    /** @var array<string,Sheet> */
    private array $parsed = [];
    /** @var array<string,list<Sheet>> */
    private array $linked = [];
    /** @var array<string,?string> */
    private array $sources = [];
    private int $requests = 0;
    public bool $isWaiting = true;
    private string $pageColorScheme = '';

    public function __construct(private readonly ResourceLoader $resources) {}

    public function forget(): void
    {
        $this->parsed = $this->linked = [];
    }

    public function followColorScheme(): void
    {
        $this->linked = [];
    }

    public function load(Node $document, string $baseUrl, Stylesheet $stylesheet): bool
    {
        $this->pageColorScheme = '';
        $roots = [$document];
        $sheets = $this->collect($document, $baseUrl, $roots);
        $shadowSheets = [];
        for ($index = 1; isset($roots[$index]); $index++) {
            $shadowSheets[spl_object_id($roots[$index])] = $this->collect($roots[$index], $baseUrl, $roots);
        }

        return $stylesheet->replaceSheets($sheets, $shadowSheets, $baseUrl, $this->pageColorScheme);
    }

    /**
     * @param list<Node> $roots receives the shadow roots found
     * @return list<Sheet>
     */
    private function collect(Node $root, string $baseUrl, array &$roots): array
    {
        $sheets = [];
        foreach ($root->descendants() as $node) {
            if ($node->shadowRoot !== null) {
                $roots[] = $node->shadowRoot;
            }
            if ($node->tag === 'style') {
                array_push($sheets, ...$this->embedded($node, $baseUrl));
            } elseif ($node->tag === 'link' && self::isStylesheetLink($node)) {
                $url = Url::resolve($baseUrl, $node->attributes['href']);
                if ($this->isWaiting || !$this->resources->isPending($url)) {
                    array_push($sheets, ...$this->linked($url, '', 0));
                }
            } elseif ($node->tag === 'meta' && $this->pageColorScheme === '') {
                $this->pageColorScheme = self::declaredColorScheme($node);
            }
        }
        foreach ($root->adoptedStyles as $css) {
            $sheets[] = $this->parse($css, $baseUrl, '');
        }

        return $sheets;
    }

    private static function declaredColorScheme(Node $meta): string
    {
        $content = trim($meta->attributes['content'] ?? '');

        return strtolower($meta->attributes['name'] ?? '') === 'color-scheme' && preg_match(self::COLOR_SCHEMES, $content) ? $content : '';
    }

    private static function isStylesheetLink(Node $node): bool
    {
        $relations = preg_split('/\s+/', strtolower($node->attributes['rel'] ?? ''));

        return ($node->attributes['href'] ?? '') !== ''
            && in_array('stylesheet', $relations, true)
            && !in_array('alternate', $relations, true)
            && !isset($node->attributes['disabled'])
            && MediaQuery::matches($node->attributes['media'] ?? '');
    }

    /** @return list<Sheet> */
    private function embedded(Node $style, string $baseUrl): array
    {
        $isStylesheet = in_array(strtolower($style->attributes['type'] ?? ''), ['', 'text/css'], true)
            && MediaQuery::matches($style->attributes['media'] ?? '');

        return $isStylesheet ? $this->withImports($this->parse($style->styleText ?? $style->textContent(), $baseUrl, ''), '', 0) : [];
    }

    private function parse(string $css, string $baseUrl, string $layer): Sheet
    {
        return $this->parsed["$layer\0$baseUrl\0$css"] ??= SheetParser::parse($css, $baseUrl, $layer);
    }

    /** @return list<Sheet> */
    private function withImports(Sheet $sheet, string $layer, int $depth): array
    {
        $sheets = [];
        foreach ($depth < self::MAX_IMPORT_DEPTH ? $sheet->imports : [] as $import) {
            if ($import->isActive()) {
                array_push($sheets, ...$this->linked(Url::resolve($sheet->baseUrl, $import->url), self::nestLayer($layer, $import), $depth + 1));
            }
        }

        return [...$sheets, $sheet];
    }

    private static function nestLayer(string $parent, ImportRule $import): string
    {
        if ($import->layer === null) {
            return $parent;
        }
        $name = $import->layer === '' ? "\0$import->url" : $import->layer;

        return $parent === '' ? $name : "$parent.$name";
    }

    /** @return list<Sheet> */
    private function linked(string $url, string $layer, int $depth): array
    {
        $key = "$layer\0$url";
        if (!isset($this->linked[$key])) {
            $css = $this->fetch($url);
            $this->linked[$key] = [];
            $this->linked[$key] = $css === null ? [] : $this->withImports($this->parsed[$key] ??= SheetParser::parse($css, $url, $layer), $layer, $depth);
        }

        return $this->linked[$key];
    }

    private function fetch(string $url): ?string
    {
        if (!array_key_exists($url, $this->sources)) {
            $this->sources[$url] = $this->requests++ < self::MAX_REQUESTS ? $this->request($url) : null;
        }

        return $this->sources[$url];
    }

    private function request(string $url): ?string
    {
        try {
            return $this->resources->load($url, $url, self::TIMEOUT)->body;
        } catch (RuntimeException $error) {
            fwrite(STDERR, "css: {$error->getMessage()}\n");

            return null;
        }
    }
}
