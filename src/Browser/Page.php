<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\Stylesheet;
use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Layout\LayoutEngine;
use Phpromium\Net\HttpClient;
use Phpromium\Net\ParallelFetcher;
use Phpromium\Net\Url;

final class Page
{
    public readonly Node $document;
    public readonly ResourceLoader $resources;
    public LayoutEngine $layout;
    public readonly ImageLoader $imageLoader;
    /** @var array<string,array> */
    public array $images {
        get => $this->imageLoader->images;
    }
    private bool $hasNewFonts = false;
    public readonly Stylesheet $stylesheet;
    private readonly StylesheetLoader $stylesheets;
    private readonly WebFontLoader $fonts;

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
        $this->imageLoader = new ImageLoader($this->resources, new ParallelFetcher($client));
        $this->stylesheet = new Stylesheet();
        $this->stylesheets = new StylesheetLoader($this->resources);
        $this->fonts = new WebFontLoader($this->resources);
        $this->refresh();
    }

    public function root(): Node
    {
        return $this->document->elements()[0] ?? $this->document->append(new Node('html'));
    }

    public function resize(int $width): void
    {
        $this->width = $width;
        $this->stylesheets->forget();
        $this->refresh();
    }

    public function refresh(): void
    {
        $this->stylesheets->load($this->document, $this->baseUrl, $this->stylesheet);
        $this->stylesheet->apply($this->root());
        $this->fonts->forgetPlan();
        $this->relayout();
    }

    public function relayout(): void
    {
        $this->layout = new LayoutEngine($this->images, $this->width);
        $this->layout->run($this->root());
        $this->imageLoader->fit($this->layout);
    }

    public function loadNextImage(float $scroll = 0): bool
    {
        if ($this->fonts->loadNext($this->stylesheet->fontFaces, $this->document, $this->baseUrl)) {
            return $this->hasNewFonts = true;
        }

        return $this->imageLoader->advance($this->document, $this->layout, $this->baseUrl, $scroll);
    }

    public function takeNewResources(): bool
    {
        $hasNewFonts = $this->hasNewFonts;
        $this->hasNewFonts = false;

        return $this->imageLoader->takeNewImages() || $hasNewFonts;
    }

    public function loadImages(float $deadline, float $scroll = 0): void
    {
        while ($this->loadNextImage($scroll) && microtime(true) < $deadline);
        if ($this->takeNewResources()) {
            $this->relayout();
        }
    }

    public function anchorPosition(): ?float
    {
        return $this->layout->anchors[rawurldecode(Url::fragment($this->url))] ?? null;
    }
}
