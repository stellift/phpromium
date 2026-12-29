<?php

declare(strict_types=1);

namespace Phpromium\Web\Storage;

final class StorageAreas
{
    /** @var array<string,StorageArea> */
    private array $areas = [];

    public function open(string $kind, string $origin): StorageArea
    {
        return $this->areas["$kind $origin"] ??= new StorageArea();
    }
}
