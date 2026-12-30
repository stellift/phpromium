<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\InteractionState;
use Phpromium\Css\MediaQuery;
use Phpromium\Css\StyleImpact;
use Phpromium\Css\Stylesheet;
use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Layout\BoxMemory;
use Phpromium\Layout\LayoutEngine;
use Phpromium\Layout\LayoutInputs;
use Phpromium\Net\HttpClient;
use Phpromium\Net\Url;

final class Page
{
    private const POLL_INTERVAL = 0.02;
    private const MAX_STYLE_PASSES = 3;
    private const SCHEME_SHARE = 0.2;

    public readonly Node $document;
    public readonly ResourceLoader $resources;
    public LayoutEngine $layout;
    public readonly ImageLoader $imageLoader;
    /** @var array<string,array> */
    public array $images {
        get => $this->imageLoader->images;
    }
    public ?Node $focused = null;
    public bool $isInternal = false;
    private float $styleTime = 0;
    private float $layoutTime = 0;
    private ?float $schemeTime = null;

    public float $expectedSchemeTime {
        get => $this->schemeTime ?? match ($this->stylesheet->expectSchemeImpact()) {
            StyleImpact::None => 0.0,
            StyleImpact::Paint => $this->styleTime * self::SCHEME_SHARE,
            StyleImpact::Layout => $this->styleTime * self::SCHEME_SHARE + $this->layoutTime,
        };
    }

    private bool $hasNewFonts = false;
    private ?LayoutInputs $layoutInputs = null;
    private ?LayoutInputs $knownInputs = null;
    private readonly BoxMemory $boxes;
    private int $baseVersion = -1;
    private ?string $baseReference = null;
    public readonly Stylesheet $stylesheet;
    private readonly StylesheetLoader $stylesheets;
    private readonly WebFontLoader $fonts;

    public string $baseUrl {
        get {
            if ($this->baseVersion !== Node::$version) {
                $this->baseVersion = Node::$version;
                $this->baseReference = $this->document->find('base')?->attribute('href');
            }

            return $this->baseReference === null ? $this->url : Url::resolve($this->url, $this->baseReference);
        }
    }

    public string $title {
        get => trim($this->document->find('title')?->textContent() ?? '') ?: $this->url;
    }

    public function __construct(
        public readonly HttpClient $client,
        public string $url,
        public readonly string $markup,
        private int $width,
        bool $isScripting,
        public readonly string $referrer = '',
        public readonly float $startTime = 0.0,
        public readonly float $responseTime = 0.0,
    ) {
        $this->resources = new ResourceLoader($client, $url);
        $this->imageLoader = new ImageLoader($this->resources);
        $this->stylesheet = new Stylesheet();
        $this->boxes = new BoxMemory();
        $this->stylesheets = new StylesheetLoader($this->resources);
        $this->fonts = new WebFontLoader($this->resources);
        $this->document = $isScripting ? new Node(Node::DOCUMENT) : Parser::parseDocument($markup, false);
        $this->layout = new LayoutEngine($this->images, $this->width);
        $this->resources->prefetch($url, $markup);
        $isScripting || $this->refresh();
    }

    public function root(): Node
    {
        return $this->document->elements()[0] ?? $this->document->append(new Node('html'));
    }

    public function focus(?Node $node): void
    {
        $this->focused?->removeAttribute('data-foco');
        $this->focused = $node;
        $node?->setAttribute('data-foco', '');
        InteractionState::focus($node);
    }

    public function resize(int $width): void
    {
        $this->width = $width;
        $this->stylesheets->forget();
        $this->refresh();
    }

    public function applyColorScheme(): StyleImpact
    {
        $start = ProcessorClock::now();
        $this->stylesheets->followColorScheme();
        $hasNewSheets = $this->stylesheets->load($this->document, $this->baseUrl, $this->stylesheet);
        $impact = $this->stylesheet->followColorScheme($this->root());
        if ($hasNewSheets) {
            $this->stylesheet->apply($this->root());
        }
        if ($hasNewSheets || $this->hasSchemeImages()) {
            $impact = StyleImpact::Layout;
        }
        match ($impact) {
            StyleImpact::None => null,
            StyleImpact::Paint => $this->repaint(),
            StyleImpact::Layout => $this->layOutStyled(),
        };
        $this->schemeTime = ProcessorClock::now() - $start;

        return $impact;
    }

