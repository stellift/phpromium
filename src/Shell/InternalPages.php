<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Browser\PageLoader;
use Phpromium\Shell\Icons\Mark;
use Phpromium\Shell\Session\Preferences;
use Phpromium\Shell\Start\Poster;
use Phpromium\Shell\Start\StartSites;
use Phpromium\Shell\Start\Swatch;
use Phpromium\Shell\Tabs\Address;

final class InternalPages
{
    public const CRASH_URL = 'about:crash';
    public const COLORS_URL = 'about:colors';

    public function __construct(private readonly StartSites $sites, private readonly Preferences $preferences) {}

    public function find(string $url): ?string
    {
        return match (true) {
            $url === PageLoader::HOME_URL => $this->home(),
            str_starts_with($url, self::CRASH_URL . '?') => $this->message(
                'broken crimson',
                self::brokenMark(),
                'This page closed unexpectedly',
                'The browser ran out of memory or hit an error while showing it. The other tabs were kept.',
                Address::wanted($url),
            ),
            default => null,
        };
    }

    private function home(): string
    {
        $poster = Poster::pick(Theme::named($this->preferences->theme), $this->preferences->colors);

        return $this->fill('home.html', [
            '{{ground}}' => $poster->ground->value,
            '{{mark}}' => Mark::markup($poster->body, $poster->band, ''),
            '{{field}}' => $poster->field->value,
            '{{button}}' => $poster->button->value,
            '{{band}}' => $poster->button->color(),
            '{{sites}}' => $this->sites->markup($poster->tiles),
        ]);
    }

    public function error(string $message, string $url): string
    {
        return $this->message('leaving cobalt', Mark::markup(Swatch::Snow, Swatch::Ice, ''), 'Something went wrong', $message, $url);
    }

    private static function brokenMark(): string
    {
        $markup = '';
        foreach (Mark::cases() as $index => $piece) {
            $markup .= $piece->alone(Swatch::Snow, Swatch::Night, "class=m$index");
        }

        return $markup;
    }

    private function message(string $scene, string $drawing, string $title, string $message, string $url): string
    {
        return $this->fill('message.html', [
            '{{scene}}' => $scene,
            '{{drawing}}' => $drawing,
            '{{button}}' => $this->preferences->theme === 'dark' ? Swatch::Snow->value : Swatch::Night->value,
            '{{title}}' => htmlspecialchars($title),
            '{{message}}' => htmlspecialchars($message),
            '{{url}}' => htmlspecialchars($url),
        ]);
    }

    /** @param array<string,string> $values */
    private function fill(string $file, array $values): string
    {
        $page = $this->preferences->theme === 'dark' ? Swatch::Night : Swatch::Snow;

        return strtr((string) file_get_contents(dirname(__DIR__) . "/Browser/$file"), ['{{page}}' => $page->value, '{{swatches}}' => Swatch::stylesheet()] + $values);
    }
}
