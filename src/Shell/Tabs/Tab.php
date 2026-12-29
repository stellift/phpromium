<?php

declare(strict_types=1);

namespace Phpromium\Shell\Tabs;

use Phpromium\Browser\History;

final class Tab
{
    private static int $count = 0;

    public readonly int $id;
    public readonly History $history;
    public float $scroll = 0;
    /** @var ?array{w:int,h:int,rows:list<string>,alpha:bool,key:string} */
    public ?array $favicon = null;
    public ?Snapshot $snapshot = null;

    public function __construct(public string $url, public string $title = '')
    {
        $this->id = ++self::$count;
        $this->history = new History();
    }

    public function label(): string
    {
        return $this->title !== '' ? $this->title : Address::describe($this->url);
    }
}
