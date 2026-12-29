<?php

declare(strict_types=1);

namespace Phpromium\Shell\Icons;

use Phpromium\Shell\Session\JsonFile;

final class IconStore
{
    private const MAX_SIZE = 64;

    private readonly JsonFile $file;

    /** @param list<string> $hosts the only hosts whose icons are kept */
    public function __construct(string $directory, private readonly array $hosts)
    {
        $this->file = new JsonFile("$directory/icons.json");
    }

    /** @return array<string,array{w:int,h:int,rows:list<string>,alpha:bool,key:string}> icons by host */
    public function load(): array
    {
        $entries = array_intersect_key($this->file->read(), array_flip($this->hosts));

        return array_filter(array_map(self::unpack(...), $entries));
    }

    /** @param array{w:int,h:int,rows:list<string>,alpha:bool,key:string} $icon */
    public function keep(string $host, array $icon): void
    {
        if (!in_array($host, $this->hosts, true) || max($icon['w'], $icon['h']) > self::MAX_SIZE) {
            return;
        }
        $entries = array_intersect_key($this->file->read(), array_flip($this->hosts));
        $entry = ['w' => $icon['w'], 'h' => $icon['h'], 'alpha' => $icon['alpha'], 'pixels' => base64_encode(implode('', $icon['rows']))];
        if (($entries[$host] ?? null) !== $entry) {
            $this->file->write([$host => $entry] + $entries);
        }
    }

    /** @return ?array{w:int,h:int,rows:list<string>,alpha:bool,key:string} */
    private static function unpack(mixed $entry): ?array
    {
        $width = $entry['w'] ?? null;
        $height = $entry['h'] ?? null;
        $source = $entry['pixels'] ?? null;
        if (!is_int($width) || !is_int($height) || !is_string($source) || min($width, $height) < 1 || max($width, $height) > self::MAX_SIZE) {
            return null;
        }
        $pixels = base64_decode($source, true);
        if ($pixels === false || strlen($pixels) !== 4 * $width * $height) {
            return null;
        }

        return ['w' => $width, 'h' => $height, 'rows' => str_split($pixels, 4 * $width), 'alpha' => ($entry['alpha'] ?? true) !== false, 'key' => 'favicon:' . md5($pixels)];
    }
}
