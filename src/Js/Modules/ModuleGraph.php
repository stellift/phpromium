<?php

declare(strict_types=1);

namespace Phpromium\Js\Modules;

use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Js\Runtime\JsThrow;

final class ModuleGraph
{
    /** @var array<int,Module> dependencies before their dependents */
    private array $order = [];
    private readonly JsPromise $evaluation;

    private function __construct(Engine $engine, Module $root)
    {
        $this->evaluation = new JsPromise($engine);
        $visited = [];
        $this->collect($root, $visited);
    }

    public static function evaluate(Engine $engine, Module $root): JsPromise
    {
        $graph = new self($engine, $root);
        try {
            $graph->link();
            $graph->run();
        } catch (JsThrow $thrown) {
            $graph->evaluation->reject($thrown->value);
        }

        return $graph->evaluation;
    }

    /** @param array<int,true> $visited */
    private function collect(Module $module, array &$visited): void
    {
        $visited[spl_object_id($module)] = true;
        foreach ($module->dependencies as $dependency) {
            isset($visited[spl_object_id($dependency)]) || $this->collect($dependency, $visited);
        }
        $this->order[] = $module;
    }

    private function link(): void
    {
        $added = array_filter($this->order, static fn(Module $module) => !$module->isInstantiated());
        foreach (['linkExports', 'checkImports', 'instantiate'] as $phase) {
            foreach ($added as $module) {
                $module->$phase();
            }
        }
    }

    private function run(): void
    {
        while ($this->order !== []) {
            $evaluation = array_shift($this->order)->evaluate();
            if (!$evaluation->isFulfilled()) {
                $evaluation->subscribe($this->run(...), $this->evaluation->reject(...));
                return;
            }
        }
        $this->evaluation->resolve(null);
    }
}
