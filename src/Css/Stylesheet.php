<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Closure;
use Phpromium\Dom\DocumentMode;
use Phpromium\Dom\Node;

final class Stylesheet
{
    public const INITIAL = InheritedProperties::INITIAL;
    private const MAX_RECORDS = 50000;

    /** @var array<int,RuleSet> by whether the document is in quirks mode */
    private static array $userAgentRules = [];

    /** @var list<FontFace> */
    public private(set) array $fontFaces = [];
    private string $baseUrl = '';
    private RuleSet $rules;
    private StyleComputer $computer;
    private StyleRecord $root;
    private AncestorPath $path;
    private float $rootFontSize = 16.0;
    /** @var array<int,list<Sheet>> */
    private array $shadowSheets = [];
    /** @var array<string,RuleSet> */
    private array $shadowRules = [];
    /** @var ?list<Sheet> */
    private ?array $sheets = null;
    private readonly Containers $containers;

    public function __construct()
    {
        $this->containers = new Containers();
        $this->replaceSheets([], [], '');
    }

    /** @return list<string> */
    public static function split(string $source, string $separator): array
    {
        return Splitter::split($source, $separator);
    }

    /**
     * @param list<Sheet> $sheets
     * @param array<int,list<Sheet>> $shadowSheets by the object id of the shadow root
     */
    public function replaceSheets(array $sheets, array $shadowSheets, string $baseUrl): void
    {
        $this->baseUrl = $baseUrl;
        if ($sheets === $this->sheets && $shadowSheets === $this->shadowSheets) {
            return;
        }
        if ($sheets !== $this->sheets) {
            $this->rules = new RuleSet($sheets);
        }
        $this->path = new AncestorPath();
        $this->sheets = $sheets;
        $this->shadowSheets = $shadowSheets;
        $this->collectDescriptors(array_merge($sheets, ...array_values($shadowSheets)));
    }

    /** @param list<Sheet> $sheets */
    private function collectDescriptors(array $sheets): void
    {
        $this->fontFaces = array_merge(...array_map(static fn(Sheet $sheet) => $sheet->fontFaces, $sheets));
        $keyframes = array_merge(...array_map(static fn(Sheet $sheet) => $sheet->keyframes, $sheets));
        $properties = array_merge(...array_map(static fn(Sheet $sheet) => $sheet->properties, $sheets));
        $computer = new StyleComputer($keyframes, $properties);
        if (!isset($this->computer) || !$computer->isEquivalentTo($this->computer)) {
            $this->computer = $computer;
            $this->root = $computer->createRoot();
        }
    }

    public function apply(Node $root): void
    {
        if (StyleRecord::$created > self::MAX_RECORDS) {
            StyleRecord::$created = 0;
            $this->root = $this->computer->createRoot();
        }
        $styler = new TreeStyler($this->computer, self::userAgentRules(DocumentMode::isQuirky($root)), $this->shadowRulesOf(...), $this->baseUrl, $this->containers);
        $this->containers->forgetAnswers();
        Viewport::$rootFontSize = $this->rootFontSize;
        $fontSize = $styler->measureRoot($root, $this->root, $this->rules);
        if ($fontSize !== $this->rootFontSize) {
            Viewport::$rootFontSize = $this->rootFontSize = $fontSize;
            $this->root = $this->computer->createRoot();
        }
        $styler->apply($root, $this->root, $this->rules, $this->path);
    }

    public function adoptNewFonts(Node $root): void
    {
        if ($this->computer->usesFontUnits) {
            $this->root = $this->computer->createRoot();
            $this->apply($root);
        }
    }

    private static function userAgentRules(bool $isQuirky): RuleSet
    {
        return self::$userAgentRules[(int) $isQuirky] ??= new RuleSet(array_map(
            static fn(string $source) => SheetParser::parse($source),
            $isQuirky ? [UserAgentStyles::SHEET, UserAgentStyles::QUIRKS] : [UserAgentStyles::SHEET],
        ));
    }

    /** @param Closure(Node): ?array{float,float} $measure */
    public function remeasureContainers(Closure $measure): bool
    {
        return $this->containers->remeasure($measure);
    }

    private function shadowRulesOf(Node $shadowRoot): RuleSet
    {
        $sheets = $this->shadowSheets[spl_object_id($shadowRoot)] ?? [];
        $key = implode(',', array_map(static fn(Sheet $sheet) => $sheet->id, $sheets));

        return $this->shadowRules[$key] ??= new RuleSet($sheets);
    }
}
