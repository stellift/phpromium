<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class ImportRule
{
    private const SOURCE = '/^(?:url\(\s*(?<quoted>"[^"]*"|\'[^\']*\')\s*\)|url\(\s*(?<bare>[^)\s]*)\s*\)|(?<string>"[^"]*"|\'[^\']*\'))\s*(?<rest>.*)$/is';

    private function __construct(public string $url, public ?string $layer, public string $media, public bool $isSupported) {}

    public static function parse(string $source): ?self
    {
        if (!preg_match(self::SOURCE, trim($source), $match)) {
            return null;
        }
        $rest = $match['rest'];
        $layer = null;
        if (preg_match('/^layer(?:\(\s*([^)]*?)\s*\))?(?![\w-])\s*/i', $rest, $found)) {
            $layer = $found[1] ?? '';
            $rest = substr($rest, strlen($found[0]));
        }
        $isSupported = true;
        if (preg_match('/^supports(\((?:[^()]++|(?1))*+\))\s*/i', $rest, $found)) {
            $isSupported = SupportsQuery::matches($found[1]);
            $rest = substr($rest, strlen($found[0]));
        }

        return new self(CssString::unquote($match['quoted'] ?: $match['bare'] ?: $match['string']), $layer, $rest, $isSupported);
    }

    public function isActive(): bool
    {
        return $this->isSupported && $this->url !== '' && MediaQuery::matches($this->media);
    }
}
