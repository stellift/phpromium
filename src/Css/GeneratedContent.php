<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class GeneratedContent
{
    private const TAG = 'span';
    private const COMPONENT = '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|(?<function>[\w-]+)\((?<arguments>(?:"[^"]*"|\'[^\']*\'|[^()"\']|\([^()]*\))*)\)|(?<keyword>[\w-]+)|(?<slash>\/)/s';
    private const REPLACED = ['img', 'input', 'select', 'textarea', 'br', 'iframe', 'video', 'canvas', 'object', 'embed'];

    public function __construct(private readonly Counters $counters) {}

    public static function isAllowedIn(Node $node): bool
    {
        return !in_array($node->tag, self::REPLACED, true);
    }

    public static function dependsOnSurroundings(?StyleRecord $record): bool
    {
        return $record !== null && ($record->usesContainerUnits || str_contains($record->style['content'] ?? '', 'counter')
            || isset($record->style['counter-reset']) || isset($record->style['counter-increment']) || isset($record->style['counter-set']));
    }

    public function create(Node $origin, StyleRecord $record, int $depth): ?Node
    {
        $content = $record->style['content'] ?? 'none';
        if ($content === 'none' || $content === 'normal' || $record->style['display'] === 'none') {
            return null;
        }
        $this->counters->update($record->style, $depth);
        $text = Node::text($this->evaluate($content, $origin, $record->style));
        $text->style = $record->textStyle;
        $node = new Node(self::TAG);
        $node->append($text);
        $node->parent = $origin;
        $node->style = $record->style;
        $node->customProperties = $record->customProperties;

        return $node;
    }

    /** @param array<string,mixed> $style */
    private function evaluate(string $content, Node $origin, array $style): string
    {
        preg_match_all(self::COMPONENT, $content, $components, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $text = '';
        foreach ($components as $component) {
            if ($component['slash'] !== null) {
                break;
            }
            $text .= match (true) {
                $component['function'] !== null => $this->call(strtolower($component['function']), $component['arguments'], $origin),
                $component['keyword'] !== null => self::quote($component['keyword'], $style['quotes'] ?? 'auto'),
                default => CssString::unquote($component[0]),
            };
        }

        return $text;
    }

    private function call(string $function, string $arguments, Node $origin): string
    {
        $parts = Splitter::split($arguments, ',');
        $name = $parts[0] ?? '';

        return match ($function) {
            'attr' => $origin->attribute(strtolower(Splitter::split($name, ' ')[0] ?? '')) ?? CssString::unquote($parts[1] ?? ''),
            'counter' => $this->counters->format($name, $parts[1] ?? 'decimal'),
            'counters' => $this->counters->formatAll($name, CssString::unquote($parts[1] ?? ''), $parts[2] ?? 'decimal'),
            default => '',
        };
    }

    private static function quote(string $keyword, string $quotes): string
    {
        $marks = match ($quotes) {
            'auto', 'initial' => ["\u{201c}", "\u{201d}"],
            'none' => ['', ''],
            default => array_map(CssString::unquote(...), Splitter::split($quotes, ' ')) + ['', ''],
        };

        return match ($keyword) {
            'open-quote' => $marks[0],
            'close-quote' => $marks[1],
            default => '',
        };
    }
}
