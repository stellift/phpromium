<?php

declare(strict_types=1);

namespace Phpromium\Layout\Fragment;

use Phpromium\Graphics\Font;
use Phpromium\Layout\Box;

final class TextFragment extends Fragment
{
    public function __construct(Box $box, float $width, float $height, public string $text, public readonly Font $font, public readonly float $ascent)
    {
        parent::__construct($box, $width, $height);
    }
}
