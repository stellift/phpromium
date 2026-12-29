<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\Strings;

final class JsSearchParams extends JsObject
{
    /** @param list<array{string,string}> $entries */
    public function __construct(?JsObject $prototype, public array $entries, private readonly ?JsUrl $owner = null)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'URLSearchParams';
    }

    /** @return list<array{string,string}> */
    public static function parse(string $query): array
    {
        $entries = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair !== '') {
                [$name, $value] = explode('=', $pair, 2) + [1 => ''];
                $entries[] = [Strings::repair(urldecode($name)), Strings::repair(urldecode($value))];
            }
        }

        return $entries;
    }

    public function text(): string
    {
        $encode = static fn(string $text) => str_replace('%2A', '*', urlencode(Strings::toWellFormed($text)));

        return implode('&', array_map(static fn(array $entry) => $encode($entry[0]) . '=' . $encode($entry[1]), $this->entries));
    }

    /** @param list<array{string,string}> $entries */
    public function update(array $entries): void
    {
        $this->entries = array_values($entries);
        if ($this->owner !== null) {
            $this->owner->url = UrlParts::with($this->owner->url, 'search', $this->text()) ?? $this->owner->url;
        }
    }
}
