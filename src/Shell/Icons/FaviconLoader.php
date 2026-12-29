<?php

declare(strict_types=1);

namespace Phpromium\Shell\Icons;

use Phpromium\Browser\Page;
use Phpromium\Dom\Node;
use Phpromium\Net\Transfer;
use Phpromium\Net\Url;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Tabs\Tab;
use RuntimeException;

final class FaviconLoader
{
    private const TIMEOUT = 6;
    private const POLL_INTERVAL = 0.02;
    private const MAX_CACHED = 100;

    /** @var array<string,array{w:int,h:int,rows:list<string>,alpha:bool,key:string}|false> */
    private array $cache = [];
    /** @var array<string,string> icon addresses by host */
    private array $addresses = [];
    /** @var array<string,array{w:int,h:int,rows:list<string>,alpha:bool,key:string}> icons of earlier runs by host */
    private readonly array $kept;
    private ?Transfer $transfer = null;
    private ?Tab $tab = null;
    private ?Page $page = null;
    private string $address = '';

    public function __construct(private readonly ?IconStore $store = null)
    {
        $this->kept = $store?->load() ?? [];
    }

    public function request(Tab $tab, Page $page): void
    {
        $this->cancel();
        $reference = self::reference($page);
        if ($reference === null) {
            $tab->favicon = null;
            return;
        }
        $this->address = Url::resolve($page->baseUrl, $reference);
        $this->addresses[Address::host($page->url)] = $this->address;
        if (isset($this->cache[$this->address])) {
            $tab->favicon = $this->cache[$this->address] ?: null;
            return;
        }
        $this->tab = $tab;
        $this->page = $page;
        $this->transfer = $page->resources->start($page->baseUrl, $reference, self::TIMEOUT);
    }

    /** @return ?array{w:int,h:int,rows:list<string>,alpha:bool,key:string} */
    public function of(string $host): ?array
    {
        return ($this->cache[$this->addresses[$host] ?? ''] ?? false) ?: $this->kept[$host] ?? null;
    }

    public function cancel(): void
    {
        $this->transfer = $this->tab = $this->page = null;
    }

    private static function reference(Page $page): ?string
    {
        $links = array_filter(
            $page->document->descendants(),
            static fn(Node $node) => $node->tag === 'link' && ($node->attribute('href') ?? '') !== '' && in_array('icon', preg_split('/\s+/', strtolower($node->attribute('rel') ?? '')), true),
        );

        return array_last($links)?->attribute('href') ?? (Url::isHttp($page->url) ? '/favicon.ico' : null);
    }

    public function isWaiting(): bool
    {
        return $this->transfer !== null;
    }

    /** @return bool whether a tab got its icon */
    public function advance(): bool
    {
        if ($this->transfer === null) {
            return false;
        }
        if (!$this->transfer->isDone()) {
            $this->page->resources->poll(self::POLL_INTERVAL);
            return false;
        }
        $icon = self::decode($this->transfer);
        if (count($this->cache) >= self::MAX_CACHED) {
            $this->cache = $this->addresses = [];
        }
        $this->cache[$this->address] = $icon ?? false;
        $this->tab->favicon = $icon;
        $icon === null || $this->store?->keep(Address::host($this->page->url), $icon);
        $this->cancel();

        return $icon !== null;
    }

    /** @return ?array{w:int,h:int,rows:list<string>,alpha:bool,key:string} */
    private static function decode(Transfer $transfer): ?array
    {
        if (!$transfer->hasSucceeded()) {
            return null;
        }
        try {
            $icon = IcoDecoder::decode($transfer->response->body);
        } catch (RuntimeException) {
            return null;
        }

        return ['w' => $icon['w'], 'h' => $icon['h'], 'rows' => $icon['rows'], 'alpha' => $icon['alpha'], 'key' => 'favicon:' . md5($transfer->response->body)];
    }
}
