<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class ChunkedDecoder
{
    public string $body = '';
    public bool $isFinished = false;
    private string $pending = '';
    private int $remaining = 0;

    public function add(string $data): void
    {
        $this->pending .= $data;
        $offset = 0;
        while (!$this->isFinished && $offset < strlen($this->pending)) {
            if ($this->remaining > 0) {
                $piece = substr($this->pending, $offset, $this->remaining);
                $this->remaining -= strlen($piece);
                $offset += strlen($piece);
                $this->body .= $piece;
                continue;
            }
            $lineEnd = strpos($this->pending, "\r\n", $offset);
            if ($lineEnd === false) {
                break;
            }
            $line = trim(explode(';', substr($this->pending, $offset, $lineEnd - $offset))[0]);
            $offset = $lineEnd + 2;
            if ($line !== '') {
                $this->remaining = (int) @hexdec($line);
                $this->isFinished = $this->remaining === 0;
            }
        }
        $this->pending = substr($this->pending, $offset);
    }
}