    private function repaint(): void
    {
        $this->layout = $this->layout->repaint();
        $this->layoutInputs = $this->knownInputs = null;
    }

    private function hasSchemeImages(): bool
    {
        return array_any(
            $this->document->composedDescendants(),
            static fn(Node $node) => $node->tag === 'source' && MediaQuery::dependsOnColorScheme($node->attributes['media'] ?? ''),
        );
    }

    public function stopWaitingForStylesheets(): void
    {
        $this->stylesheets->isWaiting = false;
    }

    public function refresh(): void
    {
        $this->stylesheets->load($this->document, $this->baseUrl, $this->stylesheet);
        $start = ProcessorClock::now();
        $this->stylesheet->apply($this->root());
        $styled = ProcessorClock::now();
        $this->layOutStyled();
        $this->styleTime = $styled - $start;
        $this->layoutTime = ProcessorClock::now() - $styled;
    }

    private function layOutStyled(): void
    {
        $this->fonts->forgetPlan();
        $inputs = LayoutInputs::of($this->document, $this->images, $this->width);
        if (!$this->hasNewFonts && ($this->layoutInputs?->equals($inputs) ?? false)) {
            $this->layoutInputs->keepGeneratedNodes();
            return;
        }
        $this->layOut($inputs);
        for ($passes = 1; $passes < self::MAX_STYLE_PASSES && $this->stylesheet->remeasureContainers($this->layout->contentSize(...)); $passes++) {
            $this->stylesheet->apply($this->root());
            $this->relayout();
        }
        $this->layoutInputs = $passes === 1 ? $inputs : null;
    }

    public function relayout(): void
    {
        $this->layOut(LayoutInputs::of($this->document, $this->images, $this->width));
    }

    private function layOut(LayoutInputs $inputs): void
    {
        $unchanged = $this->knownInputs === null ? [] : $inputs->unchangedSince($this->knownInputs);
        $this->layoutInputs = null;
        $this->knownInputs = $inputs;
        $this->layout = new LayoutEngine($this->images, $this->width, $this->boxes);
        $this->layout->run($this->root(), $unchanged);
        $this->imageLoader->fit($this->layout);
    }

    public function loadNextImage(float $scroll = 0, float $wait = self::POLL_INTERVAL): bool
    {
        if ($this->fonts->collectLoaded($this->stylesheet->fontFaces, $this->document, $this->baseUrl)) {
            return $this->hasNewFonts = true;
        }
        if ($this->imageLoader->advance($this->document, $this->layout, $this->baseUrl, $scroll, $wait)) {
            return true;
        }
        if ($this->fonts->isWaiting()) {
            $this->resources->poll($wait);
            return true;
        }

        return false;
    }

    public function loadArrivedImages(float $scroll, float $timeLimit): bool
    {
        $deadline = microtime(true) + $timeLimit;
        do {
            $isPending = $this->loadNextImage($scroll, 0);
        } while ($this->imageLoader->hasArrived() && microtime(true) < $deadline);

        return $isPending;
    }

    public function takeNewResources(): bool
    {
        $hasNewFonts = $this->hasNewFonts;
        $this->hasNewFonts = false;
        if ($hasNewFonts) {
            $this->layoutInputs = null;
            $this->stylesheet->adoptNewFonts($this->root());
        }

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
        $fragment = rawurldecode(Url::fragment($this->url));
        if ($fragment === '') {
            return str_ends_with($this->url, '#') ? 0.0 : null;
        }

        return $this->layout->anchors[$fragment] ?? (strtolower($fragment) === 'top' ? 0.0 : null);
    }
}
