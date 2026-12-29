<?php

declare(strict_types=1);

use Phpromium\Browser\Browser;
use Phpromium\Browser\Key;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\Font;
use Phpromium\Graphics\FontLibrary;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Graphics\WebFontRegistry;
use Phpromium\Net\Request;
use Phpromium\Platform\Cursor;
use Phpromium\Platform\Display;
use Phpromium\Platform\KeyboardMap;
use Phpromium\Platform\KeyComposer;
use Phpromium\Shell\CommandKind;
use Phpromium\Shell\Damage;
use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Icons\FaviconLoader;
use Phpromium\Shell\Icons\IconStore;
use Phpromium\Shell\Icons\IcoDecoder;
use Phpromium\Shell\Icons\Mark;
use Phpromium\Shell\Session\DesktopTheme;
use Phpromium\Shell\Session\Preferences;
use Phpromium\Shell\Session\SettingsDatabase;
use Phpromium\Shell\Session\ThemeChoice;
use Phpromium\Shell\Pixels;
use Phpromium\Shell\Start\StartSites;
use Phpromium\Shell\Stage\LivingGround;
use Phpromium\Shell\Stage\Reveal;
use Phpromium\Css\ColorScheme;
use Phpromium\Dom\FormControl;
use Phpromium\Shell\Stage\Sky;
use Phpromium\Shell\InternalPages;
use Phpromium\Shell\LoadingBar;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Palette\Suggestions;
use Phpromium\Shell\Palette\TextField;
use Phpromium\Shell\Palette\Visits;
use Phpromium\Shell\Session\SessionStore;
use Phpromium\Shell\Shell;
use Phpromium\Shell\ShellLayout;
use Phpromium\Shell\Sidebar\Control;
use Phpromium\Shell\Sidebar\SidebarLayout;
use Phpromium\Shell\Tabs\Snapshot;
use Phpromium\Shell\Tabs\Tab;
use Phpromium\Shell\Tabs\TabList;
use Phpromium\Shell\Text;
use Phpromium\Shell\Theme;
use Phpromium\Shell\Typeface;

require __DIR__ . '/../src/autoload.php';

final class RecordingDisplay implements Display
{
    public int $width = 1000;
    public int $height = 700;
    /** @var list<array{int,int,int,int}> */
    public array $areas = [];
    public string $clipboard = '';
    public Canvas $screen;

    public function __construct()
    {
        $this->screen = new Canvas($this->width, $this->height);
    }

    public function setTitle(string $title): void {}

    public function present(array $rows, int $left, int $top): void
    {
        $this->areas[] = [$left, $top, strlen($rows[0]) >> 2, count($rows)];
        Pixels::draw($this->screen, $rows, $left, $top);
    }

    public function setCursor(Cursor $cursor): void {}

    public function requestClipboard(): void {}

    public function offerClipboard(string $text): void
    {
        $this->clipboard = $text;
    }

    public function close(): void {}

    public function nextEvent(float $wait): ?array
    {
        return null;
    }

    /** @return list<array{int,int,int,int}> */
    public function take(): array
    {
        [$areas, $this->areas] = [$this->areas, []];

        return $areas;
    }
}

$failures = 0;
$check = static function (string $name, bool $isOk) use (&$failures): void {
    $failures += $isOk ? 0 : 1;
    echo $isOk ? 'ok    ' : 'FAIL  ', $name, "\n";
};
$key = static fn(int $symbol, int $modifiers = 0) => new Key($symbol, $modifiers);
const SHIFT = 1;
const CONTROL = 4;

$count = static fn(string $mask) => intdiv(substr_count($mask, "\xff"), 4);
$isOrdered = true;
for ($level = 0; $level <= Bayer::LEVELS; $level++) {
    $covered = 0;
    for ($y = 0; $y < Bayer::SIZE; $y++) {
        $covered += $count(Bayer::mask($level, $y, Bayer::SIZE));
        $isOrdered = $isOrdered && ($level === 0 || (Bayer::mask($level - 1, $y, 8) & ~Bayer::mask($level, $y, 8)) === str_repeat("\0", 32));
    }
    $isOrdered = $isOrdered && $covered === $level;
}
$check('each dither level covers its share and contains the previous one', $isOrdered);
$check('dither cells repeat over rows and columns', Bayer::mask(20, 0, 32, 2) === Bayer::mask(20, 1, 32, 2) && Bayer::mask(20, 16, 32, 2) === Bayer::mask(20, 0, 32, 2));
$check('a flat shape gives the same mask', Bayer::shapedMask(array_fill(0, 21, 13), 5, 21, 1) === Bayer::mask(13, 5, 21));
$check('mixing takes masked pixels from the second row', Bayer::mix('aaaabbbb', 'ccccdddd', "\0\0\0\0\xff\xff\xff\xff") === 'aaaadddd');

