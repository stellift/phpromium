<?php

declare(strict_types=1);

namespace Phpromium\Html;

use Closure;
use Phpromium\Dom\DocumentMode;
use Phpromium\Dom\Node;

final class Parser
{
    private readonly OpenElements $open;
    private readonly FormattingElements $formatting;
    private Tokenizer $tokenizer;
    private string $unfinishedWrite = '';
    private ?Node $head = null;
    private ?Node $body = null;
    private ?Node $form = null;
    private ?Node $finishedScript = null;
    private bool $skipsNewline = false;

    /** @param ?Closure(Node): void $onInsert */
    private function __construct(
        string $source,
        private readonly bool $isScripting,
        private readonly Node $root,
        private readonly ?Node $context,
        private readonly ?Closure $onInsert = null,
    ) {
        $this->tokenizer = new Tokenizer($source);
        $this->open = new OpenElements($root);
        $this->formatting = new FormattingElements($this->open, $this->insert(...));
    }

    /** @param ?Closure(Node): void $onInsert */
    public static function start(Node $document, string $source, bool $isScripting, ?Closure $onInsert = null): self
    {
        $html = new Node('html');
        $document->append($html);

        return new self($source, $isScripting, $html, null, $onInsert);
    }

    public static function parseDocument(string $source, bool $isScripting): Node
    {
        $document = new Node(Node::DOCUMENT);
        $parser = self::start($document, $source, $isScripting);
        while ($parser->advance() !== null);

        return $document;
    }

    public static function parseFragment(string $source, ?Node $context = null): Node
    {
        $context ??= new Node('body');
        $fragment = new Node(Node::FRAGMENT);
        if (in_array($context->tag, Elements::RAW, true) && $context->isHtml()) {
            $fragment->append(Node::text(in_array($context->tag, Elements::DECODED_RAW, true) ? Text::decodeEntities($source) : $source));
            return $fragment;
        }
        $parser = new self($source, true, $fragment, $context);
        while ($parser->advance() !== null);

        return $fragment;
    }

    public function advance(): ?Node
    {
        $this->finishedScript = null;
        if ($this->unfinishedWrite !== '') {
            $this->tokenizer->prepend($this->unfinishedWrite);
            $this->unfinishedWrite = '';
        }
        $this->consumeTokens();
        if ($this->finishedScript === null && $this->context === null) {
            $this->ensureBody();
        }

        return $this->finishedScript;
    }

    /** @param Closure(Node): bool $runScript */
    public function write(string $markup, Closure $runScript): void
    {
        $main = $this->tokenizer;
        $this->tokenizer = new Tokenizer($this->unfinishedWrite . $markup, false);
        $this->unfinishedWrite = '';
        do {
            $this->finishedScript = null;
            $this->consumeTokens();
        } while ($this->finishedScript !== null && $runScript($this->finishedScript));
        $this->unfinishedWrite = $this->tokenizer->takeRemainder() . $this->unfinishedWrite;
        $this->tokenizer = $main;
    }

    private function consumeTokens(): void
    {
        while ($this->finishedScript === null && ($token = $this->tokenizer->next()) !== null) {
            $this->consume($token);
        }
    }

    private function consume(Token $token): void
    {
        if ($token->kind === Token::TEXT) {
            $this->consumeText($token->data);
            return;
        }
        $this->skipsNewline = false;
        match ($token->kind) {
            Token::START => $this->isForeign($token) ? $this->openForeign($token) : $this->openTag($token),
            Token::END => $this->closeTag($token->data),
            Token::COMMENT => $this->insertInto($this->open->current(), Node::comment($token->data)),
            Token::DOCTYPE => $this->addDoctype($token->attributes),
        };
    }

    /** @param array<string,string> $attributes */
    private function addDoctype(array $attributes): void
    {
        $document = $this->root->parent;
        if ($this->context === null && $document !== null && $document->children[0] === $this->root) {
            $document->insertBefore(new Node(Node::DOCTYPE, $attributes), $this->root);
        }
    }

    private function contextTag(): string
    {
        $current = $this->open->current();

        return $current === $this->root && $this->context !== null ? $this->context->tag : $current->tag;
    }

