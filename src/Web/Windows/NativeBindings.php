<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Phpromium\Css\MediaQuery;
use Phpromium\Graphics\Font;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Net\UserAgent;
use Phpromium\Web\Bindings;

final class NativeBindings extends Bindings
{
    public function install(JsObject $native): void
    {
        $timings = $this->host->timings;
        $native->define('timeOrigin', Conversions::normalize(round($timings->origin * 1000, 1)));
        $this->method($native, 'now', 0, static fn() => Conversions::normalize($timings->now()));
        $this->method($native, 'milestone', 1, fn(mixed $self, array $arguments) => Conversions::normalize($timings->milestone($this->string($arguments[0]))));
        $this->method($native, 'mediaSession', 0, fn() => $this->host->modules->internal('elements', 'mediaSession'));
        $this->method($native, 'resources', 0, fn() => $this->engine->newArray(array_map(
            fn(array $entry) => $this->engine->newObject(array_map(static fn(mixed $value) => is_float($value) ? Conversions::normalize($value) : $value, $entry)),
            $timings->resources,
        )));
        $this->method($native, 'clearResources', 0, static function () use ($timings): void {
            $timings->resources = [];
        });
        $this->method($native, 'defineHandlers', 1, function (mixed $self, array $arguments): void {
            foreach (array_slice($arguments, 1) as $type) {
                $this->getter(
                    $arguments[0],
                    "on$type",
                    fn(JsObject $target) => $this->host->events->handler($target, $type) ?? JsNull::Null,
                    fn(JsObject $target, mixed $value) => $this->host->events->setHandler($target, $type, $value),
                );
            }
        });
        $this->method($native, 'browserVersion', 0, static fn() => UserAgent::PRODUCT);
        $this->method($native, 'observeMedia', 1, function (mixed $self, array $arguments): void {
            $this->host->onMediaChange = fn() => $this->engine->call($arguments[0], null, []);
        });
        $this->method($native, 'matchesMedia', 1, fn(mixed $self, array $arguments) => MediaQuery::matches($this->string($arguments[0])));
        $this->method($native, 'textWidth', 3, fn(mixed $self, array $arguments) => $this->textWidth($this->string($arguments[0]), $this->string($arguments[1]), (float) $this->number($arguments[2])));
    }

    private function textWidth(string $text, string $font, float $size): int|float
    {
        $family = preg_match('~px(?:/\S+)?\s+(.+)$~', $font, $match) ? $match[1] : 'sans-serif';
        $isBold = preg_match('/\b(?:bold|bolder|[6-9]00)\b/', $font) === 1;

        return Conversions::normalize(Font::get($family, $isBold, str_contains($font, 'italic'))->width($text, $size));
    }
}
