<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

use Phpromium\Js\Runtime\UnicodeNormalizer;

final class Collator
{
    private const PUNCTUATION = "\t\n\v\f\r _-,;:!?.'\"()[]{}@*/\\&#%`^+<=>|~\$";
    private const MAX_CACHED = 5000;

    /** @var array<string,array{string,string}> */
    private array $keys = [];
    private readonly string $sensitivity;
    private readonly bool $isNumeric;
    private readonly bool $isUpperFirst;
    private readonly string $usage;

    public function __construct(public readonly string $locale, Options $options)
    {
        $this->usage = $options->choice('usage', ['sort', 'search'], 'sort');
        $this->sensitivity = $options->choice('sensitivity', ['base', 'accent', 'case', 'variant'], 'variant');
        $this->isNumeric = $options->flag('numeric') ?? false;
        $this->isUpperFirst = $options->choice('caseFirst', ['upper', 'lower', 'false'], 'false') === 'upper';
    }

    public function compare(string $left, string $right): int
    {
        if ($left === $right) {
            return 0;
        }
        [$leftBase, $leftAccents] = $this->key($left);
        [$rightBase, $rightAccents] = $this->key($right);
        $order = strcmp($leftBase, $rightBase);
        if ($order === 0 && in_array($this->sensitivity, ['accent', 'variant'], true)) {
            $order = strcmp($leftAccents, $rightAccents);
        }
        if ($order === 0 && in_array($this->sensitivity, ['case', 'variant'], true)) {
            $order = strcmp(UnicodeNormalizer::stripMarks($right), UnicodeNormalizer::stripMarks($left));
            $order = $this->isUpperFirst ? -$order : $order;
        }

        return $order <=> 0;
    }

    /** @return array{string,string} */
    private function key(string $text): array
    {
        if (isset($this->keys[$text])) {
            return $this->keys[$text];
        }
        if (count($this->keys) >= self::MAX_CACHED) {
            $this->keys = [];
        }
        static $order = null;
        $order ??= self::order();
        $folded = strtolower(UnicodeNormalizer::decompose($text));
        $base = UnicodeNormalizer::stripMarks($folded);
        if ($this->isNumeric) {
            $base = preg_replace_callback('/0*(\d+)/', static fn(array $match) => '0' . chr(min(255, strlen($match[1]))) . $match[1], $base);
        }

        return $this->keys[$text] = [strtr($base, $order), $folded];
    }

    /** @return array<string,string> */
    private static function order(): array
    {
        $order = [];
        foreach (str_split(self::PUNCTUATION) as $position => $character) {
            $order[$character] = chr($position + 1);
        }

        return $order;
    }

    /** @return array<string,mixed> */
    public function resolvedOptions(): array
    {
        return [
            'locale' => $this->locale, 'usage' => $this->usage, 'sensitivity' => $this->sensitivity, 'ignorePunctuation' => false,
            'collation' => 'default', 'numeric' => $this->isNumeric, 'caseFirst' => $this->isUpperFirst ? 'upper' : 'false',
        ];
    }
}
