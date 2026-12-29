<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

final class SettingsDatabase
{
    private const SIGNATURE = 'GVariant';
    private const HEADER_SIZE = 24;
    private const ITEM_SIZE = 24;
    private const MAX_DEPTH = 32;

    private function __construct(private readonly string $data, private readonly int $items, private readonly int $count) {}

    /** @return ?string where the settings of the user live */
    public static function directory(): ?string
    {
        $config = (string) getenv('XDG_CONFIG_HOME');
        $home = (string) getenv('HOME');

        return match (true) {
            str_starts_with($config, '/') => $config,
            str_starts_with($home, '/') => "$home/.config",
            default => null,
        };
    }

    public static function parse(string $data): ?self
    {
        if (strlen($data) < self::HEADER_SIZE || !str_starts_with($data, self::SIGNATURE)) {
            return null;
        }
        ['start' => $start, 'end' => $end] = unpack('Vstart/Vend', $data, 16);
        if ($end > strlen($data) || $end - $start < 8) {
            return null;
        }
        ['bloom' => $bloom, 'buckets' => $buckets] = unpack('Vbloom/Vbuckets', $data, $start);
        $items = $start + 8 + (($bloom & 0x07ffffff) + $buckets) * 4;

        return $items > $end ? null : new self($data, $items, intdiv($end - $items, self::ITEM_SIZE));
    }

    public function text(string $path): ?string
    {
        for ($index = 0; $index < $this->count; $index++) {
            $item = $this->item($index);
            if ($item['type'] === 'v' && str_ends_with($path, $this->key($item)) && $this->path($item) === $path) {
                $value = substr($this->data, $item['start'], $item['end'] - $item['start']);

                return str_ends_with($value, "\0\0s") ? substr($value, 0, -3) : null;
            }
        }

        return null;
    }

    /** @return array{parent:int,key:int,size:int,type:string,start:int,end:int} */
    private function item(int $index): array
    {
        return unpack('Vparent/Vkey/vsize/a1type/x/Vstart/Vend', $this->data, $this->items + $index * self::ITEM_SIZE + 4);
    }

    /** @param array{key:int,size:int} $item */
    private function key(array $item): string
    {
        return substr($this->data, $item['key'], $item['size']);
    }

    /** @param array{parent:int,key:int,size:int} $item */
    private function path(array $item): string
    {
        $path = $this->key($item);
        for ($depth = 0; $item['parent'] < $this->count && $depth < self::MAX_DEPTH; $depth++) {
            $item = $this->item($item['parent']);
            $path = $this->key($item) . $path;
        }

        return $path;
    }
}
