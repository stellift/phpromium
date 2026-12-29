<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

use RuntimeException;

final class SyntaxError extends RuntimeException
{
    public static function at(string $message, string $source, int $offset): self
    {
        $line = substr_count($source, "\n", 0, min($offset, strlen($source))) + 1;

        return new self("$message (line $line)");
    }
}
