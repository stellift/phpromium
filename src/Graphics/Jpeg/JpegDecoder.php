<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

use Phpromium\Graphics\DecodedImage;
use Phpromium\Graphics\Orientation;
use RuntimeException;

final class JpegDecoder
{
    public const SIGNATURE = "\xff\xd8\xff";
    private const MAX_DC_SIZE = 15;
    private const START_OF_SCAN = 0xda;
    private const END_OF_IMAGE = 0xd9;
    private const BLOCK_SIZES = [1, 2, 4];

    private ?Frame $frame = null;
    private ?ImageBuilder $builder = null;
    /** @var array<int,list<int>> */
    private array $quantizations = [];
    /** @var array<int,HuffmanTable> */
    private array $dcTables = [];
    /** @var array<int,HuffmanTable> */
    private array $acTables = [];
    private int $restartInterval = 0;
    private ?int $adobeTransform = null;
    private Orientation $orientation = Orientation::Normal;

    private function __construct(private readonly string $data, private readonly int $targetWidth, private readonly int $targetHeight) {}

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int} */
    public static function decode(string $data, int $targetWidth = 0, int $targetHeight = 0): array
    {
        return (new self($data, $targetWidth, $targetHeight))->run();
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool,naturalWidth:int,naturalHeight:int} */
    private function run(): array
    {
        $this->readSegments();
        $frame = $this->frame;
        if ($frame === null) {
            throw new RuntimeException('Corrupt JPEG');
        }
        $builder = $this->builder();
        $rowsPerMcu = max(1, $frame->maxVerticalSampling * $this->blockSize());
        for ($mcuRow = intdiv(count($builder->rows), $rowsPerMcu); count($builder->rows) < $builder->height; $mcuRow++) {
            $builder->addMcuRow($mcuRow);
        }
        $rows = $this->orientation->apply($builder->rows);
        [$width, $height] = $this->orientation->swapsAxes() ? [$frame->height, $frame->width] : [$frame->width, $frame->height];

        return DecodedImage::create($rows, false, $width, $height);
    }

    private function readSegments(): void
    {
        $data = $this->data;
        $length = strlen($data);
        $offset = 2;
        while ($offset + 4 <= $length) {
            if ($data[$offset] !== "\xff") {
                $offset++;
                continue;
            }
            $marker = ord($data[$offset + 1]);
            if ($marker === self::END_OF_IMAGE) {
                return;
            }
            if ($marker === 0xff || $marker < 0xc0 || ($marker >= 0xd0 && $marker <= 0xd8)) {
                $offset += $marker === 0xff ? 1 : 2;
                continue;
            }
            $size = unpack('n', $data, $offset + 2)[1];
            $content = substr($data, $offset + 4, max(0, $size - 2));
            $offset += 2 + $size;
            if ($marker === self::START_OF_SCAN) {
                [$entropyCoded, $offset] = Scan::readEntropyCodedData($data, min($offset, $length));
                $this->readScan($content, $entropyCoded);
            } else {
                $this->readSegment($marker, $content);
            }
        }
    }

    private function readSegment(int $marker, string $content): void
    {
        match ($marker) {
            0xc0, 0xc1, 0xc2 => $this->frame ??= Frame::parse($content, $marker === 0xc2),
            0xc3, 0xc5, 0xc6, 0xc7, 0xc9, 0xca, 0xcb, 0xcd, 0xce, 0xcf => throw new RuntimeException('Unsupported JPEG'),
            0xc4 => $this->readHuffmanTables($content),
            0xdb => $this->readQuantizationTables($content),
            0xdd => $this->restartInterval = strlen($content) < 2 ? 0 : unpack('n', $content)[1],
            0xe1 => $this->orientation = Orientation::fromExif($content),
            0xee => $this->adobeTransform = str_starts_with($content, 'Adobe') && strlen($content) >= 12 ? ord($content[11]) : $this->adobeTransform,
            default => null,
        };
    }

    private function readHuffmanTables(string $content): void
    {
        for ($offset = 0; $offset + 17 <= strlen($content); $offset += 17 + $count) {
            $selector = ord($content[$offset]);
            $counts = array_values(unpack('C16', $content, $offset + 1));
            $count = array_sum($counts);
            $symbols = substr($content, $offset + 17, $count);
            $table = new HuffmanTable($counts, $symbols);
            if ($selector >> 4 === 0) {
                if ($symbols !== '' && max(unpack('C*', $symbols)) > self::MAX_DC_SIZE) {
                    throw new RuntimeException('Corrupt JPEG');
                }
                $this->dcTables[$selector & 15] = $table;
            } else {
                $this->acTables[$selector & 15] = $table;
            }
        }
    }

    private function readQuantizationTables(string $content): void
    {
        for ($offset = 0; $offset < strlen($content); $offset += 1 + $size) {
            $selector = ord($content[$offset]);
            $isWide = $selector >> 4 !== 0;
            $size = $isWide ? 128 : 64;
            if ($offset + 1 + $size > strlen($content)) {
                throw new RuntimeException('Corrupt JPEG');
            }
            $table = ZigZag::EMPTY_BLOCK;
            foreach (array_values(unpack($isWide ? 'n64' : 'C64', $content, $offset + 1)) as $index => $value) {
                $table[ZigZag::ORDER[$index]] = $value;
            }
            $this->quantizations[$selector & 15] = $table;
        }
    }

    private function readScan(string $header, string $entropyCoded): void
    {
        $frame = $this->frame ?? throw new RuntimeException('Corrupt JPEG');
        $count = ord($header[0] ?? "\0");
        if ($count === 0 || strlen($header) < 4 + 2 * $count) {
            throw new RuntimeException('Corrupt JPEG');
        }
        ['start' => $start, 'end' => $end, 'approximation' => $approximation] = unpack('Cstart/Cend/Capproximation', $header, 1 + 2 * $count);
        $decoder = $frame->isProgressive
            ? self::progressiveDecoder($start, min(63, $end), $approximation >> 4, $approximation & 15)
            : new SequentialBlockDecoder();
        $components = $this->scanComponents($header, $count, !$frame->isProgressive || $start === 0, !$frame->isProgressive || $start > 0);
        $scan = new Scan($frame, $components, $decoder, $this->restartInterval);
        $isComplete = !$frame->isProgressive && $count === count($frame->components);
        $scan->run($entropyCoded, $isComplete ? $this->builder()->addMcuRow(...) : null);
    }

    private static function progressiveDecoder(int $start, int $end, int $previousShift, int $shift): BlockDecoder
    {
        return match (true) {
            $start === 0 && $previousShift === 0 => new DcFirstDecoder($shift),
            $start === 0 => new DcRefinementDecoder($shift),
            $previousShift === 0 => new AcFirstDecoder($start, $end, $shift),
            default => new AcRefinementDecoder($start, $end, $shift),
        };
    }

    /** @return list<Component> */
    private function scanComponents(string $header, int $count, bool $needsDcTable, bool $needsAcTable): array
    {
        $components = [];
        for ($index = 0; $index < $count; $index++) {
            $id = ord($header[1 + 2 * $index]);
            $tables = ord($header[2 + 2 * $index]);
            $component = array_find($this->frame->components, static fn(Component $component) => $component->id === $id);
            $dcTable = $this->dcTables[$tables >> 4] ?? null;
            $acTable = $this->acTables[$tables & 15] ?? null;
            if ($component === null || ($needsDcTable && $dcTable === null) || ($needsAcTable && $acTable === null)) {
                throw new RuntimeException('Corrupt JPEG');
            }
            if ($dcTable !== null) {
                $component->dcTable = $dcTable;
            }
            if ($acTable !== null) {
                $component->acTable = $acTable;
            }
            $components[] = $component;
        }

        return $components;
    }

    private function builder(): ImageBuilder
    {
        foreach ($this->frame->components as $component) {
            if (!isset($this->quantizations[$component->quantizationId])) {
                throw new RuntimeException('Corrupt JPEG');
            }
        }

        return $this->builder ??= new ImageBuilder(
            $this->frame,
            $this->quantizations,
            ColorModel::detect($this->frame->components, $this->adobeTransform),
            $this->blockSize(),
        );
    }

    private function blockSize(): int
    {
        [$width, $height] = $this->orientation->swapsAxes()
            ? [$this->targetHeight, $this->targetWidth]
            : [$this->targetWidth, $this->targetHeight];
        $isLargeEnough = fn(int $size): bool => $this->frame->width * $size >= $width * 8 && $this->frame->height * $size >= $height * 8;

        return $width + $height === 0 ? 8 : array_find(self::BLOCK_SIZES, $isLargeEnough) ?? 8;
    }
}
