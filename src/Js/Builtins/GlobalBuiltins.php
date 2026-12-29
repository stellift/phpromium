<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\Strings;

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
        $this->method($global, 'eval', 1, fn(mixed $self, array $arguments) => is_string($arguments[0] ?? null) ? $this->engine->compile($arguments[0], true)->call(null, []) : $arguments[0] ?? null);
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
        $this->method($global, 'decodeURIComponent', 1, fn(mixed $self, array $arguments) => $this->decodeUri($this->string($arguments[0] ?? null)));
        $this->method($global, 'decodeURI', 1, fn(mixed $self, array $arguments) => $this->decodeUri(preg_replace('/%(?=2[346BCF]|3[ABDF]|40)/i', '%25', $this->string($arguments[0] ?? null))));
        $this->method($global, 'escape', 1, fn(mixed $self, array $arguments) => preg_replace_callback(
            '~[\x00-\x7f](?<![\w@*+./-])|[\xc0-\xff][\x80-\xbf]*~',
            static fn(array $match) => ord($match[0][0]) < 0x80 ? sprintf('%%%02X', ord($match[0])) : self::escapeUnits($match[0]),
            $this->string($arguments[0] ?? null),
        ));
        $this->method($global, 'unescape', 1, fn(mixed $self, array $arguments) => preg_replace_callback(
            '/%u([\da-f]{4})|%([\da-f]{2})/i',
            static fn(array $match) => Strings::fromCodePoint(hexdec($match[2] ?? $match[1])),
            $this->string($arguments[0] ?? null),
        ));
        $this->method($global, 'btoa', 1, fn(mixed $self, array $arguments) => base64_encode(self::toLatin1($this->string($arguments[0] ?? null))));
        $this->method($global, 'atob', 1, function (mixed $self, array $arguments): string {
            $decoded = base64_decode($this->string($arguments[0] ?? null), true);
            return $decoded === false ? $this->fail('Error', 'The string to be decoded is not correctly encoded') : Strings::fromLatin1($decoded);
        });
    }

    private function decodeUri(string $text): string
    {
        $decoded = rawurldecode($text);

        return preg_match('/%(?![\da-f]{2})/i', $text) === 0 && preg_match('//u', $decoded) === 1 ? $decoded : $this->fail('URIError', 'URI malformed');
    }

    private static function escapeUnits(string $character): string
    {
        $escaped = '';
        for ($index = 0; ($unit = Strings::unitAt($character, $index)) !== null; $index++) {
            $escaped .= $unit < 0x100 ? sprintf('%%%02X', $unit) : sprintf('%%u%04X', $unit);
        }

        return $escaped;
    }

    private static function toLatin1(string $text): string
    {
        return preg_replace_callback('/[\xc2\xc3][\x80-\xbf]/', static fn(array $match) => chr((ord($match[0][0]) & 3) << 6 | ord($match[0][1]) & 0x3F), $text);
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
