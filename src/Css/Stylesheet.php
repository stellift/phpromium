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
    /** @var array<string,StyleRecord> by color scheme */
    private array $otherRoots = [];
    private string $colorScheme;
    private string $pageColorScheme = '';
    private AncestorPath $path;
    private float $rootFontSize = 16.0;
    /** @var array<int,list<Sheet>> */
    private array $shadowSheets = [];
    /** @var array<string,RuleSet> */
    private array $shadowRules = [];
    /** @var ?list<Sheet> */
    private ?array $sheets = null;
    /** @var ?list<Sheet> */
    private ?array $ruleSheets = null;
    private readonly Containers $containers;
    /** @var array<int,SchemeDependent> */
    private array $schemeDependents = [];

    public function __construct()
    {
        $this->containers = new Containers();
        $this->colorScheme = ColorScheme::current();
        $this->replaceSheets([], [], '');
    }

    /** @return StyleImpact what another color scheme probably changes, judged by the rules alone */
    public function expectSchemeImpact(): StyleImpact
    {
        return match (true) {
            array_any($this->schemeDependents, static fn(SchemeDependent $dependent) => $dependent->rules->candidatesFor($dependent->node)->mayMoveBoxes($dependent->node)) => StyleImpact::Layout,
            $this->schemeDependents !== [] || $this->computer->followsColorScheme => StyleImpact::Paint,
            default => StyleImpact::None,
        };
    }

    public function followColorScheme(Node $root): StyleImpact
    {
        $previous = $this->colorScheme;
        $this->colorScheme = ColorScheme::current();
        if ($previous === $this->colorScheme) {
            return StyleImpact::None;
        }
        $this->rules->followColorScheme();
        $changesShadows = false;
        foreach ($this->shadowRules as $rules) {
            $changesShadows = $rules->followColorScheme() || $changesShadows;
        }
        $changesEverything = $this->collectDescriptors();
        if ($this->computer->followsColorScheme && !$changesEverything) {
            $this->otherRoots[$previous] = $this->root;
            $this->root = $this->otherRoots[$this->colorScheme] ?? $this->computer->createRoot();
            $changesEverything = true;
        }

        return $changesEverything || $changesShadows || isset($this->schemeDependents[spl_object_id($root)])
            ? $this->restyleAll($root)
            : $this->restyleDependents($root);
    }

    private function restyleAll(Node $root): StyleImpact
    {
        $styles = new StyleSnapshot([$root]);
        $this->apply($root);

        return $styles->compare();
    }

    private function restyleDependents(Node $root): StyleImpact
    {
        $styler = $this->createStyler($root);
        $stale = [];
        foreach ($this->schemeDependents as $id => $dependent) {
            if ($styler->isStale($dependent)) {
                $stale[$id] = $dependent;
            } else {
                $styler->keep($dependent);
            }
        }
        $styles = new StyleSnapshot(array_values(array_map(static fn(SchemeDependent $dependent) => $dependent->node, $stale)));
        foreach ($stale as $id => $dependent) {
            if (!isset($styler->schemeDependents[$id])) {
                $styler->apply($dependent->node, $dependent->parent, $dependent->rules, $dependent->path, $dependent->depth, $dependent->parentLineage);
            }
        }
        $this->schemeDependents = $styler->schemeDependents;

        if ($styler->usesCounters()) {
            $this->apply($root);

            return StyleImpact::Layout;
        }

        return $styles->compare();
    }

    private function createStyler(Node $root): TreeStyler
    {
        return new TreeStyler($this->computer, self::userAgentRules(DocumentMode::isQuirky($root)), $this->shadowRulesOf(...), $this->baseUrl, $this->containers);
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
    public function replaceSheets(array $sheets, array $shadowSheets, string $baseUrl, string $pageColorScheme = ''): bool
    {
        $this->baseUrl = $baseUrl;
        $hasSameScheme = $pageColorScheme === $this->pageColorScheme;
        if ($hasSameScheme && $sheets === $this->sheets && $shadowSheets === $this->shadowSheets) {
            return false;
        }
        $this->pageColorScheme = $pageColorScheme;
        $ruleSheets = array_values(array_filter($sheets, static fn(Sheet $sheet) => $sheet->hasRules()));
        if ($ruleSheets !== $this->ruleSheets) {
            $this->rules = new RuleSet($ruleSheets);
            $this->ruleSheets = $ruleSheets;
            $this->path = new AncestorPath();
        } elseif ($shadowSheets !== $this->shadowSheets) {
            $this->path = new AncestorPath();
        }
        $this->sheets = $sheets;
        $this->shadowSheets = $shadowSheets;
        $this->collectDescriptors();

        return true;
    }

    private function collectDescriptors(): bool
    {
        $sheets = array_merge(...array_map(static fn(Sheet $sheet) => $sheet->withActiveVariants(), array_merge($this->sheets, ...array_values($this->shadowSheets))));
        $this->fontFaces = array_merge(...array_map(static fn(Sheet $sheet) => $sheet->fontFaces, $sheets));
        $keyframes = array_merge(...array_map(static fn(Sheet $sheet) => $sheet->keyframes, $sheets));
        $properties = array_merge(...array_map(static fn(Sheet $sheet) => $sheet->properties, $sheets));
        $computer = new StyleComputer($keyframes, $properties, $this->pageColorScheme);
        if (isset($this->computer) && $computer->isEquivalentTo($this->computer)) {
            return false;
        }
        $this->computer = $computer;
        $this->forgetRecords();

        return true;
    }

    private function forgetRecords(): void
    {
        $this->root = $this->computer->createRoot();
        $this->otherRoots = [];
    }

    public function apply(Node $root): void
    {
        if (StyleRecord::$created > self::MAX_RECORDS) {
            StyleRecord::$created = 0;
            $this->forgetRecords();
        }
        $styler = $this->createStyler($root);
        $this->containers->forgetAnswers();
        Viewport::$rootFontSize = $this->rootFontSize;
        $fontSize = $styler->measureRoot($root, $this->root, $this->rules);
        if ($fontSize !== $this->rootFontSize) {
            Viewport::$rootFontSize = $this->rootFontSize = $fontSize;
            $this->forgetRecords();
        }
        $styler->apply($root, $this->root, $this->rules, $this->path);
        $this->schemeDependents = $styler->schemeDependents;
    }

    public function adoptNewFonts(Node $root): void
    {
        if ($this->computer->usesFontUnits) {
            $this->forgetRecords();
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
