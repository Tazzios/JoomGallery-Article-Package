<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Excerpt;

final class ExcerptTest extends TestCase
{
    public function testShortTextsAreKept(): void
    {
        $this->assertSame(['<p>a</p>', '<p>b</p>'], Excerpt::around('<p>a</p>', '<p>b</p>'));
    }

    public function testLongTextsAreCutAroundTheChange(): void
    {
        $before = str_repeat('x', 500) . 'OLD' . str_repeat('y', 500);
        $after  = str_repeat('x', 500) . 'NEW' . str_repeat('y', 500);

        [$b, $a] = Excerpt::around($before, $after, 120);

        $this->assertStringContainsString('OLD', $b);
        $this->assertStringContainsString('NEW', $a);
        $this->assertLessThanOrEqual(124, mb_strlen($b));
        $this->assertStringStartsWith('…', $b);
        $this->assertStringEndsWith('…', $a);
    }

    public function testMultiByteCharactersAreNotCutInTwo(): void
    {
        $before = str_repeat('é', 300) . 'a';
        $after  = str_repeat('é', 300) . 'b';

        [$b] = Excerpt::around($before, $after, 31);

        $this->assertTrue(mb_check_encoding($b, 'UTF-8'));
    }

    public function testChangedKeepsOnlyWhatDiffers(): void
    {
        $this->assertSame(['old', 'new'], Excerpt::changed('aaa old bbb', 'aaa new bbb'));
        $this->assertSame(['ab', 'axb'], Excerpt::changed('ab', 'axb'), 'whole words');
        $this->assertSame(['index.php?a=1', 'images/x.jpg'], Excerpt::changed('<img src="index.php?a=1">', '<img src="images/x.jpg">'), 'the shared i is not cut off');
        $this->assertSame(['é', 'è'], Excerpt::changed('a é b', 'a è b'));
        $this->assertSame(['', ''], Excerpt::changed('same', 'same'));
    }
}
