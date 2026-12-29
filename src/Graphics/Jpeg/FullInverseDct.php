<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class FullInverseDct implements InverseDct
{
    private const SCALES = [1.0, 1.387039845, 1.306562965, 1.175875602, 1.0, 0.785694958, 0.541196100, 0.275899379];
    private const EMPTY_WORKSPACE = [
        0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0,
        0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0,
        0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0,
        0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0,
    ];
    private const SAMPLE_BIAS = 128.5;

    public function size(): int
    {
        return 8;
    }

    public function scaleQuantization(array $quantization): array
    {
        $scaled = [];
        foreach ($quantization as $index => $value) {
            $scaled[] = $value * self::SCALES[$index >> 3] * self::SCALES[$index & 7] / 8;
        }

        return $scaled;
    }

    public function transform(array $block, array $quantization, array &$plane, int $offset, int $stride): void
    {
        $workspace = self::EMPTY_WORKSPACE;
        $usesHighColumns = false;
        for ($column = 0; $column < 8; $column++) {
            $c0 = $block[$column];
            $c1 = $block[$column + 8];
            $c2 = $block[$column + 16];
            $c3 = $block[$column + 24];
            $c4 = $block[$column + 32];
            $c5 = $block[$column + 40];
            $c6 = $block[$column + 48];
            $c7 = $block[$column + 56];
            if (($c1 | $c2 | $c3 | $c4 | $c5 | $c6 | $c7) === 0) {
                if ($c0 !== 0) {
                    $usesHighColumns = $usesHighColumns || $column > 3;
                    $value = $c0 * $quantization[$column];
                    $workspace[$column] = $value;
                    $workspace[$column + 8] = $value;
                    $workspace[$column + 16] = $value;
                    $workspace[$column + 24] = $value;
                    $workspace[$column + 32] = $value;
                    $workspace[$column + 40] = $value;
                    $workspace[$column + 48] = $value;
                    $workspace[$column + 56] = $value;
                }
                continue;
            }
            $usesHighColumns = $usesHighColumns || $column > 3;
            $even0 = $c0 * $quantization[$column];
            $even1 = $c2 * $quantization[$column + 16];
            $even2 = $c4 * $quantization[$column + 32];
            $even3 = $c6 * $quantization[$column + 48];
            $sum02 = $even0 + $even2;
            $difference02 = $even0 - $even2;
            $sum13 = $even1 + $even3;
            $rotated13 = ($even1 - $even3) * 1.414213562 - $sum13;
            $even0 = $sum02 + $sum13;
            $even3 = $sum02 - $sum13;
            $even1 = $difference02 + $rotated13;
            $even2 = $difference02 - $rotated13;

            $odd0 = $c1 * $quantization[$column + 8];
            $odd1 = $c3 * $quantization[$column + 24];
            $odd2 = $c5 * $quantization[$column + 40];
            $odd3 = $c7 * $quantization[$column + 56];
            $sum12 = $odd2 + $odd1;
            $difference12 = $odd2 - $odd1;
            $sum03 = $odd0 + $odd3;
            $difference03 = $odd0 - $odd3;
            $odd3 = $sum03 + $sum12;
            $rotation = ($difference12 + $difference03) * 1.847759065;
            $odd2 = $rotation - $difference12 * 2.613125930 - $odd3;
            $odd1 = ($sum03 - $sum12) * 1.414213562 - $odd2;
            $odd0 = $rotation - $difference03 * 1.082392200 - $odd1;

            $workspace[$column] = $even0 + $odd3;
            $workspace[$column + 56] = $even0 - $odd3;
            $workspace[$column + 8] = $even1 + $odd2;
            $workspace[$column + 48] = $even1 - $odd2;
            $workspace[$column + 16] = $even2 + $odd1;
            $workspace[$column + 40] = $even2 - $odd1;
            $workspace[$column + 24] = $even3 + $odd0;
            $workspace[$column + 32] = $even3 - $odd0;
        }

        for ($row = 0; $row < 64; $row += 8, $offset += $stride) {
            $even0 = $workspace[$row] + self::SAMPLE_BIAS;
            $even1 = $workspace[$row + 2];
            $odd0 = $workspace[$row + 1];
            $odd1 = $workspace[$row + 3];
            if ($usesHighColumns) {
                $even2 = $workspace[$row + 4];
                $even3 = $workspace[$row + 6];
                $odd2 = $workspace[$row + 5];
                $odd3 = $workspace[$row + 7];
                $sum02 = $even0 + $even2;
                $difference02 = $even0 - $even2;
                $sum13 = $even1 + $even3;
                $rotated13 = ($even1 - $even3) * 1.414213562 - $sum13;
                $sum12 = $odd2 + $odd1;
                $difference12 = $odd2 - $odd1;
                $sum03 = $odd0 + $odd3;
                $difference03 = $odd0 - $odd3;
            } else {
                $sum02 = $difference02 = $even0;
                $sum13 = $even1;
                $rotated13 = $even1 * 0.414213562;
                $sum12 = $odd1;
                $difference12 = -$odd1;
                $sum03 = $difference03 = $odd0;
            }
            $even0 = $sum02 + $sum13;
            $even3 = $sum02 - $sum13;
            $even1 = $difference02 + $rotated13;
            $even2 = $difference02 - $rotated13;
            $odd3 = $sum03 + $sum12;
            $rotation = ($difference12 + $difference03) * 1.847759065;
            $odd2 = $rotation - $difference12 * 2.613125930 - $odd3;
            $odd1 = ($sum03 - $sum12) * 1.414213562 - $odd2;
            $odd0 = $rotation - $difference03 * 1.082392200 - $odd1;

            $sample = (int) ($even0 + $odd3);
            $plane[$offset] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = (int) ($even1 + $odd2);
            $plane[$offset + 1] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = (int) ($even2 + $odd1);
            $plane[$offset + 2] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = (int) ($even3 + $odd0);
            $plane[$offset + 3] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = (int) ($even3 - $odd0);
            $plane[$offset + 4] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = (int) ($even2 - $odd1);
            $plane[$offset + 5] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = (int) ($even1 - $odd2);
            $plane[$offset + 6] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = (int) ($even0 - $odd3);
            $plane[$offset + 7] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
        }
    }
}
