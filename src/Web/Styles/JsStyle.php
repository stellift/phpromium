<?php

declare(strict_types=1);

namespace Phpromium\Web\Styles;

use Phpromium\Css\PropertyNames;
use Phpromium\Css\Stylesheet;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\TreeMutator;

final class JsStyle extends JsObject
{
    private const UNITLESS = ['opacity', 'z-index', 'line-height', 'font-weight', 'flex', 'flex-grow', 'flex-shrink', 'order'];
    private const IMPORTANT = '/\s*!\s*important\s*$/i';

    /** @var array<string,string> */
    private static array $propertyNames = [];

    private ?string $source = null;
    /** @var array<string,array{string,string}> */
    private array $declarations = [];

    public function __construct(?JsObject $prototype, private readonly Node $node, private readonly bool $isComputed, private readonly TreeMutator $tree)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'CSSStyleDeclaration';
    }

    private static function propertyName(string $key): string
    {
        return self::$propertyNames[$key] ??= $key === 'cssFloat' ? 'float' : strtolower(preg_replace('/(?<!^)[A-Z]|^(?=(?:webkit|moz|ms)[A-Z])|^[A-Z]/', '-$0', $key));
    }

    /** @return array<string,array{string,string}> */
    private function declarations(): array
    {
        $source = $this->node->attribute('style') ?? '';
        if ($source === $this->source) {
            return $this->declarations;
        }
        $this->source = $source;
        $this->declarations = [];
        foreach (Stylesheet::split($source, ';') as $declaration) {
            [$name, $value] = explode(':', $declaration, 2) + [1 => ''];
            $name = trim($name);
            $value = trim($value);
            if ($value !== '') {
                $isImportant = str_contains($value, '!') && preg_match(self::IMPORTANT, $value) === 1;
                $this->declarations[str_starts_with($name, '--') ? $name : strtolower($name)] = $isImportant ? [preg_replace(self::IMPORTANT, '', $value), 'important'] : [$value, ''];
            }
        }

        return $this->declarations;
    }

    public function read(string $name): string
    {
        if (!$this->isComputed) {
            return $this->declarations()[$name][0] ?? '';
        }
        if (str_starts_with($name, '--')) {
            return $this->node->customProperties?->get($name) ?? '';
        }
        if ($name === 'display') {
            return ResolvedDisplay::of($this->node);
        }
        $style = $this->node->style;
        $value = $style[$name] ?? $style[PropertyNames::normalize($name) ?? ''] ?? '';

        return match (true) {
            is_string($value) => $value,
            in_array($name, self::UNITLESS, true) => Conversions::floatToString((float) $value),
            is_int($value), is_float($value) => Conversions::floatToString((float) $value) . 'px',
            default => '',
        };
    }

    public function priority(string $name): string
    {
        return $this->isComputed ? '' : $this->declarations()[$name][1] ?? '';
    }

    public function write(string $name, string $value, string $priority = ''): void
    {
        $declarations = $this->declarations();
        $value = trim($value);
        if ($this->isComputed || ($declarations[$name] ?? ['', '']) === [$value, $value === '' ? '' : $priority]) {
            return;
        }
        if ($value === '') {
            unset($declarations[$name]);
        } else {
            $declarations[$name] = [$value, $priority];
        }
        $text = '';
        foreach ($declarations as $property => [$item, $itemPriority]) {
            $text .= ($text === '' ? '' : ' ') . "$property: $item" . ($itemPriority === '' ? ';' : ' !important;');
        }
        $this->tree->setAttribute($this->node, 'style', $text);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->isComputed ? $this->node->style : $this->declarations()));
    }

    public function text(): string
    {
        return $this->isComputed ? '' : $this->node->attribute('style') ?? '';
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if (is_int($key)) {
            return $this->names()[$key] ?? null;
        }
        if ($key === '' || $key[0] === "\0" || $this->prototype?->has($key)) {
            return parent::get($key, $receiver);
        }

        return $this->read(self::propertyName($key));
    }

    public function set(string|int $key, mixed $value): bool
    {
        $text = $this->tree->toText($value, true);
        if ($key === 'cssText') {
            $this->isComputed || $this->tree->setAttribute($this->node, 'style', $text);
        } elseif (is_string($key) && $key !== '' && $key[0] !== "\0") {
            $this->write(self::propertyName($key), $text);
        }

        return true;
    }

    public function has(string|int $key): bool
    {
        return !is_string($key) || $key === '' || $key[0] !== "\0" || parent::has($key);
    }
}
