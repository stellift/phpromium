<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Phpromium\Graphics\Woff\Woff2File;
use Phpromium\Graphics\Woff\WoffFile;
use RuntimeException;

final class FontTables
{
    private const DIRECTORY = 12;
    private const RECORD_SIZE = 16;
    private const COLLECTION_SIGNATURE = 'ttcf';

    /** @return array<string,string> */
    public static function read(string $data): array
    {
        return match (substr($data, 0, 4)) {
            WoffFile::SIGNATURE => WoffFile::readTables($data),
            Woff2File::SIGNATURE => Woff2File::readTables($data),
            default => self::readPlain($data),
        };
    }

    /** @return array<string,string> */
    private static function readPlain(string $data): array
    {
        if (strlen($data) < self::DIRECTORY + self::RECORD_SIZE) {
            throw new RuntimeException('Truncated font');
        }
        $reader = new BinaryReader($data);
        $start = str_starts_with($data, self::COLLECTION_SIGNATURE) ? $reader->uint32At(self::DIRECTORY) : 0;
        $count = $reader->uint16At($start + 4);
        $directory = $start + self::DIRECTORY;
        if (strlen($data) < $directory + $count * self::RECORD_SIZE) {
            throw new RuntimeException('Truncated font');
        }
        $tables = [];
        for ($index = 0; $index < $count; $index++) {
            $record = unpack('a4tag/Nchecksum/Noffset/Nlength', $data, $directory + self::RECORD_SIZE * $index);
            $tables[$record['tag']] = substr($data, $record['offset'], $record['length']);
        }

        return $tables;
    }
}