    private function consumeText(string $text): void
    {
        if ($this->skipsNewline && str_starts_with($text, "\n")) {
            $text = substr($text, 1);
        }
        $this->skipsNewline = false;
        $isBlank = trim($text, " \t\n\f\r") === '';
        if ($text === '' || ($isBlank && $this->context === null && $this->body === null && $this->open->current() === $this->root)) {
            return;
        }
        if (!$isBlank) {
            $this->leaveHead();
        }
        if (!$isBlank && in_array($this->contextTag(), Elements::TABLE_CONTEXT, true) && $this->open->current() !== $this->root) {
            $this->fosterParent(Node::text($text));
            return;
        }
        if (!$isBlank && $this->open->current()->isHtml()) {
            $this->formatting->reconstruct();
        }
        $this->appendText($text);
    }

    private function appendText(string $text): void
    {
        $parent = $this->target($this->open->current());
        $last = array_last($parent->children);
        if ($last?->tag === Node::TEXT && $this->finishedScript === null) {
            $last->text .= $text;
        } else {
            $this->insertInto($this->open->current(), Node::text($text));
        }
    }

    private function target(Node $node): Node
    {
        return $node->content ?? $node;
    }

    private function insertInto(Node $parent, Node $child): Node
    {
        $this->target($parent)->append($child);
        if ($this->onInsert !== null) {
            ($this->onInsert)($child);
        }

        return $child;
    }

    private function insert(Node $node): Node
    {
        $current = $this->open->current();
        $isMisplaced = in_array($current->tag, Elements::TABLE_CONTEXT, true) && !in_array($node->tag, Elements::TABLE_STRUCTURE, true) && $node->tag !== 'form'
            && !in_array($node->tag, ['script', 'style', 'template'], true) && !($node->tag === 'input' && strtolower($node->attribute('type') ?? '') === 'hidden');

        return $isMisplaced ? $this->fosterParent($node) : $this->insertInto($current, $node);
    }

    private function fosterParent(Node $node): Node
    {
        foreach ($this->open->fromTop() as $candidate) {
            if ($candidate->tag === 'template') {
                return $this->insertInto($candidate, $node);
            }
            if ($candidate->tag === 'table' && $candidate->parent !== null) {
                $candidate->parent->insertBefore($node, $candidate);
                $this->onInsert === null || ($this->onInsert)($node);
                return $node;
            }
        }

        return $this->insertInto($this->root, $node);
    }

    private function isForeign(Token $token): bool
    {
        $current = $this->open->current();
        if ($current === $this->root && $this->context !== null) {
            $current = $this->context;
        }

        return !$current->isHtml() && !in_array($current->tag, ForeignContent::HTML_INTEGRATION_POINTS, true)
            && ($token->data !== 'font' || !array_intersect_key($token->attributes, ['color' => 1, 'face' => 1, 'size' => 1]));
    }

    private function openForeign(Token $token): void
    {
        if (in_array($token->data, ForeignContent::BREAKOUT, true)) {
            while (!$this->open->current()->isHtml()) {
                $this->open->pop();
                if ($this->open->current() === $this->root) {
                    break;
                }
            }
            $this->openTag($token);
            return;
        }
        $current = $this->open->current() === $this->root ? $this->context : $this->open->current();
        $this->insertForeign($token, $current->namespace);
    }

    private function insertForeign(Token $token, string $namespace): void
    {
        $node = $this->insert(ForeignContent::create($token->data, $token->attributes, $namespace));
        if (!$token->isSelfClosing) {
            $this->open->push($node);
        }
    }

