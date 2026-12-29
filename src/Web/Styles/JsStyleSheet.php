<?php

declare(strict_types=1);

namespace Phpromium\Web\Styles;

use Closure;
use Phpromium\Js\Runtime\JsObject;

final class JsStyleSheet extends JsObject
{
    /** @var list<string> */
    private array $rules = [];
    /** @var array<int,Closure(): void> */
    public array $adopters = [];
    public bool $isDisabled = false;

    public function __construct(?JsObject $prototype, public readonly mixed $owner, string $text)
    {
        parent::__construct($prototype);
        $this->rules = self::splitRules($text);
    }

    public function className(): string
    {
        return 'CSSStyleSheet';
    }

    /** @return list<string> */
    public function rules(): array
    {
        return $this->rules;
    }

    public function text(): string
    {
        return $this->isDisabled ? '' : implode("\n", $this->rules);
    }

    public function replace(string $text): void
    {
        $this->rules = self::splitRules($text);
        $this->notify();
    }

    public function insert(string $rule, int $index): void
    {
        array_splice($this->rules, $index, 0, [$rule]);
        $this->notify();
    }

    public function remove(int $index): void
    {
        array_splice($this->rules, $index, 1);
        $this->notify();
    }

    public function notify(): void
    {
        foreach ($this->adopters as $adopter) {
            $adopter();
        }
    }

    /** @return list<string> */
    private static function splitRules(string $text): array
    {
        $text = preg_replace('~/\*.*?\*/~s', '', $text);
        $rules = [];
        $start = $depth = 0;
        preg_match_all('/"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|[{};]/s', $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$mark, $offset]) {
            $depth += $mark === '{' ? 1 : ($mark === '}' ? -1 : 0);
            if ($depth <= 0 && ($mark === '}' || $mark === ';')) {
                $rules[] = trim(substr($text, $start, $offset + 1 - $start));
                $start = $offset + 1;
                $depth = 0;
            }
        }

        return array_values(array_filter($rules, static fn(string $rule) => $rule !== '' && $rule !== ';'));
    }
}
