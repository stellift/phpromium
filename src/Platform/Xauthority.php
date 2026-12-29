<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class Xauthority
{
    private const MAGIC_COOKIE = 'MIT-MAGIC-COOKIE-1';
    private const FAMILY_SIZE = 2;
    private const FIELD_COUNT = 4;

    /** @return array{string,string} */
    public static function credentials(string $display): array
    {
        $fallback = ['', ''];
        foreach (self::entries() as [, $entryDisplay, $protocol, $cookie]) {
            if ($protocol !== self::MAGIC_COOKIE) {
                continue;
            }
            if ($entryDisplay === $display) {
                return [$protocol, $cookie];
            }
            if ($entryDisplay === '') {
                $fallback = [$protocol, $cookie];
            }
        }

        return $fallback;
    }

    /** @return iterable<array{string,string,string,string}> */
    private static function entries(): iterable
    {
        $data = (string) @file_get_contents(getenv('XAUTHORITY') ?: getenv('HOME') . '/.Xauthority');
        $offset = 0;
        while ($offset + self::FAMILY_SIZE < strlen($data)) {
            $offset += self::FAMILY_SIZE;
            $fields = [];
            for ($index = 0; $index < self::FIELD_COUNT; $index++) {
                $length = unpack('n', $data, $offset)[1];
                $fields[] = substr($data, $offset + 2, $length);
                $offset += 2 + $length;
            }
            yield $fields;
        }
    }
}
