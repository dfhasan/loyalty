<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The UI must mirror in Arabic: layout classes use logical utilities (ms-/me-/ps-/pe-/start-/end-/text-start),
 * never physical ones.
 */
class RtlUtilitiesTest extends TestCase
{
    public function test_no_physical_direction_utilities_in_frontend(): void
    {
        $pattern = '/(?<![\w-])-?(?:ml|mr|pl|pr|left|right|rounded-l|rounded-r|border-l|border-r)-(?:\d|\[|px|auto|full)|(?<![\w-])text-(?:left|right)(?![\w-])/';
        $offenders = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../../resources/js'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'vue') {
                continue;
            }
            foreach (file($file->getPathname()) as $i => $line) {
                if (preg_match($pattern, $line, $m)) {
                    $offenders[] = basename($file->getPathname()).':'.($i + 1).' '.$m[0];
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
