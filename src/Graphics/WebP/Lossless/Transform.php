<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

interface Transform
{
    /**
     * @param list<int> $pixels
     * @return list<int>
     */
    public function invert(array $pixels): array;
}
