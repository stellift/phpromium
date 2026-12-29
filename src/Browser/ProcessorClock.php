<?php

declare(strict_types=1);

namespace Phpromium\Browser;

final class ProcessorClock
{
    /** @return float seconds of processor time that this process has used */
    public static function now(): float
    {
        $usage = getrusage();

        return $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'] + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
    }
}
