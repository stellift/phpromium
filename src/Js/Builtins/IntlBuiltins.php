<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Engine;
use Phpromium\Js\Intl\Collator;
use Phpromium\Js\Intl\DateTimeFormat;
use Phpromium\Js\Intl\ListFormat;
use Phpromium\Js\Intl\Locales;
use Phpromium\Js\Intl\NumberFormat;
use Phpromium\Js\Intl\Options;
use Phpromium\Js\Intl\PluralRules;
use Phpromium\Js\Intl\RelativeTimeFormat;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsBigInt;
use Phpromium\Js\Runtime\JsDate;
use Phpromium\Js\Runtime\JsIntlService;
use Phpromium\Js\Runtime\JsLocale;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\NativeFunction;

final class IntlBuiltins extends BuiltinSet
{
    private const CALLABLE_WITHOUT_NEW = ['NumberFormat', 'DateTimeFormat', 'Collator'];
    private const DATE_METHODS = [
        'toLocaleString' => [['weekday', 'year', 'month', 'day', 'hour', 'minute', 'second'], DateTimeFormat::DATE + DateTimeFormat::TIME],
        'toLocaleDateString' => [['weekday', 'year', 'month', 'day'], DateTimeFormat::DATE],
        'toLocaleTimeString' => [['hour', 'minute', 'second'], DateTimeFormat::TIME],
    ];
    private const MAX_CACHED = 200;

    private readonly Locales $locales;
    private readonly JsObject $intl;
    /** @var array<string,object> */
    private array $plainServices = [];

    public function __construct(Engine $engine)
    {
        parent::__construct($engine);
        $this->locales = new Locales($engine);
    }

