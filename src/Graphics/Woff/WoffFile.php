<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Woff;

use RuntimeException;

final class WoffFile
{
    public const SIGNATURE = 'wOFF';
    private const HEADER_SIZE = 44;
    private const RECORD_SIZE = 20;

    /** @return array<string,string> */
    public static function readTables(string $data): array
    {
        $count = strlen($data) > self::HEADER_SIZE ? unpack('n', $data, 12)[1] : 0;
        if (strlen($data) < self::HEADER_SIZE + $count * self::RECORD_SIZE) {
            throw new RuntimeException('Truncated font');
        }
        $tables = [];
        for ($index = 0; $index < $count; $index++) {
            $record = unpack('a4tag/Noffset/Nstored/Nlength', $data, self::HEADER_SIZE + $index * self::RECORD_SIZE);
            $table = substr($data, $record['offset'], $record['stored']);
            if ($record['stored'] < $record['length']) {
                $table = @gzuncompress($table, $record['length']);
            }
            if ($table === false) {
                throw new RuntimeException('Damaged font table');
            }
            $tables[$record['tag']] = $table;
        }

        return $tables;
    }
}
