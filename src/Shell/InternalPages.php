<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Browser\PageLoader;
use Phpromium\Shell\Dither\IrisImage;
use Phpromium\Shell\Tabs\Address;

final class InternalPages
{
    public const CRASH_URL = 'about:crash';

    public string $theme = 'light';

    public function find(string $url): ?string
    {
        return match (true) {
            $url === PageLoader::HOME_URL => $this->home(),
            str_starts_with($url, self::CRASH_URL . '?') => $this->message(
                'This page closed unexpectedly',
                'The browser ran out of memory or hit an error while showing it. The other tabs were kept.',
                Address::wanted($url),
            ),
            default => null,
        };
    }

    private function home(): string
    {
        return $this->fill('home.html', ['{{iris}}' => IrisImage::whole(Theme::named($this->theme))]);
    }

    public function error(string $message, string $url): string
    {
        return $this->message('Something went wrong', $message, $url);
    }

    private function message(string $title, string $message, string $url): string
    {
        return $this->fill('message.html', [
            '{{iris}}' => IrisImage::broken(Theme::named($this->theme)),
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