    private function openTag(Token $token): void
    {
        $tag = $token->data;
        if ($tag === 'html') {
            $this->root->attributes += $this->context === null ? $token->attributes : [];
            return;
        }
        if ($tag === 'body' || $tag === 'head') {
            $this->openSection($tag, $token->attributes);
            return;
        }
        $this->prepareLocation($tag);
        if (in_array($tag, Elements::TABLE_STRUCTURE, true)) {
            $this->openTablePart($tag, $token->attributes);
            return;
        }
        $this->closeBefore($tag);
        if ($tag === 'svg' || $tag === 'math') {
            $this->formatting->reconstruct();
            $this->insertForeign($token, $tag === 'svg' ? Node::SVG_NAMESPACE : Node::MATHML_NAMESPACE);
            return;
        }
        if ($tag === 'form' && $this->form !== null && !$this->open->has('template')) {
            return;
        }
        if ($tag === 'template' && $this->declaresShadow($token->attributes)) {
            $this->openShadow($token->attributes);
            return;
        }
        $this->openElement($tag, $token->attributes);
    }

    /** @param array<string,string> $attributes */
    private function declaresShadow(array $attributes): bool
    {
        $host = $this->open->current();

        return $this->context === null && $host !== $this->root && $host->isHtml() && $host->shadowRoot === null
            && in_array(strtolower($attributes['shadowrootmode'] ?? ''), ['open', 'closed'], true);
    }

    /** @param array<string,string> $attributes */
    private function openShadow(array $attributes): void
    {
        $host = $this->open->current();
        $template = new Node('template', $attributes);
        $template->content = $host->shadowRoot = new Node(Node::SHADOW_ROOT, ['mode' => strtolower($attributes['shadowrootmode']), 'declarative' => '']);
        $host->shadowRoot->host = $host;
        $this->open->push($template);
        $this->formatting->addMarker();
    }

    /** @param array<string,string> $attributes */
    private function openSection(string $tag, array $attributes): void
    {
        if ($this->context !== null) {
            return;
        }
        if ($tag === 'head') {
            if ($this->head === null && $this->body === null) {
                $this->head = $this->insertInto($this->root, new Node('head', $attributes));
                $this->open->push($this->head);
            }
            return;
        }
        $this->ensureBody();
        $this->body->attributes += $attributes;
    }

    private function ensureBody(): void
    {
        $this->ensureHead();
        if ($this->body === null) {
            $this->open->popFrom(1);
            $this->body = $this->insertInto($this->root, new Node('body'));
            $this->open->push($this->body);
        }
    }

    private function ensureHead(): void
    {
        $this->head ??= $this->insertInto($this->root, new Node('head'));
    }

    private function leaveHead(): void
    {
        $current = $this->open->current();
        if ($this->context === null && $this->body === null && ($current === $this->root || $current === $this->head)) {
            $this->ensureBody();
        }
    }

    private function prepareLocation(string $tag): void
    {
        if ($this->context !== null || $this->body !== null) {
            return;
        }
        if (!in_array($tag, Elements::HEAD, true)) {
            $this->leaveHead();
            return;
        }
        $this->ensureHead();
        if ($this->open->current() === $this->root) {
            $this->open->push($this->head);
        }
    }

    /** @param array<string,string> $attributes */
    private function openTablePart(string $tag, array $attributes): void
    {
        $this->clearToTableContext($tag);
        $current = $this->contextTag();
        $isInTemplate = $current === 'template' || ($this->open->current() === $this->root && $this->context?->tag === 'template');
        $required = match ($tag) {
            'caption', 'colgroup', 'tbody', 'thead', 'tfoot' => ['table'],
            'col' => ['colgroup'],
            'tr' => Elements::TABLE_SECTIONS,
            default => ['tr'],
        };
        if (!$isInTemplate && !in_array($current, $required, true)) {
            if (!in_array($current, Elements::TABLE_CONTEXT, true)) {
                return;
            }
            $this->openTablePart($tag === 'col' ? 'colgroup' : ($tag === 'tr' ? 'tbody' : 'tr'), []);
        }
        $node = $this->insertInto($this->open->current(), new Node($tag, $attributes));
        if ($tag !== 'col') {
            $this->open->push($node);
        }
        if ($tag === 'td' || $tag === 'th' || $tag === 'caption') {
            $this->formatting->addMarker();
        }
    }

