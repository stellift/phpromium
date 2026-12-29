<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Browser\PageLoader;
use Phpromium\Shell\Icons\Elephant;
use Phpromium\Shell\Tabs\Address;

final class InternalPages
{
    public const CRASH_URL = 'about:crash';

    private const DRAWING = 'class=elephant';

    public string $theme = 'light';

    public function __construct(private readonly StartSites $sites) {}

    public function find(string $url): ?string
    {
        return match (true) {
            $url === PageLoader::HOME_URL => $this->home(),
            str_starts_with($url, self::CRASH_URL . '?') => $this->message(
                Elephant::fainted(Theme::named($this->theme), self::DRAWING),
                'This page closed unexpectedly',
                'The browser ran out of memory or hit an error while showing it. The other tabs were kept.',
                Address::wanted($url),
            ),
            default => null,
        };
    }

    private function home(): string
    {
        return $this->fill('home.html', ['{{elephant}}' => Elephant::Head->markup(Theme::named($this->theme), self::DRAWING), '{{sites}}' => $this->sites->markup(Theme::named($this->theme))]);
    }

    public function error(string $message, string $url): string
    {
        return $this->message(Elephant::Body->markup(Theme::named($this->theme), self::DRAWING), 'Something went wrong', $message, $url);
    }

    private function message(string $elephant, string $title, string $message, string $url): string
    {
        return $this->fill('message.html', [
            '{{elephant}}' => $elephant,
            '{{title}}' => htmlspecialchars($title),
            '{{message}}' => htmlspecialchars($message),
            '{{url}}' => htmlspecialchars($url),
        ]);
    }

    /** @param array<string,string> $values */
    private function fill(string $file, array $values): string
    {
        return strtr((string) file_get_contents(dirname(__DIR__) . "/Browser/$file"), ['{{theme}}' => $this->theme] + $values);
    }
}
