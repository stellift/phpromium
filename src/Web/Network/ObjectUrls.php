<?php

declare(strict_types=1);

namespace Phpromium\Web\Network;

use Phpromium\Net\Response;

final class ObjectUrls
{
    /** @var array<string,Response> */
    private array $responses = [];

    public function create(string $origin, string $body, string $type): string
    {
        $url = "blob:$origin/" . self::uuid();
        $this->responses[$url] = new Response($url, 200, ['content-type' => $type, 'content-length' => (string) strlen($body)], $body, 'OK');

        return $url;
    }

    public function revoke(string $url): void
    {
        unset($this->responses[$url]);
    }

    public function find(string $url): ?Response
    {
        return $this->responses[explode('#', $url)[0]] ?? null;
    }

    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
