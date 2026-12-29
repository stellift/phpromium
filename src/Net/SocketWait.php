<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class SocketWait
{
    /** @param resource $socket */
    public function __construct(public readonly mixed $socket, public readonly bool $isWriting, public readonly float $deadline) {}
}
