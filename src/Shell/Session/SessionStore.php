<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

use Phpromium\Shell\Tabs\Tab;
use Phpromium\Shell\Tabs\TabList;

final class SessionStore
{
    private readonly JsonFile $file;

    public function __construct(private readonly string $directory)
    {
        $this->file = new JsonFile($directory . '/session-' . getmypid() . '.json');
    }

    public function save(TabList $list): void
    {
        $this->file->write([
            'active' => $list->indexOf($list->active),
            'tabs' => array_map(static fn(Tab $tab) => ['url' => $tab->url, 'title' => $tab->title, 'scroll' => $tab->scroll], $list->tabs),
        ]);
    }

    public function close(): void
    {
        $this->file->delete();
    }

    /** @return list<array{url:string,title:string,scroll:float,wasActive:bool}> tabs of sessions that ended without closing */
    public function recover(): array
    {
        $tabs = [];
        foreach (glob("$this->directory/session-*.json") ?: [] as $path) {
            $process = (int) substr(basename($path, '.json'), strlen('session-'));
            if ($process !== getmypid() && is_dir("/proc/$process")) {
                continue;
            }
            $file = new JsonFile($path);
            $session = $file->read();
            foreach (is_array($session['tabs'] ?? null) ? $session['tabs'] : [] as $index => $tab) {
                if (is_string($tab['url'] ?? null)) {
                    $tabs[] = ['url' => $tab['url'], 'title' => (string) ($tab['title'] ?? ''), 'scroll' => (float) ($tab['scroll'] ?? 0), 'wasActive' => $index === ($session['active'] ?? 0)];
                }
            }
            $file->delete();
        }

        return $tabs;
    }
}
