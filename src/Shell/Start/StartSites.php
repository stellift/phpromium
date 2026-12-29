<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\Png;
use Phpromium\Shell\Icons\FaviconLoader;
use Phpromium\Shell\Palette\Visits;
use Phpromium\Shell\Tabs\Address;

final class StartSites
{
    private const COUNT = 6;
    private const ICON_SIZE = 24;
    private const LIGHT_TILE = [214, 233, 249, 1.0];
    private const DARK_TILE = [27, 40, 68, 1.0];
    private const NAMES = [
        'pt.wikipedia.org' => 'Wikipédia',
        'news.ycombinator.com' => 'Hacker News',
        'php.net' => 'php.net',
        'github.com' => 'GitHub',
        'developer.mozilla.org' => 'MDN',
        'lobste.rs' => 'Lobsters',
    ];

    public function __construct(private readonly Visits $visits, private readonly FaviconLoader $icons) {}

    public function markup(Theme $theme): string
    {
        $markup = '';
        foreach ($this->addresses() as $host => $address) {
            $name = htmlspecialchars(self::NAMES[$host] ?? $host);
            $icon = $this->icon($host, $theme) ?? '<b>' . strtoupper($name[0]) . '</b>';
            $markup .= '<a href="' . htmlspecialchars($address) . "\">$icon<span>$name</span></a>";
        }

        return $markup;
    }

    /** @return array<string,string> addresses by host, the latest visits first */
    private function addresses(): array
    {
        $addresses = [];
        foreach (array_keys($this->visits->latest()) as $url) {
            if (preg_match('~^(https?://)(?:[^/?#@]*@)?([^/?#]+)~i', $url, $match) === 1) {
                $addresses[Address::host($url)] ??= "$match[1]$match[2]/";
            }
        }
        foreach (array_keys(self::NAMES) as $host) {
            $addresses[$host] ??= "https://$host/";
        }

        return array_slice($addresses, 0, self::COUNT, true);
    }

    private function icon(string $host, Theme $theme): ?string
    {
        $icon = $this->icons->of($host);
        if ($icon === null) {
            return null;
        }
        $size = self::ICON_SIZE;
        $canvas = new Canvas($size, $size);
        $canvas->fillRect(0, 0, $size, $size, $theme->isDark ? self::DARK_TILE : self::LIGHT_TILE);
        $canvas->drawImage(0, 0, $size, $size, $icon, $icon['key']);

        return "<img width=$size height=$size alt=\"\" src=\"data:image/png;base64," . base64_encode(Png::encode($size, $canvas->rows)) . '">';
    }
}
