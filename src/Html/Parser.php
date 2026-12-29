<?php

declare(strict_types=1);

namespace Phpromium\Html;

use Phpromium\Dom\Node;

final class Parser
{
    private const TAG = '~\G<(/?)([a-zA-Z][^\s/>]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*+)>~';
    private const DECLARATION = '~\G<[!?/][^>]*>?~';
    private const ATTRIBUTE = '~([^\s=/"\'>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?~';

    private readonly int $length;
    private int $offset = 0;
    private ?Node $body = null;

    private function __construct(
        private readonly string $source,
        private readonly bool $isScripting,
        private readonly Node $root,
        private Node $current,
        private readonly bool $isFragment,
    ) {
        $this->length = strlen($source);
    }

    public static function parseDocument(string $source, bool $isScripting): Node
    {
        $document = new Node(Node::DOCUMENT);
        $html = $document->append(new Node('html'));
        (new self($source, $isScripting, $html, $html, false))->run();

        return $document;
    }

    public static function parseFragment(string $source): Node
    {
        $fragment = new Node(Node::FRAGMENT);
        (new self($source, true, $fragment, $fragment, true))->run();

        return $fragment;
    }

    private function run(): void
    {
        while ($this->offset < $this->length) {
            $this->consumeText();
            if ($this->offset < $this->length) {
                $this->consumeMarkup();
            }
        }
    }

    private function consumeText(): void
    {
        $end = strpos($this->source, '<', $this->offset);
        $end = $end === false ? $this->length : $end;
        if ($end === $this->offset) {
            return;
        }
        $text = substr($this->source, $this->offset, $end - $this->offset);
        $this->offset = $end;
        if (!$this->isFragment && $this->current === $this->root && trim($text) !== '') {
            $this->current = $this->body ??= $this->root->append(new Node('body'));
        }
        $this->current->append(Node::text(Text::decodeEntities($text)));
    }

    private function consumeMarkup(): void
    {
        if (substr($this->source, $this->offset, 4) === '<!--') {
            $end = strpos($this->source, '-->', $this->offset + 4);
            $this->offset = $end === false ? $this->length : $end + 3;
        } elseif (preg_match(self::TAG, $this->source, $match, 0, $this->offset)) {
            $this->offset += strlen($match[0]);
            $tag = strtolower($match[2]);
            $match[1] === '' ? $this->openTag($tag, $match[3]) : $this->closeTag($tag);
        } elseif (preg_match(self::DECLARATION, $this->source, $match, 0, $this->offset)) {
            $this->offset += strlen($match[0]);
        } else {
            $this->current->append(Node::text('<'));
            $this->offset++;
        }
    }

    private function closeTag(string $tag): void
    {
        if ($tag === 'body' || $tag === 'html') {
            return;
        }
        for ($node = $this->current; $node !== null && $node !== $this->root; $node = $node->parent) {
            if ($node->tag === $tag) {
                $this->current = $node->parent;
                return;
            }
            if (($node->tag === 'td' || $node->tag === 'th') && !in_array($tag, Elements::TABLE_PARTS, true)) {
                return;
            }
        }
    }

    private function openTag(string $tag, string $rawAttributes): void
    {
        $attributes = self::parseAttributes($rawAttributes);
        if ($tag === 'html') {
            $this->root->attributes += $attributes;
            return;
        }
        if ($tag === 'body') {
            $this->openBody($attributes);
            return;
        }
        $this->placeInHeadOrBody($tag);
        if (in_array($tag, Elements::CLOSES_PARAGRAPH, true)) {
            $this->closeImplied(['p'], Elements::PARAGRAPH_BARRIERS);
        }
        if (isset(Elements::IMPLIED_END[$tag])) {
            $this->closeImplied(...Elements::IMPLIED_END[$tag]);
        }
        $node = $this->current->append(new Node($tag, $attributes));
        $isSelfClosed = str_ends_with($rawAttributes, '/') && $node->closest('svg') !== null;
        if (in_array($tag, Elements::VOID, true) || $isSelfClosed) {
            return;
        }
        if (in_array($tag, Elements::RAW, true)) {
            $this->consumeRawContent($node);
        } elseif ($tag === 'noscript' && $this->isScripting) {
            $this->consumeRawContent($node);
            $node->removeChildren();
        } else {
            $this->current = $node;
        }
    }

    /** @return array<string,string> */
    private static function parseAttributes(string $source): array
    {
        $attributes = [];
        if (trim($source) === '') {
            return $attributes;
        }
        preg_match_all(self::ATTRIBUTE, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $value = ($match[2] ?? '') . ($match[3] ?? '') . ($match[4] ?? '');
            $attributes[strtolower($match[1])] ??= Text::decodeEntities($value);
        }

        return $attributes;
    }

    private function openBody(array $attributes): void
    {
        if ($this->isFragment) {
            return;
        }
        $this->body ??= $this->root->append(new Node('body'));
        $this->body->attributes += $attributes;
        $this->current = $this->body;
    }

    private function placeInHeadOrBody(string $tag): void
    {
        if ($this->isFragment) {
            return;
        }
        if ($this->body !== null) {
            $this->current = $this->current === $this->root ? $this->body : $this->current;
            return;
        }
        if (!in_array($tag, Elements::HEAD, true)) {
            $this->current = $this->body = $this->root->append(new Node('body'));
        }
    }

    private function closeImplied(array $closable, array $barriers): void
    {
        for ($node = $this->current; $node !== null && $node !== $this->root && !in_array($node->tag, $barriers, true); $node = $node->parent) {
            if (in_array($node->tag, $closable, true)) {
                $this->current = $node->parent;
                return;
            }
        }
    }

    private function consumeRawContent(Node $node): void
    {
        $end = stripos($this->source, "</{$node->tag}", $this->offset);
        $end = $end === false ? $this->length : $end;
        $raw = substr($this->source, $this->offset, $end - $this->offset);
        $node->append(Node::text(in_array($node->tag, Elements::DECODED_RAW, true) ? Text::decodeEntities($raw) : $raw));
        $close = $end < $this->length ? strpos($this->source, '>', $end) : false;
        $this->offset = $close === false ? $this->length : $close + 1;
    }
}
