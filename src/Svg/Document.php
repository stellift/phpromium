<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Css\SheetParser;
use Phpromium\Css\Stylesheet;
use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\DecodedImage;
use Phpromium\Html\Parser;
use RuntimeException;

final class Document
{
    private const DEFAULT_WIDTH = 300.0;
    private const DEFAULT_HEIGHT = 150.0;
    private const MAX_RASTER_SIZE = 1024;
    private const BLACK = [0, 0, 0, 1.0];

    public readonly Node $root;

    private function __construct(Node $root)
    {
        $this->root = $root;
    }

    public static function matches(string $data): bool
    {
        return preg_match('/^(?:\xef\xbb\xbf)?\s*(?:<\?xml[^>]*>\s*|<!--.*?-->\s*|<!DOCTYPE[^>\[]*(?:\[[^\]]*\]\s*)?>\s*)*<(?:\w+:)?svg[\s>]/si', $data) === 1;
    }

    public static function parse(string $data): self
    {
        $source = preg_replace(['/<!DOCTYPE[^>\[]*\[[^\]]*\]\s*>/i', '/<!\[CDATA\[|\]\]>/'], '', $data);
        $root = Parser::parseFragment($source)->find('svg') ?? throw new RuntimeException('Corrupt SVG');
        $root->detach();
        $width = self::fixedLength($root->attribute('width'));
        $height = self::fixedLength($root->attribute('height'));
        if ($width !== null && $height !== null && ViewBox::of($root) === null) {
            $root->setAttribute('viewbox', "0 0 $width $height");
        }
        $sheets = [];
        foreach ($root->descendants() as $node) {
            if ($node->tag === 'style') {
                $sheets[] = SheetParser::parse($node->textContent());
            }
        }
        $pageFontSize = Viewport::$rootFontSize;
        $stylesheet = new Stylesheet();
        $stylesheet->replaceSheets($sheets, [], '');
        $stylesheet->apply($root);
        Viewport::$rootFontSize = $pageFontSize;

        return new self($root);
    }

    /** @return array{float,float} */
    public function naturalSize(): array
    {
        return self::sizeOf($this->root);
    }

    /** @return array{float,float} */
    public static function sizeOf(Node $svg): array
    {
        $viewBox = ViewBox::of($svg);
        $width = self::fixedLength($svg->attribute('width'));
        $height = self::fixedLength($svg->attribute('height'));
        if ($viewBox === null) {
            return [$width ?? self::DEFAULT_WIDTH, $height ?? self::DEFAULT_HEIGHT];
        }
        $ratio = $viewBox->width / $viewBox->height;
        $width ??= $height === null ? $viewBox->width : $height * $ratio;

        return [$width, $height ?? $width / $ratio];
    }

    private static function fixedLength(?string $value): ?float
    {
        $length = $value === null || str_contains($value, '%') ? 0.0 : Numbers::length($value, 0);

        return $length > 0 ? $length : null;
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int} */
    public function rasterize(int $targetWidth, int $targetHeight): array
    {
        [$naturalWidth, $naturalHeight] = $this->naturalSize();
        $scale = min(
            max(1, $targetWidth / $naturalWidth, $targetHeight / $naturalHeight),
            self::MAX_RASTER_SIZE / max($naturalWidth, $naturalHeight),
        );
        $width = max(1, (int) round($naturalWidth * $scale));
        $height = max(1, (int) round($naturalHeight * $scale));

        return DecodedImage::create(self::rasterRows($this->root, $width, $height), true, (int) round($naturalWidth), (int) round($naturalHeight));
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} */
    public static function rasterizeAt(Node $svg, int $width, int $height): array
    {
        return ['w' => $width, 'h' => $height, 'rows' => self::rasterRows($svg, $width, $height), 'alpha' => true];
    }

    /** @return list<string> */
    private static function rasterRows(Node $svg, int $width, int $height): array
    {
        $drawing = Drawing::compile($svg, $width, $height);
        $onWhite = new Canvas($width, $height);
        $onBlack = new Canvas($width, $height);
        $onBlack->fillRect(0, 0, $width, $height, self::BLACK);
        $drawing->paint($onWhite, 0, 0);
        $drawing->paint($onBlack, 0, 0);

        return array_map(self::recoverTransparency(...), $onWhite->rows, $onBlack->rows);
    }

    private static function recoverTransparency(string $onWhite, string $onBlack): string
    {
        $row = '';
        for ($offset = 0, $length = strlen($onWhite); $offset < $length; $offset += 4) {
            $alpha = 255 - ord($onWhite[$offset + 1]) + ord($onBlack[$offset + 1]);
            if ($alpha <= 0) {
                $row .= "\0\0\0\0";
                continue;
            }
            foreach ([2, 1, 0] as $channel) {
                $row .= chr(min(255, intdiv(ord($onBlack[$offset + $channel]) * 255, $alpha)));
            }
            $row .= chr(min(255, $alpha));
        }

        return $row;
    }
}
