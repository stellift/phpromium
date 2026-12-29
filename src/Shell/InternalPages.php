<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Browser\Page;
use Phpromium\Browser\PageLoader;
use Phpromium\Css\ColorScheme;
use Phpromium\Css\Viewport;
use Phpromium\Shell\Icons\Mark;
use Phpromium\Shell\Stage\Sky;
use Phpromium\Shell\Start\StartSites;
use Phpromium\Shell\Tabs\Address;

final class InternalPages
{
    public const CRASH_URL = 'about:crash';
    private const SKY_URL = 'about:sky';

    public function __construct(private readonly StartSites $sites) {}

    public function find(string $url): ?string
    {
        return match (true) {
            $url === PageLoader::HOME_URL => self::fill('home.html', ['{{sites}}' => $this->sites->markup()]),
            str_starts_with($url, self::CRASH_URL . '?') => self::message(
                'broken',
                'This page closed unexpectedly',
                'The browser ran out of memory or hit an error. The other tabs were kept.',
                Address::wanted($url),
            ),
            default => null,
        };
    }

    public function error(string $message, string $url): string
    {
        return self::message('leaving', 'Something went wrong', $message, $url);
    }

    public function provideImages(Page $page): void
    {
        $page->imageLoader->provide(self::skyReference(), Sky::image((int) Viewport::$width, (int) Viewport::$height, Theme::named(ColorScheme::current())));
        $this->sites->provideIcons($page->imageLoader);
    }

    /** @return bool whether the page needs a new layout */
    public function dress(Page $page): bool
    {
        $sky = $page->isInternal ? $page->document->find('img') : null;
        if ($sky === null || $sky->attribute('src') === self::skyReference()) {
            return false;
        }
        $this->provideImages($page);
        $sky->setAttribute('src', self::skyReference());

        return true;
    }

    private static function skyReference(): string
    {
        return self::SKY_URL . '?' . ColorScheme::current() . '-' . (int) Viewport::$width . '-' . (int) Viewport::$height;
    }

    private static function message(string $scene, string $title, string $message, string $url): string
    {
        return self::fill('message.html', [
            '{{scene}}' => $scene,
            '{{title}}' => htmlspecialchars($title),
            '{{message}}' => htmlspecialchars($message),
            '{{url}}' => htmlspecialchars($url),
        ]);
    }

    /** @param array<string,string> $values */
    private static function fill(string $file, array $values): string
    {
        $colors = ':root{' . self::colors(Theme::light()) . '}@media (prefers-color-scheme:dark){:root{' . self::colors(Theme::dark()) . '}}';

        return strtr((string) file_get_contents(dirname(__DIR__) . "/Browser/$file"), ['{{colors}}' => $colors, '{{sky}}' => self::skyReference(), '{{mark}}' => Mark::markup()] + $values);
    }

    private static function colors(Theme $theme): string
    {
        $colors = [
            'ground' => $theme->ground,
            'paper' => $theme->paper,
            'field' => $theme->field,
            'line' => $theme->line,
            'ink' => $theme->ink,
            'muted' => $theme->muted,
            'accent' => $theme->accent,
            'band' => $theme->band,
            'hover' => $theme->hover,
        ];

        return implode(';', array_map(static fn(string $name, array $color) => "--$name:rgba(" . implode(',', $color) . ')', array_keys($colors), $colors));
    }
}
