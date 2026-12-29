<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsObject;

final class GlobalBuiltins extends BuiltinSet
{
    private const URI_COMPONENT_SAFE = ['%21' => '!', '%27' => "'", '%28' => '(', '%29' => ')', '%2A' => '*'];
    private const URI_SAFE = self::URI_COMPONENT_SAFE + [
        '%3B' => ';', '%2C' => ',', '%2F' => '/', '%3F' => '?', '%3A' => ':', '%40' => '@', '%26' => '&', '%3D' => '=', '%2B' => '+', '%24' => '$', '%23' => '#',
    ];

    /** @var array<string,float> */
    private array $timers = [];
    /** @var array<string,int> */
    private array $counters = [];

    public function install(JsObject $global): void
    {
        $this->constants($global, ['NaN' => NAN, 'Infinity' => INF, 'undefined' => null]);
        $global->define('globalThis', $global, JsObject::HIDDEN);
        $this->installEncoding($global);
        $this->installConsole($global);
        $this->method($global, 'eval', 1, fn(mixed $self, array $arguments) => is_string($arguments[0] ?? null) ? $this->engine->compile($arguments[0])->call(null, []) : $arguments[0] ?? null);
        $this->method($global, 'queueMicrotask', 1, function (mixed $self, array $arguments): void {
            $callback = $this->requireFunction($arguments[0] ?? null);
            $this->engine->enqueueMicrotask(static fn() => $callback->call(null, []));
        });
        $performance = $this->engine->newObject();
        $global->define('performance', $performance, JsObject::HIDDEN);
        $start = hrtime(true);
        $this->method($performance, 'now', 0, static fn() => (hrtime(true) - $start) / 1e6);
    }

    private function installEncoding(JsObject $global): void
    {
        $this->method($global, 'encodeURIComponent', 1, fn(mixed $self, array $arguments) => strtr(rawurlencode($this->string($arguments[0] ?? null)), self::URI_COMPONENT_SAFE));
        $this->method($global, 'encodeURI', 1, fn(mixed $self, array $arguments) => strtr(rawurlencode($this->string($arguments[0] ?? null)), self::URI_SAFE));
        foreach (['decodeURIComponent', 'decodeURI', 'unescape'] as $name) {
            $this->method($global, $name, 1, function (mixed $self, array $arguments): string {
                $decoded = rawurldecode($this->string($arguments[0] ?? null));
                return preg_match('//u', $decoded) ? $decoded : $this->fail('URIError', 'URI malformed');
            });
        }
        $this->method($global, 'btoa', 1, fn(mixed $self, array $arguments) => base64_encode(self::toLatin1($this->string($arguments[0] ?? null))));
        $this->method($global, 'atob', 1, function (mixed $self, array $arguments): string {
            $decoded = base64_decode($this->string($arguments[0] ?? null), true);
            return $decoded === false ? $this->fail('Error', 'The string to be decoded is not correctly encoded') : self::fromLatin1($decoded);
        });
    }

    private static function toLatin1(string $text): string
    {
        return preg_replace_callback('/[\xc2\xc3][\x80-\xbf]/', static fn(array $match) => chr((ord($match[0][0]) & 3) << 6 | ord($match[0][1]) & 0x3F), $text);
    }

    private static function fromLatin1(string $bytes): string
    {
        return preg_replace_callback('/[\x80-\xff]/', static fn(array $match) => chr(0xC0 | ord($match[0]) >> 6) . chr(0x80 | ord($match[0]) & 0x3F), $bytes);
    }

    private function installConsole(JsObject $global): void
    {
        $console = $this->engine->newObject();
        $global->define('console', $console, JsObject::HIDDEN);
        foreach (['log', 'info', 'debug', 'warn', 'error', 'trace', 'table', 'dir', 'group', 'groupCollapsed'] as $level) {
            $this->method($console, $level, 0, fn(mixed $self, array $arguments) => $this->engine->log($level, $this->formatMessage($arguments)));
        }
        $this->method($console, 'groupEnd', 0, static fn() => null);
        $this->method($console, 'assert', 2, function (mixed $self, array $arguments): void {
            if (!Conversions::truthy(array_shift($arguments))) {
                $this->engine->log('error', 'Assertion failed: ' . $this->formatMessage($arguments));
            }
        });
        $this->method($console, 'count', 0, function (mixed $self, array $arguments): void {
            $label = $this->label($arguments);
            $this->counters[$label] = ($this->counters[$label] ?? 0) + 1;
            $this->engine->log('log', "$label: {$this->counters[$label]}");
        });
        $this->method($console, 'time', 0, function (mixed $self, array $arguments): void {
            $this->timers[$this->label($arguments)] = microtime(true);
        });
        $this->method($console, 'timeEnd', 0, function (mixed $self, array $arguments): void {
            $label = $this->label($arguments);
            $this->engine->log('log', sprintf('%s: %.2f ms', $label, (microtime(true) - ($this->timers[$label] ?? microtime(true))) * 1000));
        });
    }

    private function label(array $arguments): string
    {
        return ($arguments[0] ?? null) === null ? 'default' : $this->string($arguments[0]);
    }

    private function formatMessage(array $arguments): string
    {
        if (is_string($arguments[0] ?? null) && str_contains($arguments[0], '%')) {
            $format = array_shift($arguments);
            $message = preg_replace_callback('/%([sdifoOc%])/', static function (array $match) use (&$arguments): string {
                if ($match[1] === '%' || $arguments === []) {
                    return $match[1] === '%' ? '%' : $match[0];
                }
                $argument = array_shift($arguments);
                return $match[1] === 'c' ? '' : Inspector::format($argument);
            }, $format);
            array_unshift($arguments, $message);
        }

        return implode(' ', array_map(static fn(mixed $argument) => Inspector::format($argument), $arguments));
    }
}
