<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Woff;

use Phpromium\Compression\Brotli;
use Phpromium\Graphics\BinaryReader;
use RuntimeException;

final class Woff2File
{
    public const SIGNATURE = 'wOF2';
    public const TRANSFORMED_OUTLINES = 'transformed glyf';
    private const HEADER_SIZE = 48;
    private const COLLECTION_FLAVOR = 'ttcf';
    private const CUSTOM_TAG = 63;
    private const UNTRANSFORMED_OUTLINES = 3;
    private const KNOWN_TAGS = [
        'cmap', 'head', 'hhea', 'hmtx', 'maxp', 'name', 'OS/2', 'post', 'cvt ', 'fpgm', 'glyf', 'loca', 'prep', 'CFF ', 'VORG', 'EBDT',
        'EBLC', 'gasp', 'hdmx', 'kern', 'LTSH', 'PCLT', 'VDMX', 'vhea', 'vmtx', 'BASE', 'GDEF', 'GPOS', 'GSUB', 'EBSC', 'JSTF', 'MATH',
        'CBDT', 'CBLC', 'COLR', 'CPAL', 'SVG ', 'sbix', 'acnt', 'avar', 'bdat', 'bloc', 'bsln', 'cvar', 'fdsc', 'feat', 'fmtx', 'fvar',
        'gvar', 'hsty', 'just', 'lcar', 'mort', 'morx', 'opbd', 'prop', 'trak', 'Zapf', 'Silf', 'Glat', 'Gloc', 'Feat', 'Sill',
    ];

    /** @return array<string,string> */
    public static function readTables(string $data): array
    {
        if (strlen($data) <= self::HEADER_SIZE || substr($data, 4, 4) === self::COLLECTION_FLAVOR) {
            throw new RuntimeException('Unsupported font container');
        }
        $header = unpack('ncount/nreserved/Nsize/Ncompressed', $data, 12);
        $reader = new BinaryReader($data, self::HEADER_SIZE);
        $records = [];
        for ($index = 0; $index < $header['count']; $index++) {
            $records[] = self::readRecord($reader);
        }
        $contents = Brotli::decode(substr($data, $reader->offset(), $header['compressed']));
        $tables = [];
        $offset = 0;
        foreach ($records as [$tag, $length, $isTransformed]) {
            $tables[$isTransformed && $tag === 'glyf' ? self::TRANSFORMED_OUTLINES : $tag] = substr($contents, $offset, $length);
            $offset += $length;
            if ($isTransformed && $tag === 'hmtx') {
                $tables['hmtx'] = self::restoreMetrics($tables['hmtx'], $tables['hhea'] ?? '');
            }
        }

        return $tables;
    }

    /** @return array{string,int,bool} */
    private static function readRecord(BinaryReader $reader): array
    {
        $flags = $reader->uint8();
        $known = $flags & self::CUSTOM_TAG;
        $tag = $known === self::CUSTOM_TAG ? $reader->bytes(4) : self::KNOWN_TAGS[$known];
        $version = $flags >> 6;
        $length = self::readVariableLength($reader);
        $isOutline = $tag === 'glyf' || $tag === 'loca';
        $isTransformed = $isOutline ? $version !== self::UNTRANSFORMED_OUTLINES : $version !== 0;

        return [$tag, $isTransformed ? self::readVariableLength($reader) : $length, $isTransformed];
    }

    private static function readVariableLength(BinaryReader $reader): int
    {
        $value = 0;
        for ($count = 0; $count < 5; $count++) {
            $byte = $reader->uint8();
            $value = $value << 7 | $byte & 0x7f;
            if ($byte < 0x80) {
                break;
            }
        }

        return $value;
    }

    private static function restoreMetrics(string $transformed, string $horizontalHeader): string
    {
        $count = (new BinaryReader($horizontalHeader))->uint16At(34);

        return implode("\0\0", str_split(substr($transformed, 1, 2 * $count), 2)) . "\0\0";
    }
}
