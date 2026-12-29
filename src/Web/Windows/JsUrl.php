<?php

declare(strict_types=1);

namespace Phpromium\Web\Windows;

use Phpromium\Js\Runtime\JsObject;
use Uri\WhatWg\Url;

final class JsUrl extends JsObject
{
    public ?JsSearchParams $parameters = null;

    public function __construct(?JsObject $prototype, public Url $url)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'URL';
    }

    public function change(string $part, string $value): bool
    {
        $changed = UrlParts::with($this->url, $part, $value);
        if ($changed === null) {
            return false;
        }
        $this->url = $changed;
        if ($this->parameters !== null && ($part === 'search' || $part === 'href')) {
            $this->parameters->entries = JsSearchParams::parse($changed->getQuery() ?? '');
        }

        return true;
    }
}
