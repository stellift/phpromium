<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Html\Text;
use Phpromium\Js\Modules\Module;
use Phpromium\Js\Modules\ModuleGraph;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Net\Response;
use Phpromium\Net\Transfer;
use Phpromium\Net\Url;
use Phpromium\Web\ScriptHost;

final class ModuleLoader
{
    private const SCRIPT_TYPE = '~^(?:text|application)/(?:x-)?(?:java|ecma)script$~';

    public readonly ImportMap $importMap;
    /** @var array<string,ModuleLoad> */
    private array $loads = [];

    public function __construct(private readonly ScriptHost $host)
    {
        $this->importMap = new ImportMap();
        $host->engine->importer = $this->importFunction(null);
    }

    public function loadInline(string $source, string $baseUrl): ModuleGraphLoad
    {
        $load = new ModuleLoad();
        $this->compile($load, $source, $baseUrl);

        return new ModuleGraphLoad($load);
    }

    public function load(string $url): ModuleGraphLoad
    {
        return new ModuleGraphLoad($this->fetch($url));
    }

    public function evaluate(ModuleGraphLoad $graph): JsPromise
    {
        return ModuleGraph::evaluate($this->host->engine, $graph->module());
    }

    /** @param ?string $referrer null for the address of the document */
    public function importFunction(?string $referrer): JsFunction
    {
        return $this->host->engine->nativeFunction('import', 1, fn(mixed $self, array $arguments) => $this->import($arguments[0] ?? null, $referrer ?? $this->host->page->baseUrl));
    }

    private function import(mixed $specifier, string $referrer): JsPromise
    {
        $promise = new JsPromise($this->host->engine);
        try {
            $url = $this->resolve($this->host->engine->conversions->toString($specifier), $referrer);
        } catch (JsThrow $thrown) {
            $promise->reject($thrown->value);
            return $promise;
        }
        $graph = $this->load($url);
        $graph->whenReady(fn() => $this->host->tasks->schedule(fn() => $this->finishImport($graph, $promise), 0));

        return $promise;
    }

    private function finishImport(ModuleGraphLoad $graph, JsPromise $promise): void
    {
        if ($graph->failure !== null) {
            $promise->reject($graph->failure->error);
            return;
        }
        $this->evaluate($graph)->subscribe(static fn() => $promise->resolve($graph->module()->namespace), $promise->reject(...));
    }

    private function resolve(string $specifier, string $referrer): string
    {
        return $this->importMap->resolve($specifier, $referrer)
            ?? $this->host->engine->throwError('TypeError', "Failed to resolve module specifier \"$specifier\". Relative references must start with either \"/\", \"./\", or \"../\".");
    }

    private function fetch(string $url): ModuleLoad
    {
        if (isset($this->loads[$url])) {
            return $this->loads[$url];
        }
        $load = $this->loads[$url] = new ModuleLoad();
        $local = $this->host->fetcher->objects->find($url);
        if ($local !== null) {
            $this->receive($load, $url, $local);
        } else {
            $transfer = $this->host->fetchResource($url, 'script', ScriptCompilation::MODULE);
            $transfer->whenDone(static fn(Transfer $transfer) => ScriptCompilation::start($transfer, ScriptCompilation::MODULE));
            $transfer->whenDone(fn(Transfer $transfer) => $this->host->tasks->schedule(fn() => $this->receive($load, $url, $transfer->response), 0));
        }

        return $load;
    }

    private function receive(ModuleLoad $load, string $url, ?Response $response): void
    {
        if ($response === null || $response->status >= 400 || !self::isScript($response, $url)) {
            $load->fail($this->host->engine->newError('TypeError', "Failed to fetch dynamically imported module: $url"), true);
            return;
        }
        $this->compile($load, Text::toUtf8($response->body), $response->url === '' ? $url : $response->url);
    }

    private static function isScript(Response $response, string $url): bool
    {
        return Url::isLocalFile($url) || preg_match(self::SCRIPT_TYPE, strtolower(trim(explode(';', $response->type())[0]))) === 1;
    }

    private function compile(ModuleLoad $load, string $source, string $url): void
    {
        try {
            $module = new Module($this->host->engine, $this->host->engine->compileModule($source), $this->importFunction($url), $this->createMeta($url));
            $addresses = array_map(fn(string $specifier) => $this->resolve($specifier, $url), $module->syntax->requests);
        } catch (JsThrow $thrown) {
            $load->fail($thrown->value, false);
            return;
        }
        $load->succeed($module, array_map($this->fetch(...), $addresses));
    }

    private function createMeta(string $url): JsObject
    {
        $engine = $this->host->engine;
        $resolve = $engine->nativeFunction('resolve', 1, fn(mixed $self, array $arguments) => $this->resolve($engine->conversions->toString($arguments[0] ?? null), $url));

        return $engine->newObject(['url' => $url, 'resolve' => $resolve]);
    }
}
