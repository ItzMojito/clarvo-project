<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class CopyHasNoEmDashTest extends TestCase
{
    public function test_user_facing_code_and_views_contain_no_em_dash(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];

        foreach (['app', 'resources/views'] as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir));
            foreach ($files as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                foreach (file($file->getPathname()) as $n => $line) {
                    if (str_contains($line, "\u{2014}")) {
                        $hits[] = str_replace($root.DIRECTORY_SEPARATOR, '', $file->getPathname()).':'.($n + 1);
                    }
                }
            }
        }

        $this->assertSame([], $hits, 'Em dash in user-facing copy: '.implode(', ', $hits));
    }
}
