<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

final class DesktopTheme
{
    private const COLOR_SCHEME = '/org/gnome/desktop/interface/color-scheme';
    private const CHECK_INTERVAL = 2.0;

    private string $name = 'light';
    private string $stamp = '';
    private float $nextCheck = 0;

    public function __construct(private readonly ?string $directory) {}

    public static function locate(): self
    {
        $config = (string) getenv('XDG_CONFIG_HOME');
        $home = (string) getenv('HOME');

        return new self(match (true) {
            str_starts_with($config, '/') => $config,
            str_starts_with($home, '/') => "$home/.config",
            default => null,
        });
    }

    public function name(float $now): string
    {
        if ($this->directory === null || $now < $this->nextCheck) {
            return $this->name;
        }
        $this->nextCheck = $now + self::CHECK_INTERVAL;
        $files = ["$this->directory/dconf/user", "$this->directory/gtk-4.0/settings.ini", "$this->directory/gtk-3.0/settings.ini"];
        clearstatcache();
        $stamp = implode(':', array_map(static fn(string $file) => is_file($file) ? filemtime($file) . '-' . fileinode($file) : '', $files));
        if ($stamp !== $this->stamp) {
            $this->stamp = $stamp;
            $this->name = self::isDark($files[0], array_slice($files, 1)) ? 'dark' : 'light';
        }

        return $this->name;
    }

    /** @param list<string> $settings */
    private static function isDark(string $database, array $settings): bool
    {
        $scheme = SettingsDatabase::parse((string) @file_get_contents($database))?->text(self::COLOR_SCHEME);
        if ($scheme !== null) {
            return $scheme === 'prefer-dark';
        }
        foreach ($settings as $file) {
            $text = (string) @file_get_contents($file);
            if (preg_match('/^\s*gtk-application-prefer-dark-theme\s*=\s*(\w+)/m', $text, $match) === 1) {
                return in_array(strtolower($match[1]), ['1', 'true'], true);
            }
            if (preg_match('/^\s*gtk-theme-name\s*=\s*(.+)$/m', $text, $match) === 1) {
                return preg_match('/dark/i', $match[1]) === 1;
            }
        }

        return false;
    }
}
