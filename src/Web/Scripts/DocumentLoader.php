<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Web\ScriptHost;

final class DocumentLoader
{
    private ?Parser $parser;
    private const INVISIBLE = ['script', 'style', 'link', 'meta', 'template', 'noscript', '#comment'];

    private ?LoadingScript $blocking = null;
    /** @var list<LoadingScript> */
    private array $deferred = [];
    private ?Node $nextScript = null;
    private bool $hasFiredContentLoaded = false;
    public bool $isComplete = false;

    public function __construct(private readonly ScriptHost $host, string $markup)
    {
        $this->parser = Parser::start($host->page->document, $markup, true, $this->afterParsing(...));
    }

    private function afterParsing(Node $node): void
    {
        $this->host->customElements->connect($node);
        $this->host->resources->start($node);
        if ($this->host->mutations->isActive() && $node->parent !== null) {
            $this->host->mutations->recordChildren($node->parent, [$node], [], $node->sibling(-1), null);
        }
    }

    public function step(): bool
    {
        return match (true) {
            $this->isComplete => false,
            $this->blocking !== null => $this->runBlocking(),
            $this->nextScript !== null => $this->prepareNext(),
            $this->parser !== null => $this->parse(),
            $this->deferred !== [] => $this->runDeferred(),
            !$this->hasFiredContentLoaded => $this->fireContentLoaded(),
            default => $this->finish(),
        };
    }

    private function parse(): bool
    {
        $script = $this->parser->advance();
        $this->host->markChanged();
        if ($script === null) {
            $this->parser = null;
            $this->host->timings->mark('domInteractive');
            $this->host->changeReadyState('interactive');
        } else {
            $this->nextScript = $script;
        }

        return true;
    }

    private function prepareNext(): bool
    {
        [$script, $this->nextScript] = [$this->nextScript, null];
        $this->prepare($script);

        return true;
    }

    public function canPaintBeforeScript(): bool
    {
        if ($this->nextScript === null && $this->blocking === null && ($this->parser !== null || $this->deferred === [])) {
            return false;
        }
        $body = array_find($this->host->page->root()->children, static fn(Node $child) => $child->tag === 'body');

        return $body !== null && array_any($body->children, static fn(Node $child) => $child->tag === Node::TEXT ? trim($child->text) !== '' : !in_array($child->tag, self::INVISIBLE, true));
    }

    private function prepare(Node $script): bool
    {
        if (!$this->host->scripts->claim($script)) {
            return true;
        }
        if ($this->host->scripts->runsAtOnce($script)) {
            $this->host->scripts->runInline($script);
            return true;
        }
        $loading = $this->host->scripts->load($script);
        if ($script->attribute('async') !== null) {
            $this->host->scripts->runWhenLoaded($loading);
        } elseif ($script->attribute('defer') !== null || $this->host->scripts->isModule($script)) {
            $this->deferred[] = $loading;
        } else {
            $this->blocking = $loading;
            return false;
        }

        return true;
    }

    private function runBlocking(): bool
    {
        if (!$this->blocking->isReady()) {
            return false;
        }
        [$blocking, $this->blocking] = [$this->blocking, null];
        $blocking->run();

        return true;
    }

    private function runDeferred(): bool
    {
        if (!$this->deferred[0]->isReady()) {
            return false;
        }
        array_shift($this->deferred)->run();

        return true;
    }

    private function fireContentLoaded(): bool
    {
        $this->hasFiredContentLoaded = true;
        $this->host->timings->mark('domContentLoadedEventStart');
        $this->host->fire($this->host->page->document, 'DOMContentLoaded', ['bubbles' => true]);
        $this->host->timings->mark('domContentLoadedEventEnd');

        return true;
    }

    private function finish(): bool
    {
        if ($this->host->scripts->pending > 0 || $this->host->resources->pending > 0) {
            return false;
        }
        $this->isComplete = true;
        $this->host->page->stopWaitingForStylesheets();
        $this->host->timings->mark('domComplete');
        $this->host->changeReadyState('complete');
        $this->host->timings->mark('loadEventStart');
        $this->host->dispatchToWindow('load');
        $this->host->timings->mark('loadEventEnd');
        $this->host->dispatchToWindow('pageshow');

        return true;
    }

    public function write(string $markup): void
    {
        if ($this->parser === null) {
            $this->host->engine->log('warn', 'document.write ignored after the document was parsed');
            return;
        }
        $this->parser->write($markup, function (Node $script): bool {
            if (!$this->host->scripts->runsAtOnce($script) || !$this->host->scripts->claim($script)) {
                return $this->prepare($script);
            }
            $this->host->scripts->runNested($script);
            return true;
        });
        $this->host->markChanged();
    }
}
