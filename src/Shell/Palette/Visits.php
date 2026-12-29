<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

final class Visits
{
    private const MAX_ENTRIES = 200;

    /** @var array<string,string> titles by address, latest last */
    private array $titles = [];

    public function add(string $url, string $title): void
    {
        unset($this->titles[$url]);
        $this->titles = array_slice([...$this->titles, $url => $title], -self::MAX_ENTRIES, null, true);
    }

    /** @return array<string,string> */
    public function latest(): array
    {
        return array_reverse($this->titles, true);
    }
}
