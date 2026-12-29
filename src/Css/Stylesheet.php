<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class Stylesheet
{
    public const INITIAL = [
        'color' => '#000',
        'font-size' => 16.0,
        'font-weight' => '400',
        'font-style' => 'normal',
        'font-family' => 'serif',
        'line-height' => 'normal',
        'text-align' => 'left',
        'white-space' => 'normal',
        'list-style-type' => 'disc',
        'text-transform' => 'none',
        'visibility' => 'visible',
        'text-decoration' => 'none',
        'border-collapse' => 'separate',
    ];

    private readonly RuleIndex $userAgentRules;
    private readonly RuleIndex $authorRules;

    public function __construct()
    {
        $this->userAgentRules = new RuleIndex();
        $this->authorRules = new RuleIndex();
        self::addRules($this->userAgentRules, UserAgentStyles::SHEET);
    }

    public function parse(string $css): void
    {
        self::addRules($this->authorRules, $css);
    }

    private static function addRules(RuleIndex $index, string $css): void
    {
        foreach (RuleParser::parse($css) as $rule) {
            $index->add($rule);
        }
    }

    /** @return list<string> */
    public static function split(string $source, string $separator): array
    {
        return Splitter::split($source, $separator);
    }

    /** @param array<string,mixed> $parentStyle */
    public function apply(Node $node, array $parentStyle): void
    {
        if ($node->tag === Node::TEXT) {
            $node->style = array_intersect_key($parentStyle, self::INITIAL) + ['display' => 'inline'];
            return;
        }
        $node->hasBlock = null;
        $node->style = $this->cascade($node)->computeStyle($parentStyle);
        if ($node->style['display'] === 'none') {
            return;
        }
        foreach ($node->children as $child) {
            $this->apply($child, $node->style);
        }
    }

    private function cascade(Node $node): Cascade
    {
        $cascade = new Cascade(PresentationalHints::of($node));
        foreach ($this->userAgentRules->match($node) as $rule) {
            $cascade->addUserAgentDeclarations($rule->declarations);
        }
        foreach ($this->authorRules->match($node) as $rule) {
            $cascade->addAuthorDeclarations($rule->declarations);
        }
        $cascade->addAuthorDeclarations(Declaration::parseBlock($node->attribute('style') ?? ''));

        return $cascade;
    }
}
