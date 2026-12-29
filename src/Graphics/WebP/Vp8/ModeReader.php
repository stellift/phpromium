<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class ModeReader
{
    private const MODES = 10;
    private const TREE_PROBABILITIES = 9;

    private readonly BoolDecoder $reader;
    /** @var list<int> */
    private array $above;
    /** @var list<int> */
    private array $left = [0, 0, 0, 0];

    public function __construct(private readonly FrameHeader $header)
    {
        $this->reader = $header->modes;
        $this->above = array_fill(0, 4 * $header->macroblocksPerLine, PredictionMode::DC);
    }

    public function startRow(): void
    {
        $this->left = [PredictionMode::DC, PredictionMode::DC, PredictionMode::DC, PredictionMode::DC];
    }

    public function read(int $column): Macroblock
    {
        $segment = $this->readSegment();
        $isSkipped = $this->header->skipProbability !== null && $this->reader->read($this->header->skipProbability) === 1;
        $subblockModes = null;
        if ($this->reader->read(145) === 0) {
            $lumaMode = PredictionMode::DC;
            $subblockModes = $this->readSubblockModes($column);
        } else {
            $lumaMode = $this->readLumaMode();
            $this->left = [$lumaMode, $lumaMode, $lumaMode, $lumaMode];
            array_splice($this->above, 4 * $column, 4, $this->left);
        }

        return new Macroblock($segment, $isSkipped, $lumaMode, $subblockModes, $this->readChromaMode());
    }

    private function readSegment(): int
    {
        $probabilities = $this->header->segmentProbabilities;
        if ($probabilities === null) {
            return 0;
        }

        return $this->reader->read($probabilities[0]) === 1
            ? 2 + $this->reader->read($probabilities[2])
            : $this->reader->read($probabilities[1]);
    }

    private function readLumaMode(): int
    {
        if ($this->reader->read(156) === 1) {
            return $this->reader->read(128) === 1 ? PredictionMode::TRUE_MOTION : PredictionMode::HORIZONTAL;
        }

        return $this->reader->read(163) === 1 ? PredictionMode::VERTICAL : PredictionMode::DC;
    }

    private function readChromaMode(): int
    {
        return match (true) {
            $this->reader->read(142) === 0 => PredictionMode::DC,
            $this->reader->read(114) === 0 => PredictionMode::VERTICAL,
            $this->reader->read(183) === 1 => PredictionMode::TRUE_MOTION,
            default => PredictionMode::HORIZONTAL,
        };
    }

    /** @return list<int> */
    private function readSubblockModes(int $column): array
    {
        $modes = [];
        for ($row = 0; $row < 4; $row++) {
            for ($index = 4 * $column, $end = $index + 4; $index < $end; $index++) {
                $mode = $this->readSubblockMode(($this->above[$index] * self::MODES + $this->left[$row]) * self::TREE_PROBABILITIES);
                $modes[] = $this->above[$index] = $this->left[$row] = $mode;
            }
        }

        return $modes;
    }

    private function readSubblockMode(int $context): int
    {
        $isSet = fn(int $node): bool => $this->reader->read(IntraModeProbabilities::SUBBLOCK_MODES[$context + $node]) === 1;

        return match (true) {
            !$isSet(0) => PredictionMode::DC,
            !$isSet(1) => PredictionMode::TRUE_MOTION,
            !$isSet(2) => PredictionMode::VERTICAL,
            !$isSet(3) => match (true) {
                !$isSet(4) => PredictionMode::HORIZONTAL,
                !$isSet(5) => PredictionMode::DOWN_RIGHT,
                default => PredictionMode::VERTICAL_RIGHT,
            },
            !$isSet(6) => PredictionMode::DOWN_LEFT,
            !$isSet(7) => PredictionMode::VERTICAL_LEFT,
            !$isSet(8) => PredictionMode::HORIZONTAL_DOWN,
            default => PredictionMode::HORIZONTAL_UP,
        };
    }
}