$time = 10.0;
$motion = new Motion(true, static function () use (&$time): float {
    return $time;
});
$step = static function (float $seconds) use ($motion, &$time): array {
    $time += $seconds;

    return $motion->advance();
};
$motion->animate('x', 100, 0.2);
$step(0.8);
$check('motion starts with the first frame, however late', $motion->value('x') === 0.0);
$step(0.04);
$step(0.04);
$middle = $motion->value('x');
$check('motion eases out', $middle > 50 && $middle < 100);
$motion->animate('x', 0, 0.2);
$check('an interrupted motion continues from where it is', abs($motion->value('x') - $middle) < 0.001);
$step(5);
$check('a pause between frames is a small step', $motion->value('x') > 10 && $motion->isMoving());
for ($frames = 1; $motion->isMoving(); $frames++) {
    $step(5);
}
$check('motion lands on the target once', $frames === 5 && $motion->value('x') === 0.0 && $step(1) === []);
$still = new Motion(false);
$still->animate('x', 7);
$check('without animations values change at once', $still->value('x') === 7.0 && !$still->isMoving());

$damage = new Damage(new PixelBounds(0, 0, 100, 100));
$damage->add(new PixelBounds(-5, 0, 10, 10));
$damage->add(new PixelBounds(50, 50, 60, 60));
$damage->add(new PixelBounds(5, 5, 20, 20));
$damage->add(new PixelBounds(200, 200, 210, 210));
$areas = array_map(static fn(PixelBounds $area) => [$area->left, $area->top, $area->right, $area->bottom], $damage->take());
sort($areas);
$check('damage is clipped, merged and kept apart', $areas === [[0, 0, 20, 20], [50, 50, 60, 60]] && $damage->take() === []);

$bare = new Shell(1100, 760);
$check('a bare shell keeps the page below the strip', [$bare->page->left, $bare->page->top, $bare->viewportWidth, $bare->viewportHeight] === [0, 42, 1100, 718]);
$layout = new ShellLayout(1280, 800, 240, false);
$check('the page is an inset card', [$layout->page->left, $layout->page->top, $layout->page->right, $layout->page->bottom] === [240, 8, 1272, 792]);
$check('the sidebar stays usable in small windows', ShellLayout::clampSidebar(360, 640) === 320 && ShellLayout::clampSidebar(20, 1280) === ShellLayout::MIN_SIDEBAR && !ShellLayout::allowsSidebar(600));
$sidebar = new SidebarLayout(240, 800);
$tabs = [new Tab('https://a.example/'), new Tab('https://b.example/')];
$check('a tab is found below the pointer', $sidebar->hit(60, SidebarLayout::LIST_TOP + SidebarLayout::ROW + 10, $tabs, 0)?->tab === $tabs[1]->id);
$check('the close button wins over its tab', $sidebar->hit(215, SidebarLayout::LIST_TOP + 18, $tabs, 0)?->control === Control::CloseTab);
$check('the edge resizes', $sidebar->hit(238, 400, $tabs, 0)?->control === Control::Edge);
$check('empty space is nothing', $sidebar->hit(60, 600, $tabs, 0) === null);
foreach ([240, 56] as $width) {
    $sidebar = new SidebarLayout($width, 500);
    $isApart = true;
    $boxes = array_map($sidebar->bounds(...), [...Control::buttons(), Control::Address, Control::NewTab]);
    $boxes[] = $sidebar->list();
    foreach ($boxes as $index => $box) {
        foreach (array_slice($boxes, $index + 1) as $other) {
            $isApart = $isApart && !$box->overlaps($other->left, $other->top, $other->right, $other->bottom);
        }
    }
    $check("controls do not overlap at width $width", $isApart);
}

$first = new Tab('about:one');
$list = new TabList($first);
$second = $list->open(new Tab('about:two'));
$third = $list->open(new Tab('about:three'));
$list->step(1);
$check('stepping wraps around', $list->active === $first);
$list->activateNumber(9);
$check('nine is the last tab', $list->active === $third);
$list->move($third, 0);
$check('moving a tab keeps it active', $list->tabs === [$third, $first, $second] && $list->active === $third);
$list->close($third);
$check('closing activates the neighbour', $list->active === $first && $list->reopen()?->url === 'about:three');
$list = new TabList($first);
$check('the last tab is not closed', !$list->close($first) && $list->tabs === [$first]);
$between = new TabList($first);
$between->open($second);
$between->activate($first);
$background = $between->open(new Tab('about:back'), false);
$check('background tabs open next to the active one', $between->tabs[1] === $background && $between->active === $first);

