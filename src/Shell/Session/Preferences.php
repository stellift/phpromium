<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

use Phpromium\Shell\ShellLayout;

final class Preferences
{
    public string $theme = 'light';
    public int $sidebarWidth = ShellLayout::DEFAULT_SIDEBAR;
    public bool $isCollapsed = false;

    private function __construct(private readonly ?JsonFile $file) {}

    public static function load(?string $directory): self
    {
        $preferences = new self($directory === null ? null : new JsonFile("$directory/preferences.json"));
        $data = $preferences->file?->read() ?? [];
        $preferences->theme = ($data['theme'] ?? '') === 'dark' ? 'dark' : 'light';
        $preferences->sidebarWidth = max(ShellLayout::MIN_SIDEBAR, min(ShellLayout::MAX_SIDEBAR, (int) ($data['sidebarWidth'] ?? ShellLayout::DEFAULT_SIDEBAR)));
        $preferences->isCollapsed = ($data['isCollapsed'] ?? false) === true;

        return $preferences;
    }

    public function save(): void
    {
        $this->file?->write(['theme' => $this->theme, 'sidebarWidth' => $this->sidebarWidth, 'isCollapsed' => $this->isCollapsed]);
    }
}
