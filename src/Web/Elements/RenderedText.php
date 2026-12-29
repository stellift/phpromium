<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Dom\Node;

final class RenderedText
{
    private const BLOCK_DISPLAYS = ['block', 'flex', 'grid', 'list-item', 'table', 'table-row', 'flow-root'];

    public static function of(Node $node): string
    {
        $text = preg_replace(['/[ \t]*\n[ \t]*/', '/\n{3,}/'], ["\n", "\n\n"], self::collect($node));

        return trim($text, "\n ");
    }

    private static function collect(Node $node): string
    {
        if ($node->tag === Node::TEXT) {
            $preserves = str_starts_with((string) ($node->style['white-space'] ?? ''), 'pre');
            return $preserves ? $node->text : preg_replace('/[ \t\r\n\f]+/', ' ', $node->text);
        }
        $display = $node->style['display'] ?? 'inline';
        if ($display === 'none') {
            return '';
        }
        if ($node->tag === 'br') {
            return "\n";
        }
        $text = implode('', array_map(self::collect(...), $node->renderedChildren()));

        return match (true) {
            $display === 'table-cell' => "$text\t",
            in_array($display, self::BLOCK_DISPLAYS, true) => $text === '' ? '' : "\n$text\n",
            default => $text,
        };
    }
}