$rows = array_fill(0, 30, str_repeat("\x01\x02\x03\0", 40));
$snapshot = Snapshot::of($rows);
$check('a snapshot returns the pixels for the same size only', $snapshot->rows(40, 30) === $rows && $snapshot->rows(41, 30) === [] && $snapshot->size() < 500);

$field = new TextField();
$field->fill('https://example.com/some page');
$check('filling selects everything', $field->selectedText() === 'https://example.com/some page');
$field->handle($key(ord('x')));
$check('typing replaces the selection', $field->text === 'x' && $field->caret === 1);
$field->insert(' olá mundo');
$field->handle($key(Key::LEFT, CONTROL));
$check('word movement respects letters', $field->caret === 6);
$field->handle($key(Key::BACKSPACE, CONTROL));
$check('word deletion', $field->text === 'x mundo' && $field->caret === 2);
$field->handle($key(Key::END, SHIFT));
$check('shift selects', $field->selectedText() === 'mundo');
$field->handle($key(Key::LEFT));
$check('left collapses the selection', $field->caret === 2 && !$field->hasSelection());
$field->handle($key(Key::HOME));
$field->handle($key(Key::DELETE));
$check('home and delete', $field->text === ' mundo');
$field->fill('');
$field->insert("e\u{301}a\nb");
$check('combined characters count as one, line breaks become spaces', $field->text === "e\u{301}a b" && $field->caret === 4);

$list = new TabList(new Tab('https://current.example/', 'Current'));
$list->open(new Tab('https://news.example/', 'Daily news'), false);
$visits = new Visits();
$visits->add('https://old.example/', 'Old page');
$visits->add('https://news.example/', 'Daily news');
$found = Suggestions::find('news', true, $list, $visits, 6);
$check('typing offers a search first, then the open tab once', count($found) === 2 && $found[0]->action === 'Search' && $found[1]->action === 'Switch to tab');
$check('an address is opened directly', Suggestions::find('php.net', true, $list, $visits, 6)[0]->url === 'https://php.net');
$check('untouched text lists tabs and history', array_map(static fn($suggestion) => $suggestion->title, Suggestions::find('https://current.example/', false, $list, $visits, 6)) === ['Daily news', 'Old page']);

$display = new RecordingDisplay();
$motion = new Motion(true, static function () use (&$time): float {
    return $time;
});
$shell = new Shell(1000, 700, false, $motion);
$settle = static function () use ($shell, &$time, $display): int {
    $frames = 0;
    while ($shell->timeUntilFrame() < INF && $frames < 500) {
        $time += 1 / 60;
        $shell->tick();
        $frames++;
    }

    return $frames;
};
$canvas = new Canvas($shell->viewportWidth, $shell->viewportHeight);
$shell->presentPage($canvas);
$shell->attach($display);
$shell->tick();
$settle();
$display->take();
$shell->tick();
$check('nothing is sent and no frame is due when nothing changes', $display->take() === [] && $shell->timeUntilFrame() === INF);
$shell->presentPage($canvas);
$check('a page repaint sends only the page', $display->take() === [[240, 8, 752, 684]]);
$shell->movePointer(60, 155);
$settle();
$areas = $display->take();
$check('hovering a tab sends only its row', $areas !== [] && array_unique($areas, SORT_REGULAR) === [[8, 136, 224, 36]]);
$check('events over the page are left to the page', !$shell->press(1, 500, 300) && !$shell->movePointer(500, 300) && !$shell->release());
$shell->pressKey($key(ord('l'), CONTROL));
$check('an open palette takes events over the page', $shell->press(5, 500, 300) && $shell->movePointer(500, 300));
$check('the palette opens within its time', $settle() <= 13);
$shell->pressKey($key(ord('z')));
$display->take();
$shell->pressKey($key(ord('y')));
$settle();
$check('typing repaints only the panel', array_all($display->take(), static fn(array $area) => $area[3] < 200));
$shell->pressKey($key(ord('a'), CONTROL));
$shell->pressKey($key(ord('x'), CONTROL));
$check('cut offers the text to the clipboard', $display->clipboard === 'zy');
$shell->handle(['paste', 'about:phpromium']);
$shell->pressKey($key(Key::ENTER));
$command = $shell->takeCommand();
$check('enter opens the pasted address', $command?->kind === CommandKind::Open && $command->url === 'about:phpromium' && !$shell->isLeavingPage());
$settle();
$shell->pressKey($key(ord('B'), CONTROL | SHIFT));
$width = $shell->viewportWidth;
$time += 1 / 60;
$shell->tick();
$isDelayed = $shell->viewportWidth === $width;
$settle();
$check('the page is laid out once, after the sidebar stops', $isDelayed && $shell->viewportWidth === 1000 - ShellLayout::RAIL_WIDTH - 8);
$shell->startLoading($shell->tabs->active, 'https://slow.example/');
$shell->tick();
$time += 1;
$display->take();
$shell->tick();
$check('a loading frame repaints small areas', array_sum(array_map(static fn(array $area) => $area[2] * $area[3], $display->take())) < 12000);
$time += 30;
$shell->tick();
$check('late frames do not queue', $shell->timeUntilFrame() > 0 && $shell->timeUntilFrame() < 0.05);
$shell->stopLoading($shell->tabs->active, 'https://slow.example/');
$settle();
$check('loading ends', $shell->timeUntilFrame() === INF);

