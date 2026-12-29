<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\MediaQuery;
use Phpromium\Css\Stylesheet;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Png;
use Phpromium\Html\Parser;
use Phpromium\Layout\LayoutEngine;
use Phpromium\Net\HttpClient;
use Phpromium\Net\Url;
use RuntimeException;

final class Page
{
    private const MAX_STYLESHEETS = 12;
    private const STYLESHEET_TIMEOUT = 6;
    private const IMAGE_TIMEOUT = 5;

    public readonly Node $document;
    public readonly ResourceLoader $resources;
    public LayoutEngine $layout;
    /** @var array<string,array> */
    public array $images = [];
    /** @var array<string,true> */
    private array $requestedImages = [];
    private Stylesheet $stylesheet;
    private string $stylesheetSignature = '';

    public string $baseUrl {
        get {
            $href = $this->document->find('base')?->attribute('href');

            return $href === null ? $this->url : Url::resolve($this->url, $href);
        }
    }

    public string $title {
        get => trim($this->document->find('title')?->textContent() ?? '') ?: $this->url;
    }

    public function __construct(public readonly HttpClient $client, public string $url, string $markup, private int $width, bool $isScripting)
    {
        $this->document = Parser::parseDocument($markup, $isScripting);
        $this->resources = new ResourceLoader($client, $url);
        $this->refresh();
    }

    public function root(): Node
    {
        return $this->document->elements()[0] ?? $this->document->append(new Node('html'));
    }

    public function resize(int $width): void
    {
        $this->width = $width;
        $this->stylesheetSignature = '';
        $this->refresh();
    }

    public function refresh(): void
    {
        $this->loadStylesheets();
        $this->stylesheet->apply($this->root(), []);
        $this->relayout();
    }

    public function relayout(): void
    {
        foreach ($this->document->descendants() as $node) {
            $node->intrinsic = null;
        }
        $this->layout = new LayoutEngine($this->images, $this->width);
        $this->layout->run($this->root());
    }

    private function loadStylesheets(): void
    {
        $sources = array_values(array_filter($this->document->descendants(), self::isStylesheet(...)));
        $signature = md5(implode("\0", array_map(static fn(Node $node) => $node->attribute('href') ?? $node->textContent(), $sources)));
        if ($signature === $this->stylesheetSignature) {
            return;
        }
        $this->stylesheetSignature = $signature;
        $this->stylesheet = new Stylesheet();
        $remaining = self::MAX_STYLESHEETS;
        foreach ($sources as $node) {
            if ($node->tag === 'style') {
                $this->stylesheet->parse($node->textContent());
            } elseif ($remaining-- > 0) {
                $this->loadLinkedStylesheet($node->attribute('href'));
            }
        }
    }

    private static function isStylesheet(Node $node): bool
    {
        $isLink = $node->tag === 'link' && $node->attribute('href')
            && in_array('stylesheet', explode(' ', strtolower($node->attribute('rel') ?? '')), true);

        return ($isLink || $node->tag === 'style') && MediaQuery::matches($node->attribute('media') ?? '');
    }

    private function loadLinkedStylesheet(string $reference): void
    {
        try {
            $this->stylesheet->parse($this->resources->load($this->baseUrl, $reference, self::STYLESHEET_TIMEOUT)->body);
        } catch (RuntimeException $error) {
            fwrite(STDERR, "css: {$error->getMessage()}\n");
        }
    }

    public function loadNextImage(): bool
    {
        foreach ($this->document->descendants() as $node) {
            $source = $node->tag === 'img' ? (string) $node->attribute('src') : '';
            if ($source !== '' && !isset($this->requestedImages[$source])) {
                $this->requestedImages[$source] = true;
                $this->loadImage($source);
                return true;
            }
        }

        return false;
    }

    private function loadImage(string $source): void
    {
        try {
            $this->images[$source] = Png::decode($this->resources->load($this->baseUrl, $source, self::IMAGE_TIMEOUT)->body);
        } catch (RuntimeException) {
            unset($this->images[$source]);
        }
    }

    public function anchorPosition(): ?float
    {
        return $this->layout->anchors[rawurldecode(Url::fragment($this->url))] ?? null;
    }
}
