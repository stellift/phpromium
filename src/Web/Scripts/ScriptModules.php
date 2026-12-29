<?php

declare(strict_types=1);

namespace Phpromium\Web\Scripts;

use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsObject;
use RuntimeException;

final class ScriptModules
{
    private const DIRECTORY = __DIR__ . '/../modules';
    private const GLOBALS = [
        'abort' => ['AbortController', 'AbortSignal'],
        'files' => ['Blob', 'File', 'FileReader'],
        'streams' => ['ReadableStream', 'ReadableStreamDefaultReader', 'ReadableStreamDefaultController', 'WritableStream', 'TransformStream'],
        'fetch' => ['Headers', 'FormData', 'Request', 'Response', 'fetch'],
        'xhr' => ['XMLHttpRequest', 'XMLHttpRequestEventTarget', 'XMLHttpRequestUpload'],
        'messaging' => ['MessageChannel', 'MessagePort', 'BroadcastChannel', 'structuredClone', 'postMessage'],
        'performance' => [
            'performance', 'Performance', 'PerformanceEntry', 'PerformanceMark', 'PerformanceMeasure', 'PerformanceResourceTiming', 'PerformanceNavigationTiming',
            'PerformancePaintTiming', 'PerformanceObserver', 'PerformanceObserverEntryList', 'PerformanceTiming', 'PerformanceNavigation',
        ],
        'canvas' => ['CanvasRenderingContext2D', 'CanvasGradient', 'CanvasPattern', 'TextMetrics', 'Path2D', 'ImageData'],
        'range' => ['AbstractRange', 'StaticRange', 'Range', 'Selection', 'getSelection'],
        'elements' => ['Animation', 'KeyframeEffect', 'ElementInternals', 'TextTrack', 'TextTrackList', 'MediaMetadata', 'MediaSession', 'DOMPoint', 'DOMPointReadOnly'],
        'environment' => ['FontFace', 'FontFaceSet', 'MediaQueryList', 'Navigator', 'Screen', 'VisualViewport', 'matchMedia', 'navigator', 'screen', 'visualViewport'],
    ];

    /** @var array<string,JsObject> */
    private array $loaded = [];

    public function __construct(private readonly Engine $engine, private readonly JsObject $native) {}

    public function install(JsObject $global): void
    {
        foreach (self::GLOBALS as $module => $names) {
            foreach ($names as $name) {
                $getter = $this->engine->nativeFunction("get $name", 0, fn() => $this->load($module)->get($name));
                $setter = $this->engine->nativeFunction("set $name", 1, static function (mixed $self, array $arguments) use ($global, $name): void {
                    $global->define($name, $arguments[0] ?? null);
                });
                $global->defineAccessor($name, $getter, $setter);
            }
        }
    }

    public function internal(string $module, string $name): mixed
    {
        return $this->load($module)->get('internals')->get($name);
    }

    private function load(string $module): JsObject
    {
        if (isset($this->loaded[$module])) {
            return $this->loaded[$module];
        }
        $source = file_get_contents(self::DIRECTORY . "/$module.js");
        if ($source === false) {
            throw new RuntimeException("Script module not found: $module");
        }
        $global = $this->engine->realm->global;
        $exports = $this->loaded[$module] = $this->engine->createFunction(['native', 'window'], $source)->call(null, [$this->native, $global]);
        foreach (self::GLOBALS[$module] as $name) {
            if (isset($global->accessors[$name])) {
                $global->define($name, $exports->get($name), JsObject::HIDDEN);
            }
        }

        return $exports;
    }
}