$reach = array_map(LoadingBar::reach(...), [0.0, 0.5, 2.0, 60.0]);
$check('loading progress grows and never completes by itself', $reach[0] === 0.0 && $reach[1] < $reach[2] && $reach[2] < $reach[3] && $reach[3] < 1);

$luminance = static function (array $color): float {
    [$red, $green, $blue] = array_map(static fn(int $value) => $value <= 10 ? $value / 255 / 12.92 : (($value / 255 + 0.055) / 1.055) ** 2.4, array_slice($color, 0, 3));

    return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
};
$contrast = static function (array $first, array $second) use ($luminance): float {
    [$dark, $light] = [min($luminance($first), $luminance($second)), max($luminance($first), $luminance($second))];

    return ($light + 0.05) / ($dark + 0.05);
};
foreach ([Theme::light(), Theme::dark()] as $theme) {
    $lowest = INF;
    $hovered = static fn(array $surface) => array_map(static fn(int $channel) => (int) ($surface[$channel] + ($theme->hover[$channel] - $surface[$channel]) * $theme->hover[3]), [0, 1, 2]);
    $surfaces = [$theme->ground, $theme->paper, $theme->field];
    foreach ([...$surfaces, ...array_map($hovered, $surfaces)] as $surface) {
        foreach ([$theme->ink, $theme->muted, $theme->accent] as $text) {
            $lowest = min($lowest, $contrast($surface, $text));
        }
    }
    $check(sprintf('%s text contrast %.1f', $theme->name, $lowest), $lowest >= 4.5);
}

$bitmap = pack('VVVvvVVVVVV', 40, 2, 4, 1, 32, 0, 0, 0, 0, 0, 0)
    . "\x01\x02\x03\xff\x04\x05\x06\x80" . "\x07\x08\x09\xff\0\0\0\0" . str_repeat("\0", 8);
$icon = IcoDecoder::decode("\0\0\x01\0\x01\0" . pack('CCCCvvVV', 2, 2, 0, 0, 1, 32, strlen($bitmap), 22) . $bitmap);
$check('bitmap icons are decoded from the bottom row up', $icon['rows'] === ["\x09\x08\x07\xff\0\0\0\0", "\x03\x02\x01\xff\x06\x05\x04\x80"]);

$directory = __DIR__ . '/../.tools/tmp/session-test-' . getmypid();
$store = new SessionStore($directory);
$list = new TabList(new Tab('https://a.example/', 'A'));
$list->open(new Tab('https://b.example/', 'B'));
$store->save($list);
$recovered = $store->recover();
$check('tabs of a lost session come back once', array_column($recovered, 'url') === ['https://a.example/', 'https://b.example/'] && $recovered[1]['wasActive'] && $store->recover() === []);
@rmdir($directory);

