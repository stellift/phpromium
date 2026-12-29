<?php

declare(strict_types=1);

namespace Phpromium\Shell\Start;

use Phpromium\Browser\ImageLoader;
use Phpromium\Shell\Icons\FaviconLoader;
use Phpromium\Shell\Palette\Visits;
use Phpromium\Shell\Tabs\Address;

final class StartSites
{
    private const COUNT = 6;
    private const ICON_URL = 'about:icon?';
    private const NAMES = [
        'pt.wikipedia.org' => 'Wikipédia',
        'news.ycombinator.com' => 'Hacker News',
        'php.net' => 'php.net',
        'github.com' => 'GitHub',
        'developer.mozilla.org' => 'MDN',
        'lobste.rs' => 'Lobsters',
    ];

    public function __construct(private readonly Visits $visits, private readonly FaviconLoader $icons) {}

    /** @return list<string> */
    public static function hosts(): array
    {
        return array_keys(self::NAMES);
    }

    public function markup(): string
    {
        $markup = '';
        foreach ($this->addresses() as $host => $address) {
            $name = htmlspecialchars(self::NAMES[$host] ?? $host);
            $icon = $this->icons->of($host) === null ? '<b>' . strtoupper(substr($name, 0, 1)) . '</b>' : '<b class=known><img alt="" src="' . self::ICON_URL . htmlspecialchars($host) . '"></b>';
            $markup .= '<a href="' . htmlspecialchars($address) . "\" title=\"$name\">$icon<span>$name</span></a>";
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

    public function provideIcons(ImageLoader $images): void
    {
        foreach (array_keys($this->addresses()) as $host) {
            $icon = $this->icons->of($host);
            $icon === null || $images->provide(self::ICON_URL . $host, $icon);
        }
    }
}
