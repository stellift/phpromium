<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class X11Extension
{
    public const RENDER = 'RENDER';
    public const SHAPE = 'SHAPE';
    public const SYNC = 'SYNC';

    private function __construct(private readonly X11Connection $connection, private readonly int $opcode) {}

    public static function find(X11Connection $connection, string $name): ?self
    {
        $connection->request(X11Request::QueryExtension, 0, pack('vx2', strlen($name)) . $name);
        $reply = $connection->awaitReply();

        return ord($reply[8]) === 1 ? new self($connection, ord($reply[9])) : null;
    }

    public function request(int $operation, string $payload): void
    {
        $this->connection->requestExtension($this->opcode, $operation, $payload);
    }

    public function ask(int $operation, string $payload): string
    {
        $this->request($operation, $payload);

        return $this->connection->awaitReply();
    }
}
