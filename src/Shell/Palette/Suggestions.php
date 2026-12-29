<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Net\Url;
use Phpromium\Shell\Icons\Icon;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Tabs\Tab;
use Phpromium\Shell\Tabs\TabList;

final class Suggestions
{
    /** @return list<Suggestion> */
    public static function find(string $text, bool $isTyped, TabList $tabs, Visits $visits, int $limit): array
    {
        $query = $isTyped ? trim($text) : '';
        $found = $query === '' ? [] : [self::direct($query)];
        $addresses = [];
        foreach ($tabs->tabs as $tab) {
            if ($tab !== $tabs->active && self::matches($query, $tab->url, $tab->label())) {
                $addresses[$tab->url] = true;
                $found[] = self::openTab($tab);
            }
        }
        foreach ($visits->latest() as $url => $title) {
            if (!isset($addresses[$url]) && $url !== $tabs->active->url && self::matches($query, $url, $title)) {
                $found[] = new Suggestion(Icon::Clock, $title, Address::compact($url), 'Open', $url);
            }
        }

        return array_slice($found, 0, $limit);
    }

    private static function direct(string $query): Suggestion
    {
        $url = Url::fromUserInput($query);
        $isSearch = str_starts_with($url, Url::fromUserInput(''));

        return $isSearch
            ? new Suggestion(Icon::Search, $query, 'DuckDuckGo', 'Search', $url)
            : new Suggestion(Icon::Globe, Address::compact($url), '', 'Go to', $url);
    }

    private static function openTab(Tab $tab): Suggestion
    {
        return new Suggestion(Icon::Tab, $tab->label(), Address::compact($tab->url), 'Switch to tab', $tab->url, $tab->id);
    }

    private static function matches(string $query, string $url, string $title): bool
    {
        foreach (preg_split('/\s+/', $query, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (stripos($url, $word) === false && stripos($title, $word) === false) {
                return false;
            }
        }

        return true;
    }
}
