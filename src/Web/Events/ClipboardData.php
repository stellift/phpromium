<?php

declare(strict_types=1);

namespace Phpromium\Web\Events;

use Phpromium\Js\Runtime\JsObject;

final class ClipboardData extends JsObject
{
    private const PLAIN_FORMATS = ['text', 'text/plain'];

    public function __construct(?JsObject $prototype, public private(set) string $text)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'DataTransfer';
    }

    public function read(string $format): string
    {
        return self::isPlain($format) ? $this->text : '';
    }

    public function write(string $format, string $text): void
    {
        $this->text = self::isPlain($format) ? $text : $this->text;
    }

    /** @return list<string> */
    public function formats(): array
    {
        return $this->text === '' ? [] : ['text/plain'];
    }

    private static function isPlain(string $format): bool
    {
        return in_array(strtolower($format), self::PLAIN_FORMATS, true);
    }
}
