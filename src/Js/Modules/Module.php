<?php

declare(strict_types=1);

namespace Phpromium\Js\Modules;

use Fiber;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Js\Runtime\ScriptFunction;
use Phpromium\Js\Syntax\ModuleSyntax;

final class Module
{
    public readonly ModuleNamespace $namespace;
    public readonly ModuleSyntax $syntax;
    /** @var list<Module> in the order of the requests */
    public array $dependencies = [];
    private readonly ModuleExports $exports;
    private ?Fiber $body = null;
    private ?JsPromise $evaluation = null;

    public function __construct(
        private readonly Engine $engine,
        private readonly CodeObject $code,
        private readonly JsFunction $import,
        private readonly JsObject $meta,
    ) {
        $this->syntax = $code->literal->module;
        $this->namespace = new ModuleNamespace($engine);
        $this->exports = new ModuleExports();
    }

    public function isInstantiated(): bool
    {
        return $this->body !== null;
    }

    public function linkExports(): void
    {
        $bindings = [];
        foreach ($this->exportedNames() as $name) {
            $binding = $this->resolve((string) $name);
            if ($binding !== null) {
                $bindings[$name] = $binding;
            } elseif (isset($this->syntax->indirectExports[$name])) {
                $this->failMissing($this->syntax->indirectExports[$name][0], (string) $name);
            }
        }
        $this->namespace->reserve(array_keys($bindings));
        foreach ($bindings as $name => $binding) {
            if ($binding->local === null) {
                $this->namespace->publish($name, $binding->module->namespace);
            } else {
                $binding->module->exports->publishTo($this->namespace, $name, $binding->local);
            }
        }
    }

    public function checkImports(): void
    {
        foreach ($this->syntax->imports as [$request, $name]) {
            $this->dependencies[$request]->namespace->hasOwn($name) || $this->failMissing($request, $name);
        }
    }

    private function failMissing(int $request, string $name): never
    {
        $this->engine->throwError('SyntaxError', "The requested module '{$this->syntax->requests[$request]}' does not provide an export named '$name'");
    }

    /**
     * @param array<int,true> $visited
     * @return list<string|int>
     */
    private function exportedNames(array &$visited = []): array
    {
        if (isset($visited[spl_object_id($this)])) {
            return [];
        }
        $visited[spl_object_id($this)] = true;
        $names = $this->syntax->localExports + $this->syntax->indirectExports;
        foreach ($this->syntax->starExports as $request) {
            $names += array_diff_key(array_flip($this->dependencies[$request]->exportedNames($visited)), ['default' => true]);
        }

        return array_keys($names);
    }

    /** @param array<string,true> $visited */
    private function resolve(string $name, array &$visited = []): ?ExportedBinding
    {
        $step = spl_object_id($this) . " $name";
        if (isset($visited[$step])) {
            return null;
        }
        $visited[$step] = true;
        if (isset($this->syntax->localExports[$name])) {
            return new ExportedBinding($this, $this->syntax->localExports[$name]);
        }
        if (isset($this->syntax->indirectExports[$name])) {
            [$request, $imported] = $this->syntax->indirectExports[$name];
            $source = $this->dependencies[$request];
            return $imported === null ? new ExportedBinding($source, null) : $source->resolve($imported, $visited);
        }

        return $name === 'default' ? null : $this->resolveThroughStars($name, $visited);
    }

    /** @param array<string,true> $visited */
    private function resolveThroughStars(string $name, array &$visited): ?ExportedBinding
    {
        $found = null;
        foreach ($this->syntax->starExports as $request) {
            $binding = $this->dependencies[$request]->resolve($name, $visited);
            if ($binding !== null && $found !== null && !$binding->equals($found)) {
                return null;
            }
            $found ??= $binding;
        }

        return $found;
    }

    public function instantiate(): void
    {
        $namespaces = array_map(static fn(Module $module) => $module->namespace, $this->dependencies);
        $function = new ScriptFunction($this->engine, $this->code, null);
        $this->body = new Fiber(fn() => $this->engine->execute($function, null, [$this->import, $this->meta, $this->exports, ...$namespaces]));
        $depth = $this->engine->depth;
        $this->body->start();
        $this->engine->depth = $depth;
    }

    public function evaluate(): JsPromise
    {
        return $this->evaluation ??= $this->engine->resumeAsync($this->body);
    }
}
