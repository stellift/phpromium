<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class WebFace
{
    public function __construct(public readonly OpenTypeFile $file, public readonly FaceTraits $traits) {}
}
