<?php

declare(strict_types=1);

namespace Phpromium\Net;

final class MessageChannel
{
    private const HEADER_LENGTH = 4;
    private const CHUNK = 262_144;
    private const CLASSES = [Request::class, Cookie::class, CookieJar::class];

    private string $input = '';
    private string $output = '';

    /** @param resource $stream */
    public function __construct(public readonly mixed $stream) {}

    public function send(array $message): bool
    {
        $this->queue($message);
        stream_set_blocking($this->stream, true);

        return $this->flush();
    }

    public function queue(array $message): void
    {
        $content = serialize($message);
        $this->output .= pack('V', strlen($content)) . $content;
    }

    /** @return bool whether everything has been sent, which may take several calls if the stream does not block */
    public function flush(): bool
    {
        if ($this->output !== '') {
            $this->output = substr($this->output, (int) @fwrite($this->stream, $this->output));
        }

        return $this->output === '';
    }

    /** @return list<array> the messages that have arrived completely */
    public function receive(): array
    {
        stream_set_blocking($this->stream, false);
        while (($data = (string) @fread($this->stream, self::CHUNK)) !== '') {
            $this->input .= $data;
        }
        $messages = [];
        while (strlen($this->input) >= self::HEADER_LENGTH) {
            $end = self::HEADER_LENGTH + unpack('V', $this->input)[1];
            if (strlen($this->input) < $end) {
                break;
            }
            $messages[] = unserialize(substr($this->input, self::HEADER_LENGTH, $end - self::HEADER_LENGTH), ['allowed_classes' => self::CLASSES]);
            $this->input = substr($this->input, $end);
        }

        return $messages;
    }

    public function isClosed(): bool
    {
        return feof($this->stream);
    }

    public function close(): void
    {
        fclose($this->stream);
    }
}
