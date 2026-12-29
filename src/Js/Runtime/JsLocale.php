<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsLocale extends JsObject
{
    public function __construct(?JsObject $prototype, public readonly string $tag)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'Intl.Locale';
    }
}