$keyboard = new KeyboardMap(10, 6, [ord('a'), ord('A'), 0, 0, 0xaa, 0, 0xfe51, 0xfe50, 0x6c6, 0, 0, 0, 0xff95, 0xffb7, 0, 0, 0, 0, 0xe7, 0xc7, 0, 0, 0, 0, ord('e'), ord('E'), 0, 0, 0x20ac, 0]);
$check('modifiers pick the keysym', $keyboard->keysym(10, 0) === ord('a') && $keyboard->keysym(10, 1) === ord('A') && $keyboard->keysym(10, 0x80) === 0xaa && $keyboard->keysym(11, 0x2000) === 0x6c6);
$check('caps lock and num lock work', $keyboard->keysym(13, 2) === 0xc7 && $keyboard->keysym(12, 0x10) === ord('7') && $keyboard->keysym(12, 0) === 0xff95);
$check('the euro sign is text', new Key($keyboard->keysym(14, 0x80), 0x80)->text === '€');
$type = static function (array $keysyms, bool $isPortuguese = false): string {
    $composer = new KeyComposer($isPortuguese);

    return implode('', array_map(static fn(int $keysym) => new Key($keysym, 0)->text, array_merge(...array_map($composer->press(...), $keysyms))));
};
$check('dead keys compose letters', $type([0xfe53, ord('a'), 0xfe53, 0xffe1, ord('O'), 0xfe52, ord('e'), 0xfe50, ord('a'), 0xfe57, ord('u'), 0xfe5a, ord('z')]) === 'ãÕêàüž');
$check('dead keys give their own sign', $type([0xfe51, ord(' '), 0xfe53, 0xfe53, 0xfe51, ord('t')]) === "'~'t");
$check('acute and c follow the language', $type([0xfe51, ord('c')]) === 'ć' && $type([0xfe51, ord('c')], true) === 'ç');
$check('the compose key works', $type([0xff20, ord(','), ord('c'), 0xff20, ord('a'), ord('~'), 0xff20, ord('='), ord('e'), 0xff20, ord('q'), ord('q'), ord('x')]) === 'çã€x');

$regular = Typeface::text();
$directory = dirname(__DIR__) . '/src/Shell/Fonts';
$text = FontLibrary::load("$directory/Figtree.ttf");
$accent = FontLibrary::load("$directory/DepartureMono.otf");
$ink = static fn(Font $font) => array_sum(array_map(array_sum(...), $font->glyph(ord('H'), 44)[2]));
$check('the bundled fonts are small and carry their licences', array_sum(array_map(filesize(...), glob("$directory/*.[to]tf"))) < 150_000 && count(glob("$directory/*-OFL.txt")) === 2);
$check('each weight is loaded once', $regular === Typeface::text() && $regular !== Typeface::text(Typeface::MEDIUM));
$check('weights get heavier step by step', $ink($regular) < $ink(Typeface::text(Typeface::MEDIUM)) && $ink(Typeface::text(Typeface::MEDIUM)) < $ink(Typeface::text(Typeface::STRONG)));
$letters = Font::chars('ãçéõúâêôàÃÇÉÕÚŁłŞşŽž0123456789–—…“”←→');
$check('accents, digits and arrows have glyphs in both fonts', array_all($letters, static fn(int $letter) => $text->hasGlyph($letter) && $accent->hasGlyph($letter)));
$check('accented letters differ from plain ones', $regular->glyph(0xe3, 13) !== $regular->glyph(ord('a'), 13) && $regular->glyph(0xe7, 13) !== $regular->glyph(ord('c'), 13));
$check('other scripts fall back to installed fonts', !$text->hasGlyph(0x416) && $regular->width('Ж', 13) > 0 && $regular->glyph(0x416, 13)[2] !== [] && $regular->glyph(0x416, 13) !== $regular->glyph(0xffff, 13));
$check('the accent font sits on whole pixels', $accent->advance(ord('m')) * Text::SMALL === 7.0 && array_unique(array_merge(...array_map(array_values(...), Typeface::accent()->glyph(ord('T'), Text::SMALL)[2]))) === [256]);

$visits = new Visits();
$visits->add('https://a.example/one', 'One');
$visits->add('about:phpromium', 'Home');
$visits->add('http://user:secret@www.b.example/two', 'Two <b>');
$visits->add('https://a.example/three', 'Three');
$sites = new StartSites($visits, new FaviconLoader())->markup();
preg_match_all('/href="([^"]*)"/', $sites, $links);
$check('recent sites come first on the start page', array_slice($links[1], 0, 3) === ['https://a.example/', 'http://www.b.example/', 'https://pt.wikipedia.org/'] && count($links[1]) === 6);
$check('sites never show credentials', !str_contains($sites, 'secret'));
$pages = new InternalPages(new StartSites(new Visits(), new FaviconLoader()));
$start = $pages->find('about:phpromium');
$check('internal pages are complete', str_contains($start, 'name=q') && str_contains($start, 'pt.wikipedia.org') && !str_contains($start . $pages->error('Failed', 'https://a.example/') . $pages->find('about:crash?https%3A%2F%2Fa.example%2F'), '{{'));
$tile = Mark::tile(32);
$check('the window icon is an opaque square', count($tile) === 32 && strlen($tile[0]) === 128 && count(array_unique($tile)) > 8);