    private function clearToTableContext(string $tag): void
    {
        $closable = match ($tag) {
            'td', 'th' => ['td', 'th', 'caption'],
            'tr' => ['tr', 'td', 'th', 'caption', 'colgroup'],
            'col' => ['caption', 'td', 'th', 'tr', 'tbody', 'thead', 'tfoot'],
            default => ['caption', 'colgroup', 'tbody', 'thead', 'tfoot', 'tr', 'td', 'th'],
        };
        foreach ($this->open->fromTop() as $node) {
            if ($node->tag === 'table' || $node->tag === 'template' || $node === $this->root) {
                return;
            }
            if (in_array($node->tag, $closable, true)) {
                $this->open->popThrough($node->tag);
                in_array($node->tag, ['td', 'th', 'caption'], true) && $this->formatting->clearToMarker();
            }
        }
    }

    private function closeBefore(string $tag): void
    {
        if ($tag === 'li' || $tag === 'dd' || $tag === 'dt') {
            $this->closeListItem($tag === 'li' ? ['li'] : ['dd', 'dt']);
        }
        if (in_array($tag, Elements::CLOSES_PARAGRAPH, true) && ($tag !== 'table' || !DocumentMode::isQuirky($this->root)) && $this->open->hasInScope('p', Elements::BUTTON_SCOPE)) {
            $this->closeParagraph();
        }
        $current = $this->open->current()->tag;
        if (in_array($tag, Elements::HEADINGS, true) && in_array($current, Elements::HEADINGS, true)) {
            $this->open->pop();
        }
        if (($tag === 'option' || $tag === 'optgroup') && $current === 'option') {
            $this->open->pop();
            $current = $this->open->current()->tag;
        }
        if ($tag === 'optgroup' && $current === 'optgroup') {
            $this->open->pop();
        }
        if (($tag === 'button' && $this->open->hasInScope('button')) || ($tag === 'select' && $this->open->hasInScope('select'))) {
            $this->open->closeImplied();
            $this->open->popThrough($tag);
        }
        if ($tag === 'a' && ($active = $this->formatting->find('a')) !== null) {
            $this->formatting->adopt('a');
            $this->formatting->remove($active);
            $this->open->remove($active);
        }
        if (in_array($tag, ['rb', 'rt', 'rtc', 'rp'], true) && $this->open->hasInScope('ruby')) {
            $this->open->closeImplied($tag === 'rt' || $tag === 'rp' ? 'rtc' : '');
        }
    }

    /** @param list<string> $items */
    private function closeListItem(array $items): void
    {
        foreach ($this->open->fromTop() as $node) {
            if (in_array($node->tag, $items, true)) {
                $this->open->closeImplied($node->tag);
                $this->open->popThrough($node->tag);
                return;
            }
            if ($node === $this->root || (in_array($node->tag, Elements::SPECIAL, true) && !in_array($node->tag, ['address', 'div', 'p'], true))) {
                return;
            }
        }
    }

    private function closeParagraph(): void
    {
        $this->open->closeImplied('p');
        $this->open->popThrough('p');
    }

    /** @param array<string,string> $attributes */
    private function openElement(string $tag, array $attributes): void
    {
        $isFormatting = in_array($tag, Elements::FORMATTING, true);
        if ($isFormatting || !in_array($tag, Elements::SPECIAL, true) || in_array($tag, ['img', 'input', 'br', 'button', 'select'], true)) {
            $this->formatting->reconstruct();
        }
        $node = new Node($tag === 'image' ? 'img' : $tag, $attributes);
        if (in_array($tag, Elements::RAW, true) || ($tag === 'noscript' && $this->isScripting)) {
            $this->insertRaw($node);
            return;
        }
        $this->insert($node);
        if (in_array($node->tag, Elements::VOID, true)) {
            return;
        }
        $this->open->push($node);
        if ($isFormatting) {
            $this->formatting->add($node);
        }
        if (in_array($tag, Elements::FORMATTING_MARKERS, true) || $tag === 'template') {
            $this->formatting->addMarker();
        }
        if ($tag === 'form') {
            $this->form = $node;
        }
        $this->skipsNewline = $tag === 'pre' || $tag === 'listing';
    }