    public function install(JsObject $global): void
    {
        $this->intl = $this->engine->newObject();
        $global->define('Intl', $this->intl, JsObject::HIDDEN);
        $this->intl->define(JsSymbol::TO_STRING_TAG, 'Intl', JsObject::HIDDEN | JsObject::READ_ONLY);
        $this->method($this->intl, 'getCanonicalLocales', 1, fn(mixed $self, array $arguments) => $this->engine->newArray($this->locales->list($arguments[0] ?? null)));
        $this->installNumberFormat();
        $this->installDateTimeFormat();
        $this->installCollator();
        $this->installPluralRules();
        $this->installRelativeTimeFormat();
        $this->installListFormat();
        $this->installLocale();
        $this->installLocaleMethods();
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function create(string $class, mixed $locales, mixed $options, mixed ...$extra): object
    {
        if ($options !== null || ($locales !== null && !is_string($locales))) {
            return new $class($this->locales->resolve($locales), new Options($this->engine, $options), ...$extra);
        }
        if (count($this->plainServices) > self::MAX_CACHED) {
            $this->plainServices = [];
        }

        return $this->plainServices["$class $locales " . json_encode($extra)] ??= new $class($this->locales->resolve($locales), new Options($this->engine, null), ...$extra);
    }

    private function service(string $name, string $class): JsObject
    {
        $prototype = $this->engine->newObject();
        $constructor = $this->constructor($this->intl, $name, 0, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($name, $class, $prototype): JsIntlService {
            if (!in_array($name, self::CALLABLE_WITHOUT_NEW, true)) {
                $this->requireNew($newTarget, "Intl.$name");
            }
            return new JsIntlService($this->engine->prototypeFor($newTarget, $prototype), $this->create($class, $arguments[0] ?? null, $arguments[1] ?? null));
        });
        $this->method($constructor, 'supportedLocalesOf', 1, fn(mixed $self, array $arguments) => $this->engine->newArray($this->locales->supported($arguments[0] ?? null)));
        $this->method($prototype, 'resolvedOptions', 0, fn(JsIntlService $self) => $this->engine->newObject(array_map(
            fn(mixed $value) => is_array($value) ? $this->engine->newArray($value) : $value,
            $self->service->resolvedOptions(),
        )));
        $prototype->define(JsSymbol::TO_STRING_TAG, "Intl.$name", JsObject::HIDDEN | JsObject::READ_ONLY);

        return $prototype;
    }

    private function boundMethod(JsObject $prototype, string $name, int $arity, callable $body): void
    {
        $this->getter($prototype, $name, fn(JsIntlService $self): NativeFunction => $self->boundMethod ??= $this->engine->nativeFunction(
            '',
            $arity,
            static fn(mixed $receiver, array $arguments) => $body($self->service, $arguments),
        ));
    }

    /** @param list<array{string,string}> $parts */
    private function parts(array $parts): JsArray
    {
        return $this->engine->newArray(array_map(fn(array $part) => $this->engine->newObject(['type' => $part[0], 'value' => $part[1]]), $parts));
    }

    private function numeric(mixed $value): int|float|string
    {
        $number = $this->engine->conversions->toNumeric($value);

        return $number instanceof JsBigInt ? $number->toString() : $number;
    }

    private function installNumberFormat(): void
    {
        $prototype = $this->service('NumberFormat', NumberFormat::class);
        $this->boundMethod($prototype, 'format', 1, fn(NumberFormat $format, array $arguments) => $format->format($this->numeric($arguments[0] ?? null)));
        $this->method($prototype, 'formatToParts', 1, fn(JsIntlService $self, array $arguments) => $this->parts($self->service->formatToParts($this->numeric($arguments[0] ?? null))));
        $this->method($prototype, 'formatRange', 2, fn(JsIntlService $self, array $arguments) => "{$self->service->format($this->numeric($arguments[0] ?? null))}–{$self->service->format($this->numeric($arguments[1] ?? null))}");
    }

    private function time(mixed $value): int|float
    {
        $time = match (true) {
            $value === null => (int) (microtime(true) * 1000),
            $value instanceof JsDate => $value->time,
            default => $this->number($value),
        };

        return is_float($time) && !is_finite($time) ? $this->fail('RangeError', 'Invalid time value') : $time;
    }

    private function installDateTimeFormat(): void
    {
        $prototype = $this->service('DateTimeFormat', DateTimeFormat::class);
        $this->boundMethod($prototype, 'format', 1, fn(DateTimeFormat $format, array $arguments) => $format->format($this->time($arguments[0] ?? null)));
        $this->method($prototype, 'formatToParts', 1, fn(JsIntlService $self, array $arguments) => $this->parts($self->service->formatToParts($this->time($arguments[0] ?? null))));
        $this->method($prototype, 'formatRange', 2, fn(JsIntlService $self, array $arguments) => $self->service->formatRange($this->time($arguments[0] ?? null), $this->time($arguments[1] ?? null)));
    }

    private function installCollator(): void
    {
        $prototype = $this->service('Collator', Collator::class);
        $this->boundMethod($prototype, 'compare', 2, fn(Collator $collator, array $arguments) => $collator->compare($this->string($arguments[0] ?? null), $this->string($arguments[1] ?? null)));
    }

    private function installPluralRules(): void
    {
        $prototype = $this->service('PluralRules', PluralRules::class);
        $this->method($prototype, 'select', 1, fn(JsIntlService $self, array $arguments) => $self->service->select($this->number($arguments[0] ?? null)));
    }

    private function installRelativeTimeFormat(): void
    {
        $prototype = $this->service('RelativeTimeFormat', RelativeTimeFormat::class);
        $this->method($prototype, 'format', 2, fn(JsIntlService $self, array $arguments) => $self->service->format($this->number($arguments[0] ?? null), $this->string($arguments[1] ?? null)));
        $this->method($prototype, 'formatToParts', 2, fn(JsIntlService $self, array $arguments) => $this->parts($self->service->formatToParts($this->number($arguments[0] ?? null), $this->string($arguments[1] ?? null))));
    }

    private function installListFormat(): void
    {
        $items = fn(mixed $list) => array_map($this->string(...), $list === null ? [] : $this->engine->iteration->toList($list));
        $prototype = $this->service('ListFormat', ListFormat::class);
        $this->method($prototype, 'format', 1, static fn(JsIntlService $self, array $arguments) => $self->service->format($items($arguments[0] ?? null)));
        $this->method($prototype, 'formatToParts', 1, fn(JsIntlService $self, array $arguments) => $this->parts($self->service->formatToParts($items($arguments[0] ?? null))));
    }

    private function installLocale(): void
    {
        $prototype = $this->engine->newObject();
        $this->constructor($this->intl, 'Locale', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): JsLocale {
            $tag = $arguments[0] ?? null;
            if (!is_string($tag) && !$tag instanceof JsLocale) {
                $this->fail('TypeError', 'First argument to Intl.Locale constructor can\'t be empty or missing');
            }
            return new JsLocale($this->engine->prototypeFor($this->requireNew($newTarget, 'Intl.Locale'), $prototype), $this->locales->canonicalize($tag instanceof JsLocale ? $tag->tag : $tag));
        });
        $this->method($prototype, 'toString', 0, static fn(JsLocale $self) => $self->tag);
        $this->getter($prototype, 'baseName', static fn(JsLocale $self) => $self->tag);
        $this->getter($prototype, 'language', static fn(JsLocale $self) => Locales::language($self->tag));
        $this->getter($prototype, 'region', static fn(JsLocale $self) => preg_match('/-([A-Z]{2}|\d{3})(?:-|$)/', $self->tag, $match) === 1 ? $match[1] : null);
        $this->getter($prototype, 'script', static fn(JsLocale $self) => preg_match('/-([A-Z][a-z]{3})(?:-|$)/', $self->tag, $match) === 1 ? $match[1] : null);
        $prototype->define(JsSymbol::TO_STRING_TAG, 'Intl.Locale', JsObject::HIDDEN | JsObject::READ_ONLY);
    }

    private function installLocaleMethods(): void
    {
        $realm = $this->engine->realm;
        foreach (self::DATE_METHODS as $name => [$required, $defaults]) {
            $this->method($realm->datePrototype, $name, 0, fn(JsDate $self, array $arguments) => is_nan($self->time)
                ? 'Invalid Date'
                : $this->create(DateTimeFormat::class, $arguments[0] ?? null, $arguments[1] ?? null, $required, $defaults)->format($self->time));
        }
        foreach ([$realm->numberPrototype, $realm->bigIntPrototype] as $prototype) {
            $this->method($prototype, 'toLocaleString', 0, fn(mixed $self, array $arguments) => $this->create(NumberFormat::class, $arguments[0] ?? null, $arguments[1] ?? null)->format($this->numeric($self)));
        }
        $this->method($realm->stringPrototype, 'localeCompare', 1, fn(mixed $self, array $arguments) => $this->create(Collator::class, $arguments[1] ?? null, $arguments[2] ?? null)->compare(
            $this->string($self),
            $this->string($arguments[0] ?? null),
        ));
        $listed = fn(JsObject $self, array $arguments) => implode(',', array_map(
            fn(mixed $item) => $item === null || $item === JsNull::Null ? '' : $this->string($this->engine->call($this->engine->properties->getNamed($item, 'toLocaleString'), $item, $arguments, 'toLocaleString')),
            ArrayBuiltins::listFrom($this->engine, $self),
        ));
        $this->method($realm->arrayPrototype, 'toLocaleString', 0, $listed);
    }
}