$old = array_fill(0, 90, Theme::pixels([200, 200, 200, 1.0], 160));
$new = array_fill(0, 90, Theme::pixels([20, 20, 20, 1.0], 160));
$check('circle extents follow the radius', Reveal::halfWidth(5, 0) === 5 && Reveal::halfWidth(5, 3) === 4 && Reveal::halfWidth(5, 5) === -1 && Reveal::halfWidth(-2, 0) === -1);
foreach (['opening' => true, 'closing' => false] as $name => $isOpening) {
    $reveal = new Reveal($old, new PixelBounds(0, 0, 160, 90), 20, 70, $isOpening, Theme::BLUE);
    $isHeld = $reveal->rows() === $old;
    $reveal->show($new);
    $screen = new Canvas(160, 90);
    Pixels::draw($screen, $old, 0, 0);
    $isFirstOld = $reveal->rows() === $old;
    $isExact = true;
    foreach ([0.05, 0.3, 0.55, 0.8, 1.0] as $progress) {
        foreach ($reveal->advance($progress) as [$rows, $left, $top]) {
            Pixels::draw($screen, $rows, $left, $top);
        }
        $isExact = $isExact && $screen->rows === $reveal->rows();
    }
    $check("a circle $name goes from the old image to the new one", $isHeld && $isFirstOld && $isExact && $screen->rows === $new);
}

$item = static fn(int $parent, int $key, string $name, string $type, int $start, int $end) => pack('VVVva1xVV', 0, $parent, $key, strlen($name), $type, $start, $end);
$names = '/org/gnome/desktop/interface/' . 'color-scheme' . "prefer-dark\0\0s";
$text = 24 + 8 + 2 * 24;
$database = 'GVariant' . pack('V4', 0, 0, 24, $text) . pack('VV', 0, 0)
    . $item(0xffffffff, $text, '/org/gnome/desktop/interface/', 'L', 0, 0) . $item(0, $text + 29, 'color-scheme', 'v', $text + 41, $text + 55) . $names;
$check('desktop settings are read', SettingsDatabase::parse($database)?->text('/org/gnome/desktop/interface/color-scheme') === 'prefer-dark' && SettingsDatabase::parse($database)->text('/org/gnome/color-scheme') === null);
$check('broken desktop settings are ignored', SettingsDatabase::parse('') === null && SettingsDatabase::parse(substr($database, 0, 60)) === null && SettingsDatabase::parse(str_repeat("\xff", 90)) === null);
$directory = sys_get_temp_dir() . '/phpromium-theme-' . getmypid();
mkdir("$directory/dconf", 0o700, true);
file_put_contents("$directory/dconf/user", $database);
$preferences = Preferences::load("$directory/state", new DesktopTheme($directory));
$isAutomatic = $preferences->choice === ThemeChoice::Automatic && $preferences->theme === 'dark';
unlink("$directory/dconf/user");
$isPatient = !$preferences->follow(1) && $preferences->follow(3) && $preferences->theme === 'light';
$check('the automatic theme follows the desktop', $isAutomatic && $isPatient);
$cycle = [];
for ($step = 0; $step < 3; $step++) {
    $preferences->chooseNext(3);
    $cycle[] = "{$preferences->choice->value}:$preferences->theme";
}
$check('every press of the theme button changes the theme', $cycle === ['dark:dark', 'auto:light', 'dark:dark']);
$check('the theme choice is remembered', Preferences::load("$directory/state", new DesktopTheme(null))->choice === ThemeChoice::Dark);
array_map(unlink(...), glob("$directory/state/*"));
array_map(rmdir(...), ["$directory/state", "$directory/dconf", $directory]);

foreach ([true, false] as $isAnimated) {
    $time = 50.0;
    $motion = new Motion($isAnimated, static function () use (&$time): float {
        return $time;
    });
    $shell = new Shell(1000, 700, false, $motion);
    $display = new RecordingDisplay();
    $canvas = new Canvas($shell->viewportWidth, $shell->viewportHeight);
    $shell->attach($display);
    $shell->presentPage($canvas);
    $time++;
    $shell->tick();
    $switch = static function () use ($shell, $canvas): void {
        $shell->pressKey(new Key(ord('D'), 5));
        $shell->takeCommand() === null || $shell->presentPage($canvas);
    };
    $finish = static function () use ($shell, &$time): int {
        for ($frames = 0; $shell->timeUntilFrame() < INF; $frames++) {
            $time += 1 / 60;
            $shell->tick();
        }

        return $frames;
    };
    $switch();
    $switch();
    if (!$isAnimated) {
        $check('without animations the theme changes at once', !$shell->isRevealing && $shell->timeUntilFrame() === INF && $display->screen->rows === $shell->compose());
        continue;
    }
    for ($frame = 0; $frame < 9; $frame++) {
        $time += 1 / 60;
        $shell->tick();
    }
    $before = $display->screen->rows;
    $switch();
    $switch();
    $check('a second switch starts from what is on the screen', $shell->isRevealing && count(array_diff_assoc($before, $display->screen->rows)) < 80);
    $frames = $finish();
    $switch();
    for ($slow = 0; $shell->timeUntilFrame() < INF; $slow++) {
        $time += 0.8;
        $shell->tick();
    }
    $check('slow steps still show the circle', $slow >= 8 && $display->screen->rows === $shell->compose());
    $check('the circle ends with the new theme and rests', $frames > 20 && !$shell->isRevealing);
}

