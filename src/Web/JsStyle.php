<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Closure;
use Phpromium\Css\Stylesheet;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsObject;

final class JsStyle extends JsObject
{
    private const UNITLESS = ['opacity', 'z-index', 'line-height', 'font-weight', 'flex', 'flex-grow', 'flex-shrink', 'order'];

    /** @param Closure(): void $onChange */
    public function __construct(?JsObject $prototype, private readonly Node $node, private readonly bool $isComputed, private readonly Closure $onChange)
    {
        parent::__construct($prototype);
    }

    public static function propertyName(string $key): string
    {
        return $key === 'cssFloat' ? 'float' : strtolower(preg_replace('/(?<!^)[A-Z]|^(?=webkit|moz)|^[A-Z]/', '-$0', $key));
    }

    /** @return array<string,string> */
    private function declarations(): array
    {
        $declarations = [];
        foreach (Stylesheet::split($this->node->attribute('style') ?? '', ';') as $declaration) {
            [$name, $value] = explode(':', $declaration, 2) + [1 => ''];
            if (trim($value) !== '') {
                $declarations[strtolower(trim($name))] = trim($value);
            }
        }

        return $declarations;
    }

    public function read(string $name): string
    {
        if (!$this->isComputed) {
            return $this->declarations()[$name] ?? '';
        }
        if (str_starts_with($name, '--')) {
            return $this->node->customProperties?->get($name) ?? '';
        }
        $value = $this->node->style[$name] ?? '';

        return match (true) {
            is_string($value) => $value,
            in_array($name, self::UNITLESS, true) => Conversions::floatToString((float) $value),
            is_int($value), is_float($value) => Conversions::floatToString((float) $value) . 'px',
            default => '',
        };
    }

    public function write(string $name, string $value): void
    {
        if ($this->isComputed) {
            return;
        }
        $declarations = $this->declarations();
        if (($declarations[$name] ?? '') === $value) {
            return;
        }
        unset($declarations[$name]);
        if ($value !== '') {
            $declarations[$name] = $value;
        }
        $this->replace(implode('; ', array_map(static fn(string $key, string $item) => "$key: $item", array_keys($declarations), $declarations)));
    }

    private function replace(string $text): void
    {
        $this->node->setAttribute('style', $text);
        ($this->onChange)();
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if ($key === 'cssText') {
            return $this->node->attribute('style') ?? '';
        }
        if (is_int($key) || str_starts_with($key, "\0") || $this->prototype?->has($key)) {
            return parent::get($key, $receiver);
        }

        return $this->read(self::propertyName($key));
    }

    public function set(string|int $key, mixed $value): bool
    {
        $text = is_scalar($value) ? (string) $value : '';
        $key === 'cssText' ? $this->replace($text) : $this->write(self::propertyName((string) $key), $text);

        return true;
    }

    public function has(string|int $key): bool
    {
        return true;
    }
}
