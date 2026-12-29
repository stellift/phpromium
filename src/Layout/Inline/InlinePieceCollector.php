<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\BoxType;
use Phpromium\Layout\TextStyle;

final class InlinePieceCollector
{
    private const WHITESPACE = " \t\r\n\f";
    private const SPLIT_FLAGS = PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY;

    /** @var list<InlinePiece> */
    private array $pieces = [];

    /**
     * @param list<Node> $nodes
     * @return list<InlinePiece>
     */
    public static function collect(array $nodes): array
    {
        $collector = new self();
        $collector->addNodes($nodes);

        return $collector->pieces;
    }

    /** @param list<Node> $nodes */
    private function addNodes(array $nodes): void
    {
        foreach ($nodes as $node) {
            if (BoxType::isHidden($node)) {
                continue;
            }
            if ($node->tag === Node::TEXT) {
                $this->addText($node);
                continue;
            }
            $kind = self::atomicKind($node);
            if ($kind === null) {
                $this->addInlineElement($node);
            } else {
                $this->pieces[] = new InlinePiece($kind, $node);
            }
        }
    }

    private static function atomicKind(Node $node): ?InlineKind
    {
        return match (true) {
            $node->tag === 'br' => InlineKind::LineBreak,
            BoxType::isAbsolute($node) => InlineKind::Absolute,
            BoxType::isFloating($node) => InlineKind::Floating,
            !BoxType::isTransparent($node) => InlineKind::Box,
            default => null,
        };
    }

    private function addInlineElement(Node $node): void
    {
        $id = $node->attribute('id');
        if ($id !== null) {
            $this->pieces[] = new InlinePiece(InlineKind::Anchor, $node);
        }
        $this->addIndent($node, 'left');
        $this->addNodes($node->children);
        $this->addIndent($node, 'right');
    }

    private function addIndent(Node $node, string $side): void
    {
        $width = BoxMetrics::lengthOrZero($node, "margin-$side") + BoxMetrics::lengthOrZero($node, "padding-$side") + BoxMetrics::borderWidth($node, $side);
        if ($width !== 0.0) {
            $this->pieces[] = new InlinePiece(InlineKind::Indent, $node, $width);
        }
    }

    private function addText(Node $node): void
    {
        $text = TextStyle::transform($node->text, $node->style);
        $whiteSpace = $node->style['white-space'];
        if (in_array($whiteSpace, ['pre', 'pre-wrap', 'break-spaces'], true)) {
            $this->addPreservedText($node, $text, $whiteSpace !== 'pre');
        } else {
            $this->addCollapsedText($node, $text);
        }
    }

    private function addPreservedText(Node $node, string $text, bool $wraps): void
    {
        $font = Font::pick($node->style);
        $size = $node->style['font-size'];
        foreach (explode("\n", str_replace(["\r", "\t"], ['', '    '], $text)) as $index => $line) {
            if ($index > 0) {
                $this->pieces[] = new InlinePiece(InlineKind::LineBreak, $node);
            }
            foreach (self::splitPreservedLine($line, $wraps) as $word) {
                $this->pieces[] = new InlinePiece(InlineKind::Word, $node, $font->width($word, $size), $word);
            }
        }
    }

    /** @return list<string> */
    private static function splitPreservedLine(string $line, bool $wraps): array
    {
        if ($wraps) {
            return preg_split('/( +)/', $line, -1, self::SPLIT_FLAGS);
        }

        return $line === '' ? [] : [$line];
    }

    private function addCollapsedText(Node $node, string $text): void
    {
        $font = Font::pick($node->style);
        $size = $node->style['font-size'];
        foreach (preg_split('/([ \t\r\n\f]+)/', $text, -1, self::SPLIT_FLAGS) as $word) {
            $this->pieces[] = strspn($word, self::WHITESPACE) > 0
                ? new InlinePiece(InlineKind::Space, $node, $font->width(' ', $size))
                : new InlinePiece(InlineKind::Word, $node, $font->width($word, $size), $word);
        }
    }
}