    private function insertRaw(Node $node): void
    {
        $raw = $this->tokenizer->consumeRaw($node->tag);
        if (in_array($node->tag, Elements::DECODED_RAW, true)) {
            $raw = Text::decodeEntities($raw);
        }
        if ($node->tag === 'textarea' && str_starts_with($raw, "\n")) {
            $raw = substr($raw, 1);
        }
        if ($raw !== '' && $node->tag !== 'noscript') {
            $node->append(Node::text($raw));
        }
        $this->insert($node);
        if ($node->tag === 'script' && $this->context === null) {
            $this->finishedScript = $node;
        }
    }

    private function closeTag(string $tag): void
    {
        $current = $this->open->current();
        if (!$current->isHtml() && strtolower($current->tag) === $tag) {
            $this->open->pop();
            return;
        }
        if ($tag === 'body' || $tag === 'html' || $tag === 'head') {
            if ($tag === 'head' && $current === $this->head) {
                $this->open->pop();
            }
            return;
        }
        if (in_array($tag, Elements::FORMATTING, true)) {
            $this->formatting->adopt($tag) || $this->closeAnyOther($tag);
            return;
        }
        match (true) {
            $tag === 'p' => $this->closeParagraphTag(),
            $tag === 'br' => $this->openTag(new Token(Token::START, 'br')),
            $tag === 'li' => $this->closeInScope($tag, Elements::LIST_SCOPE),
            $tag === 'template' => $this->closeTemplate(),
            $tag === 'form' => $this->closeForm(),
            $tag === 'table' || in_array($tag, Elements::TABLE_STRUCTURE, true) => $this->closeTablePart($tag),
            in_array($tag, Elements::HEADINGS, true) => $this->closeHeading(),
            in_array($tag, Elements::SPECIAL, true) => $this->closeInScope($tag, Elements::DEFAULT_SCOPE),
            default => $this->closeAnyOther($tag),
        };
    }

    private function closeParagraphTag(): void
    {
        if (!$this->open->hasInScope('p', Elements::BUTTON_SCOPE)) {
            $this->leaveHead();
            $this->open->push($this->insert(new Node('p')));
        }
        $this->closeParagraph();
    }

    /** @param list<string> $scope */
    private function closeInScope(string $tag, array $scope): void
    {
        if ($this->open->hasInScope($tag, $scope)) {
            $this->open->closeImplied($tag);
            $this->open->popThrough($tag);
            in_array($tag, Elements::FORMATTING_MARKERS, true) && $this->formatting->clearToMarker();
        }
    }

    private function closeHeading(): void
    {
        if (array_any(Elements::HEADINGS, fn(string $heading) => $this->open->hasInScope($heading))) {
            $this->open->closeImplied();
            $this->open->popThrough(...Elements::HEADINGS);
        }
    }

    private function closeTemplate(): void
    {
        if ($this->open->has('template')) {
            $this->open->popThrough('template');
            $this->formatting->clearToMarker();
        }
    }

    private function closeForm(): void
    {
        $form = $this->form;
        $this->form = null;
        if ($form === null) {
            $this->closeInScope('form', Elements::DEFAULT_SCOPE);
        } elseif ($this->open->position($form) !== null) {
            $this->open->closeImplied();
            $this->open->remove($form);
        }
    }

    private function closeTablePart(string $tag): void
    {
        if ($this->open->hasInScope($tag, Elements::TABLE_SCOPE)) {
            $hadCell = $this->open->hasInScope('td', Elements::TABLE_SCOPE) || $this->open->hasInScope('th', Elements::TABLE_SCOPE) || $tag === 'caption';
            $this->open->popThrough($tag);
            $hadCell && $this->formatting->clearToMarker();
        }
    }

    private function closeAnyOther(string $tag): void
    {
        foreach ($this->open->fromTop() as $node) {
            if ($node === $this->root) {
                return;
            }
            if (strtolower($node->tag) === $tag) {
                $this->open->closeImplied($node->tag);
                $this->open->popFrom($this->open->position($node) ?? 1);
                return;
            }
            if (in_array($node->tag, Elements::SPECIAL, true) && $node->isHtml()) {
                return;
            }
        }
    }
}
