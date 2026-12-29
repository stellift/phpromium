<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use RuntimeException;

final class FontFallback
{
    private const SCRIPTS = [
        'Han' => ['DroidSansFallback', 'DroidSansJapanese', 'wqy-', 'CJK'],
        'Hiragana' => ['DroidSansFallback', 'DroidSansJapanese', 'CJK'],
        'Katakana' => ['DroidSansFallback', 'DroidSansJapanese', 'CJK'],
        'Hangul' => ['DroidSansFallback', 'NanumGothic', 'CJK'],
        'Arabic' => ['DejaVuSans.', 'NotoSansArabic', 'NotoNaskhArabic', 'Vazirmatn'],
        'Hebrew' => ['DejaVuSans.', 'NotoSansHebrew', 'DroidSansHebrew'],
        'Devanagari' => ['NotoSansDevanagari', 'DroidSansDevanagari'],
        'Bengali' => ['NotoSansBengali'],
        'Gujarati' => ['NotoSansGujarati'],
        'Gurmukhi' => ['NotoSansGurmukhi'],
        'Kannada' => ['NotoSansKannada'],
        'Malayalam' => ['NotoSansMalayalam', 'MeeraNew'],
        'Oriya' => ['NotoSansOriya'],
        'Sinhala' => ['NotoSansSinhala'],
        'Tamil' => ['NotoSansTamil', 'DroidSansTamil'],
        'Telugu' => ['NotoSansTelugu'],
        'Thai' => ['NotoSansThai', 'DroidSansThai'],
        'Lao' => ['NotoSansLao'],
        'Khmer' => ['NotoSansKhmer'],
        'Myanmar' => ['NotoSansMyanmar', 'Padauk'],
        'Tibetan' => ['Jomolhari'],
        'Georgian' => ['NotoSansGeorgian', 'DroidSansGeorgian'],
        'Armenian' => ['NotoSansArmenian', 'DroidSansArmenian'],
        'Ethiopic' => ['NotoSansEthiopic', 'DroidSansEthiopic'],
        'Cherokee' => ['NotoSansCherokee'],
        'Syriac' => ['NotoSansSyriac'],
        'Thaana' => ['NotoSansThaana'],
    ];
    private const GENERAL = ['DejaVuSans.', 'NotoSans[', 'NotoSans-Regular', 'NotoSansSymbols2', 'NotoSansSymbols[', 'NotoSansSymbols-', 'NotoEmoji', 'Symbola', 'NotoSansMath', 'opens___', 'DroidSansFallback', 'CJK'];

    /** @var array<int,?OpenTypeFile> */
    private static array $byCodepoint = [];
    /** @var array<string,?OpenTypeFile> */
    private static array $files = [];

    public static function find(int $codepoint): ?OpenTypeFile
    {
        if (!array_key_exists($codepoint, self::$byCodepoint)) {
            self::$byCodepoint[$codepoint] = self::search($codepoint);
        }

        return self::$byCodepoint[$codepoint];
    }

    private static function search(int $codepoint): ?OpenTypeFile
    {
        foreach ([...self::scriptFonts($codepoint), ...self::GENERAL] as $prefix) {
            $file = self::load($prefix);
            if ($file !== null && $file->hasGlyph($codepoint)) {
                return $file;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function scriptFonts(int $codepoint): array
    {
        $character = html_entity_decode("&#$codepoint;", ENT_QUOTES | ENT_HTML5, 'UTF-8');
        foreach (self::SCRIPTS as $script => $fonts) {
            if (preg_match("/^\\p{{$script}}\$/u", $character)) {
                return $fonts;
            }
        }

        return [];
    }

    private static function load(string $prefix): ?OpenTypeFile
    {
        if (!array_key_exists($prefix, self::$files)) {
            $path = FontLibrary::findByNamePart($prefix);
            try {
                self::$files[$prefix] = $path === null ? null : new OpenTypeFile((string) file_get_contents($path));
            } catch (RuntimeException) {
                self::$files[$prefix] = null;
            }
        }

        return self::$files[$prefix];
    }
}
