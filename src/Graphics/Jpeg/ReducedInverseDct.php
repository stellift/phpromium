<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class ReducedInverseDct implements InverseDct
{
    private const SAMPLE_BIAS = 128.5;
    private const BLOCK_SIZE = 8;

    /** @var list<list<float>> */
    private readonly array $basis;

    public function __construct(private readonly int $size)
    {
        $basis = [];
        for ($sample = 0; $sample < $size; $sample++) {
            for ($frequency = 0; $frequency < $size; $frequency++) {
                $amplitude = $frequency === 0 ? M_SQRT1_2 : 1.0;
                $basis[$sample][$frequency] = $amplitude / 2 * cos((2 * $sample + 1) * $frequency * M_PI / (2 * $size));
            }
        }
        $this->basis = $basis;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function scaleQuantization(array $quantization): array
    {
        return array_map(floatval(...), $quantization);
    }

    public function transform(array $block, array $quantization, array &$plane, int $offset, int $stride): void
    {
        $size = $this->size;
        $columns = [];
        for ($frequency = 0; $frequency < $size; $frequency++) {
            $coefficients = [];
            for ($vertical = 0; $vertical < $size; $vertical++) {
                $index = $vertical * self::BLOCK_SIZE + $frequency;
                $coefficients[] = $block[$index] * $quantization[$index];
            }
            foreach ($this->basis as $row => $weights) {
                $sum = 0.0;
                foreach ($weights as $vertical => $weight) {
                    $sum += $weight * $coefficients[$vertical];
                }
                $columns[$row][$frequency] = $sum;
            }
        }
        foreach ($columns as $values) {
            foreach ($this->basis as $column => $weights) {
                $sum = self::SAMPLE_BIAS;
                foreach ($weights as $frequency => $weight) {
                    $sum += $weight * $values[$frequency];
                }
                $plane[$offset + $column] = max(0, min(255, (int) $sum));
            }
            $offset += $stride;
        }
    }
}
