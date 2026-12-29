<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

use RuntimeException;

final class FrameHeader
{
    private const START_CODE = "\x9d\x01\x2a";
    private const MAX_PIXELS = 16_000_000;
    private const SEGMENTS = 4;

    public readonly int $width;
    public readonly int $height;
    public readonly int $macroblocksPerLine;
    public readonly int $macroblockRows;
    public readonly BoolDecoder $modes;
    /** @var list<BoolDecoder> */
    public readonly array $partitions;
    public bool $isSegmented = false;
    /** @var ?array{int,int,int} */
    public ?array $segmentProbabilities = null;
    /** @var list<Quantizer> */
    public readonly array $quantizers;
    public readonly FilterSettings $filter;
    /** @var list<int> */
    public readonly array $coefficientProbabilities;
    public readonly ?int $skipProbability;
    private bool $hasAbsoluteSegments = false;
    /** @var list<int> */
    private array $segmentQuantizers = [0, 0, 0, 0];
    /** @var list<int> */
    private array $segmentFilterLevels = [0, 0, 0, 0];

    public function __construct(string $data)
    {
        if (strlen($data) < 10 || ord($data[0]) & 1 || substr($data, 3, 3) !== self::START_CODE) {
            throw new RuntimeException('Corrupt WebP');
        }
        $firstPartitionSize = (ord($data[0]) | ord($data[1]) << 8 | ord($data[2]) << 16) >> 5;
        ['width' => $width, 'height' => $height] = unpack('vwidth/vheight', $data, 6);
        $this->width = $width & 0x3fff;
        $this->height = $height & 0x3fff;
        if ($this->width * $this->height === 0 || $this->width * $this->height > self::MAX_PIXELS) {
            throw new RuntimeException('Unsupported WebP');
        }
        $this->macroblocksPerLine = $this->width + 15 >> 4;
        $this->macroblockRows = $this->height + 15 >> 4;
        $reader = $this->modes = new BoolDecoder(substr($data, 10, $firstPartitionSize));
        $reader->readLiteral(2);
        $this->readSegmentation($reader);
        $this->filter = $this->readFilter($reader);
        $this->partitions = self::splitPartitions(substr($data, 10 + $firstPartitionSize), 1 << $reader->readLiteral(2));
        $this->quantizers = $this->readQuantizers($reader);
        $reader->readFlag();
        $this->coefficientProbabilities = self::readCoefficientProbabilities($reader);
        $this->skipProbability = $reader->readFlag() ? $reader->readLiteral(8) : null;
    }

    private function readSegmentation(BoolDecoder $reader): void
    {
        $this->isSegmented = $reader->readFlag();
        if (!$this->isSegmented) {
            return;
        }
        $updatesMap = $reader->readFlag();
        if ($reader->readFlag()) {
            $this->hasAbsoluteSegments = $reader->readFlag();
            for ($segment = 0; $segment < self::SEGMENTS; $segment++) {
                $this->segmentQuantizers[$segment] = $reader->readOptionalSigned(7);
            }
            for ($segment = 0; $segment < self::SEGMENTS; $segment++) {
                $this->segmentFilterLevels[$segment] = $reader->readOptionalSigned(6);
            }
        }
        if ($updatesMap) {
            $this->segmentProbabilities = [];
            for ($index = 0; $index < 3; $index++) {
                $this->segmentProbabilities[] = $reader->readFlag() ? $reader->readLiteral(8) : 255;
            }
        }
    }

    private function readFilter(BoolDecoder $reader): FilterSettings
    {
        $isSimple = $reader->readFlag();
        $level = $reader->readLiteral(6);
        $sharpness = $reader->readLiteral(3);
        $referenceDeltas = $modeDeltas = [0, 0, 0, 0];
        if ($reader->readFlag() && $reader->readFlag()) {
            foreach ([&$referenceDeltas, &$modeDeltas] as &$deltas) {
                foreach ($deltas as $index => $_) {
                    $deltas[$index] = $reader->readOptionalSigned(6);
                }
            }
        }
        $levels = array_map(fn(int $adjustment) => $this->adjust($level, $adjustment), $this->segmentFilterLevels);

        return new FilterSettings($isSimple, $level, $sharpness, $levels, $referenceDeltas[0], $modeDeltas[0]);
    }

    private function adjust(int $base, int $adjustment): int
    {
        return match (true) {
            !$this->isSegmented => $base,
            $this->hasAbsoluteSegments => $adjustment,
            default => $base + $adjustment,
        };
    }

    /** @return list<Quantizer> */
    private function readQuantizers(BoolDecoder $reader): array
    {
        $base = $reader->readLiteral(7);
        $deltas = [];
        for ($index = 0; $index < 5; $index++) {
            $deltas[] = $reader->readOptionalSigned(4);
        }

        return array_map(fn(int $adjustment) => new Quantizer($this->adjust($base, $adjustment), ...$deltas), $this->segmentQuantizers);
    }

    /** @return list<int> */
    private static function readCoefficientProbabilities(BoolDecoder $reader): array
    {
        $probabilities = CoefficientProbabilities::DEFAULTS;
        foreach (CoefficientProbabilities::UPDATES as $index => $updateProbability) {
            if ($reader->read($updateProbability) === 1) {
                $probabilities[$index] = $reader->readLiteral(8);
            }
        }

        return $probabilities;
    }

    /** @return list<BoolDecoder> */
    private static function splitPartitions(string $data, int $count): array
    {
        $partitions = [];
        $offset = 3 * ($count - 1);
        for ($index = 0; $index < $count; $index++) {
            $size = strlen($data);
            if ($index < $count - 1 && 3 * $index + 3 <= strlen($data)) {
                $size = ord($data[3 * $index]) | ord($data[3 * $index + 1]) << 8 | ord($data[3 * $index + 2]) << 16;
            }
            $partitions[] = new BoolDecoder(substr($data, $offset, $size));
            $offset += $size;
        }

        return $partitions;
    }
}
