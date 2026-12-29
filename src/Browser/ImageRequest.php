<?php

declare(strict_types=1);

namespace Phpromium\Browser;

enum ImageRequest
{
    case Queued;
    case Active;
    case Loaded;
    case Failed;

    public function isSettled(): bool
    {
        return $this === self::Loaded || $this === self::Failed;
    }
}
