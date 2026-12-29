<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

use Phpromium\Shell\ShellLayout;
use Phpromium\Shell\Start\Poster;

final class Preferences
{
    public private(set) string $theme = 'light';
    public ThemeChoice $choice = ThemeChoice::Light {
        set {
            $this->choice = $value;
            $this->follow(0);
        }
    }
    public int $sidebarWidth = ShellLayout::DEFAULT_SIDEBAR;
    public bool $isCollapsed = false;
    public int $colors = 0;

    private function __construct(private readonly ?JsonFile $file, private readonly DesktopTheme $desktop) {}

    public static function load(?string $directory, ?DesktopTheme $desktop = null): self
    {
        $preferences = new self($directory === null ? null : new JsonFile("$directory/preferences.json"), $desktop ?? new DesktopTheme(null));
        $data = $preferences->file?->read() ?? [];
        $preferences->choice = ThemeChoice::tryFrom((string) ($data['theme'] ?? '')) ?? ($directory === null ? ThemeChoice::Light : ThemeChoice::Automatic);
        $preferences->sidebarWidth = max(ShellLayout::MIN_SIDEBAR, min(ShellLayout::MAX_SIDEBAR, (int) ($data['sidebarWidth'] ?? ShellLayout::DEFAULT_SIDEBAR)));
        $preferences->isCollapsed = ($data['isCollapsed'] ?? false) === true;
        $preferences->colors = max(0, (int) ($data['colors'] ?? 0)) % Poster::COUNT;

        return $preferences;
    }

    public function follow(float $now): bool
    {
        $previous = $this->theme;
        $this->theme = $this->choice === ThemeChoice::Automatic ? $this->desktop->name($now) : $this->choice->value;

        return $this->theme !== $previous;
    }

    public function chooseNext(float $now): void
    {
        $this->choice = $this->choice->next($this->desktop->name($now));
        $this->save();
    }

    public function save(): void
    {
        $this->file?->write(['theme' => $this->choice->value, 'sidebarWidth' => $this->sidebarWidth, 'isCollapsed' => $this->isCollapsed, 'colors' => $this->colors]);
    }
}
