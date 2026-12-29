<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class TimingDisplay implements Display
{
    private const QUIET_TIME = 3.0;
    private const TIME_LIMIT = 90.0;
    private const BUSY_TIME = 0.02;
    private const NOTICEABLE_CHANGE = 0.01;
    private const BYTES_PER_PIXEL = 4;
    private const SAMPLE_STEP = 4;

    private readonly float $start;
    private float $lastWork;
    private float $processorTime;
    private bool $hasPainted = false;
    private bool $hasFinished = false;
    /** @var list<string> */
    private array $rows = [];

    public function __construct(public private(set) int $width, public private(set) int $height)
    {
        $this->start = $this->lastWork = microtime(true);
        $this->processorTime = self::usedProcessorTime();
        $this->rows = array_fill(0, $height, str_repeat("\xff", $width * self::BYTES_PER_PIXEL));
    }

    public function setTitle(string $title): void {}

    public function report(string $milestone): void
    {
        printf("%8.0f ms  %s\n", (microtime(true) - $this->start) * 1000, $milestone);
    }

    public function setCursor(Cursor $cursor): void {}

    public function requestClipboard(): void {}

    public function offerClipboard(string $text): void {}

    public function close(): void {}

    public function present(array $rows, int $left, int $top): void
    {
        $before = array_slice($this->rows, $top, count($rows));
        $change = $this->changedShare($rows, $before);
        if ($change < self::NOTICEABLE_CHANGE) {
            return;
        }
        $this->report(sprintf('%s, %.0f%% of the window changed', $this->hasPainted ? 'paint' : 'first paint', $change * 100));
        $this->hasPainted = true;
        array_splice($this->rows, $top, count($rows), $rows);
    }

    /**
     * @param list<string> $rows
     * @param list<string> $before
     */
    private function changedShare(array $rows, array $before): float
    {
        $changed = 0;
        for ($y = 0; $y < count($rows); $y += self::SAMPLE_STEP) {
            if ($rows[$y] !== $before[$y]) {
                $changed += count(array_filter(unpack('V*', $rows[$y] ^ $before[$y])));
            }
        }

        return $changed * self::SAMPLE_STEP / ($this->width * $this->height);
    }

    public function nextEvent(float $wait): ?array
    {
        $now = microtime(true);
        $used = self::usedProcessorTime();
        if ($used - $this->processorTime > self::BUSY_TIME) {
            $this->lastWork = $now;
        }
        $this->processorTime = $used;
        if ($now - $this->lastWork > self::QUIET_TIME || $now - $this->start > self::TIME_LIMIT) {
            $this->hasFinished || $this->summarize($now);
            $this->hasFinished = true;
            return ['quit'];
        }
        $wait > 0 && usleep((int) (min($wait, self::QUIET_TIME) * 1e6));

        return null;
    }

    private function summarize(float $now): void
    {
        $isQuiet = $now - $this->lastWork > self::QUIET_TIME;
        printf("%8.0f ms  %s\n", ($this->lastWork - $this->start) * 1000, $isQuiet ? 'last work before quiet' : 'still working at the time limit');
        printf("%8.0f ms  total processor time\n", $this->processorTime * 1000);
    }

    private static function usedProcessorTime(): float
    {
        $usage = getrusage();

        return $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'] + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
    }
}