foreach ([Theme::light(), Theme::dark()] as $theme) {
    $now = 10.0;
    $ground = new LivingGround($now);
    $page = Sky::rows(800, 600, $theme);
    for ($y = 200; $y < 240; $y++) {
        $page[$y] = substr_replace($page[$y], Theme::pixels($theme->ink, 100), 1200, 400);
    }
    $screen = $ground->cover($page, $theme);
    $isFirstResting = $screen === $page;
    $step = static function () use ($ground, &$screen, &$now): array {
        $now += LivingGround::STEP_TIME + 0.001;
        $changed = [];
        foreach ($ground->step($now) as $top => $rows) {
            array_splice($screen, $top, count($rows), $rows);
            array_push($changed, ...array_keys(array_fill($top, count($rows), true)));
        }

        return $changed;
    };
    $ground->follow(80, 90, $now);
    for ($count = 0; $count < 30; $count++) {
        $step();
    }
    $isNear = $screen[90] !== $page[90] && substr($screen[90], 1600) === substr($page[90], 1600) && $screen[300] === $page[300];
    $isKept = array_all(range(200, 239), static fn(int $y) => substr($screen[$y], 1200, 400) === substr($page[$y], 1200, 400));
    $check("the $theme->name ground starts at rest and glows only near the pointer", $isFirstResting && $isNear && $isKept);
    $check("a repainted $theme->name page keeps the moving ground", $ground->cover($page, $theme) === $screen);
    $ground->leave();
    for ($count = 0; $count < 60; $count++) {
        $step();
    }
    $check("the $theme->name glow cools down", array_slice($screen, 0, 280) === array_slice($page, 0, 280));
    while ($ground->isMoving($now) && $now < 60) {
        $step();
    }
    $check("the $theme->name ground comes to rest", $screen === $page && $now < 40 && $ground->timeUntilStep($now) === INF && $step() === []);
}

$shell = new Shell(1100, 760, false);
$browser = new Browser(1100, 760, true, $shell);
$call = static fn(string $method, mixed ...$arguments) => (new ReflectionMethod($browser, $method))->invoke($browser, ...$arguments);
$read = static fn(string $property) => (new ReflectionProperty($browser, $property))->getValue($browser);
$press = static fn(int $symbol, int $modifiers = 0) => $call('pressKey', new Key($symbol, $modifiers));
$call('navigate', new Request('file://' . __DIR__ . '/web/interaction.html'));
$node = static fn(string $id) => array_find($read('page')->document->descendants(), static fn($node) => $node->attribute('id') === $id);
[$x, $y, $width, $height] = Phpromium\Layout\HitTester::bounds($read('page')->layout->items, $node('button'));
$position = [(int) ($x + $width / 2) + $shell->page->left, (int) ($y + $height / 2) + $shell->page->top];
$call('press', 1, ...$position);
$call('release', 1, ...$position);
$check('clicks reach the page through the card offset', $node('count')->textContent() === '1');
$press(ord('t'), CONTROL);
array_map(static fn(string $character) => $press(ord($character)), str_split('about:phpromium'));
$press(Key::ENTER);
$check('internal pages borrow the shell fonts', WebFontRegistry::has(Typeface::TEXT_FAMILY) && WebFontRegistry::has(Typeface::ACCENT_FAMILY));
$check('the palette opens a new tab', count($shell->tabs->tabs) === 2 && $read('page')->url === 'about:phpromium');
$call('scrollTo', 20.0);
$scroll = $read('scroll');
$press(ord('1'), CONTROL);
$check('ordinary pages never see the shell fonts', !WebFontRegistry::has(Typeface::TEXT_FAMILY) && !WebFontRegistry::has(Typeface::ACCENT_FAMILY));
$check('switching loads the suspended tab again', str_ends_with($read('page')->url, 'interaction.html') && $shell->tabs->tabs[1]->snapshot !== null);
$press(ord('2'), CONTROL);
$check('the scroll position is restored', $read('page')->url === 'about:phpromium' && $read('scroll') === $scroll);
$press(ord('w'), CONTROL);
$check('closing returns to the other tab', count($shell->tabs->tabs) === 1 && str_ends_with($read('page')->url, 'interaction.html'));
$check('the composed window has the window size', count($shell->compose()) === 760 && strlen($shell->compose()[0]) === 4400);

