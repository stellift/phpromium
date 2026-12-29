<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class FaceMatcher
{
    /**
     * @param non-empty-list<FaceTraits> $faces
     * @return non-empty-list<int> indexes of the faces that fit equally well
     */
    public static function closest(array $faces, FontRequest $request): array
    {
        $closest = self::nearest($faces, $request, $request->weight, $request->stretch);
        $traits = $faces[$closest[0]];
        $weight = $traits->hasWeightRange() ? $request->weight : (int) ($request->settings['wght'] ?? $request->weight);
        $stretch = $traits->hasStretchRange() ? $request->stretch : $request->settings['wdth'] ?? $request->stretch;

        return $weight === $request->weight && $stretch === $request->stretch ? $closest : self::nearest($faces, $request, $weight, $stretch);
    }

    /**
     * @param non-empty-list<FaceTraits> $faces
     * @return non-empty-list<int>
     */
    private static function nearest(array $faces, FontRequest $request, int $weight, float $stretch): array
    {
        $distances = array_map(static fn(FaceTraits $traits) => $traits->distance($weight, $request->isItalic, $stretch), $faces);

        return array_keys($distances, min($distances), true);
    }
}
