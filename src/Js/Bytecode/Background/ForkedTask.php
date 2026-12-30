<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Background;

use Closure;

final class ForkedTask
{
    /** @param resource $output */
    private function __construct(private $output) {}

    /** @param Closure(): string $work */
    public static function start(Closure $work): ?self
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $process = $pair === false ? -1 : @pcntl_fork();
        if ($process === -1) {
            return null;
        }
        if ($process === 0) {
            fclose($pair[0]);
            @fwrite($pair[1], $work());
            exit(0);
        }
        fclose($pair[1]);

        return new self($pair[0]);
    }

    public function result(): string
    {
        $result = (string) stream_get_contents($this->output);
        fclose($this->output);

        return $result;
    }
}