$time = 10.0;
$shell = new Shell(1000, 700, false, new Motion(true, static function () use (&$time): float {
    return $time;
}));
$display = new RecordingDisplay();
$browser = new Browser(1000, 700, true, $shell);
$call = static fn(string $method, mixed ...$arguments) => (new ReflectionMethod($browser, $method))->invoke($browser, ...$arguments);
$read = static fn(string $property) => (new ReflectionProperty($browser, $property))->getValue($browser);
$press = static fn(int $symbol, int $modifiers = 0) => $call('pressKey', new Key($symbol, $modifiers));
$call('navigate', new Request('about:phpromium'));
$shell->attach($display);
(new ReflectionProperty($browser, 'isRunning'))->setValue($browser, true);
$call('paint');
$settle = static function () use ($shell, &$time): void {
    for ($end = $time + 1; $time < $end; $time += 1 / 60) {
        $shell->tick();
    }
};
$settle();
$isRight = true;
foreach (['light', 'dark', 'light', 'dark', 'light'] as $name) {
    $shell->pressKey(new Key(ord('D'), 5));
    $call('obeyShell');
    $settle();
    $canvas = $read('canvas');
    $sky = Sky::rows($canvas->width, $canvas->height, Theme::named(ColorScheme::current()));
    $isRight = $isRight && ColorScheme::current() !== $name && $canvas->rows[4] === $sky[4] && end($canvas->rows) === end($sky);
}
$check('every theme switch repaints the ground of the start page', $isRight);
$field = array_find($read('page')->document->descendants(), static fn($node) => $node->attribute('name') === 'q');
[$x, $y, $width, $height] = Phpromium\Layout\HitTester::bounds($read('page')->layout->items, $field);
$position = [(int) ($x + $width / 2) + $shell->page->left, (int) ($y + $height / 2) + $shell->page->top];
$call('press', 1, ...$position);
$call('release', 1, ...$position);
array_map(static fn(string $character) => $press(ord($character)), ['a', 'b', 'c']);
$shell->pressKey(new Key(ord('D'), 5));
$call('obeyShell');
$settle();
$check('typed text and focus survive a theme switch', FormControl::value($field) === 'abc' && $read('page')->focused === $field && $field->root() === $read('page')->document);
$page = $read('page');
(new ReflectionProperty($page, 'schemeTime'))->setValue($page, 0.6);
$shell->pressKey(new Key(ord('D'), 5));
$call('obeyShell');
$isLate = $read('needsRestyle') && $shell->isRevealing;
$settle();
$isRestyled = $call('restyleLate') && !$read('needsRestyle') && $page->expectedSchemeTime < 0.25;
$shell->pressKey(new Key(ord('D'), 5));
$call('obeyShell');
$check('only slow pages change after the circle', $isLate && $isRestyled && !$read('needsRestyle') && $shell->isRevealing);
$shell->tabs->active->favicon = ['w' => 1, 'h' => 1, 'rows' => ["\0\0\0\0"], 'alpha' => false, 'key' => 'old'];
new FaviconLoader()->request($shell->tabs->active, $page);
$check('the start page drops the icon of the site before', $shell->tabs->active->favicon === null);
$directory = sys_get_temp_dir() . '/phpromium-icons-' . getmypid();
$store = new IconStore($directory, StartSites::hosts());
$icon = ['w' => 2, 'h' => 2, 'rows' => ["\x10\x20\x30\xff\0\0\0\0", "\xff\0\xfe\x80\x01\x02\x03\x04"], 'alpha' => true, 'key' => 'first'];
$store->keep('github.com', $icon);
$store->keep('private.example', $icon);
$store->keep('lobste.rs', ['w' => 65] + $icon);
$loaded = new IconStore($directory, StartSites::hosts())->load();
$check('only small icons of the fixed shortcuts are kept', array_keys($loaded) === ['github.com'] && $loaded['github.com']['rows'] === $icon['rows']);
$check('a kept icon replaces the letter', substr_count(new StartSites(new Visits(), new FaviconLoader($store))->markup(), 'class=known') === 1);
file_put_contents("$directory/icons.json", '{"github.com":{"w":9,"h":9,"pixels":"AAAA"},"php.net":5,"lobste.rs":{"w":"1","h":1,"pixels":[]}}');
$check('damaged icons are ignored', $store->load() === []);
unlink("$directory/icons.json");
rmdir($directory);
exit($failures === 0 ? 0 : 1);
