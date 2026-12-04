<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TranslationParityTest extends TestCase
{
    public function test_en_and_ar_have_identical_keys(): void
    {
        $en = json_decode(file_get_contents(__DIR__.'/../../lang/en.json'), true, flags: JSON_THROW_ON_ERROR);
        $ar = json_decode(file_get_contents(__DIR__.'/../../lang/ar.json'), true, flags: JSON_THROW_ON_ERROR);

        $missingInAr = array_diff(array_keys($en), array_keys($ar));
        $missingInEn = array_diff(array_keys($ar), array_keys($en));

        $this->assertSame([], array_values($missingInAr), 'Keys missing in ar.json');
        $this->assertSame([], array_values($missingInEn), 'Keys missing in en.json');
    }

    public function test_every_key_used_in_vue_exists(): void
    {
        $en = json_decode(file_get_contents(__DIR__.'/../../lang/en.json'), true);
        $missing = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../../resources/js'));
        foreach ($files as $file) {
            if (! in_array($file->getExtension(), ['vue', 'js'], true)) {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            // $t('...'), trans('...'), wTrans('...'), transChoice('...') with single or double quotes (escaped quotes allowed).
            preg_match_all("/(?:\\\$t|\\btrans|\\bwTrans|\\btransChoice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $single);
            preg_match_all('/(?:\$t|\btrans|\bwTrans|\btransChoice)\(\s*"((?:[^"\\\\]|\\\\.)*)"/', $source, $double);
            foreach (array_merge($single[1], $double[1]) as $key) {
                $key = stripslashes($key);
                if (! array_key_exists($key, $en)) {
                    $missing[] = $key.'  ('.basename($file->getPathname()).')';
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Translation keys used in Vue but missing in lang/en.json');
    }

    public function test_no_empty_translations(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $strings = json_decode(file_get_contents(__DIR__."/../../lang/{$locale}.json"), true);
            foreach ($strings as $key => $value) {
                $this->assertNotSame('', trim((string) $value), "Empty {$locale} translation for [{$key}]");
            }
        }
    }
}
