<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\LegacyParams;

/**
 * Tasks saved by an earlier version keep working: old and new params give the options of today.
 */
final class LegacyParamsTest extends TestCase
{
    private static function params(array $values): object
    {
        return (object) $values;
    }

    public function testANewTaskWritesNothingAndHasOnlyTheChosenColumns(): void
    {
        $o = LegacyParams::options(self::params([]));

        $this->assertTrue($o['dry_run']);
        $this->assertSame('selected', $o['scope']);
        $this->assertSame([], $o['extra_columns']);
        $this->assertTrue($o['report']);
    }

    public function testTheWriteSwitchDecides(): void
    {
        $this->assertFalse(LegacyParams::options(self::params(['write' => '1']))['dry_run']);
        $this->assertTrue(LegacyParams::options(self::params(['write' => '0']))['dry_run']);
    }

    public function testTheOldDryRunSwitchKeepsWhatItHad(): void
    {
        $this->assertFalse(LegacyParams::options(self::params(['dry_run' => '0']))['dry_run'], 'dry run off = write');
        $this->assertTrue(LegacyParams::options(self::params(['dry_run' => '1']))['dry_run'], 'dry run on = do not write');
        $this->assertFalse(LegacyParams::options(self::params(['dry_run' => '1', 'write' => '1']))['dry_run'], 'the new switch wins');
    }

    public function testARunThatWritesAlwaysSavesItsReport(): void
    {
        $this->assertTrue(LegacyParams::options(self::params(['write' => '1', 'report' => '0']))['report']);
        $this->assertFalse(LegacyParams::options(self::params(['write' => '0', 'report' => '0']))['report']);
    }

    #[DataProvider('scopes')]
    public function testAnOldScopeStaysWhenThereIsNoListOfColumns(string $scope, string $expected): void
    {
        $this->assertSame($expected, LegacyParams::options(self::params(['scope' => $scope]))['scope']);
    }

    public static function scopes(): array
    {
        return [
            'articles'       => ['articles', 'articles'],
            'content_fields' => ['content_fields', 'content_fields'],
            'database'       => ['database', 'database'],
            'unknown'        => ['something', 'selected'],
            'selected'       => ['selected', 'selected'],
        ];
    }

    public function testTheListOfColumnsWinsOverAnOldScope(): void
    {
        $o = LegacyParams::options(self::params(['scope' => 'database', 'columns' => ['#__content.introtext', ' '], 'extra_columns' => "#__x.y\n\n#__z.w"]));

        $this->assertSame('selected', $o['scope']);
        $this->assertSame(['#__content.introtext', '#__x.y', '#__z.w'], $o['extra_columns']);
    }

    public function testLimitsAreKeptInRange(): void
    {
        $o = LegacyParams::options(self::params(['report_max' => '-4', 'report_keep' => '0', 'min_age' => '-1', 'categories' => ['3', '0', 'x', '5'], 'subcats' => '1', 'exclude_tables' => "#__a\n#__b"]));

        $this->assertSame(0, $o['report_max']);
        $this->assertSame(1, $o['report_keep']);
        $this->assertSame(0, $o['min_age']);
        $this->assertSame([3, 5], $o['categories']);
        $this->assertTrue($o['subcats']);
        $this->assertSame(['#__a', '#__b'], $o['exclude_tables']);
    }

    public function testTheOldDirectionIsTheTransformation(): void
    {
        $this->assertSame('id2path', LegacyParams::convertLinks(self::params(['direction' => 'id2path']))['transformation']);
        $this->assertSame('path2id', LegacyParams::convertLinks(self::params(['direction' => 'path2id']))['transformation']);
        $this->assertSame('path2id', LegacyParams::convertLinks(self::params(['direction' => 'migrate3']))['transformation'], 'a removed value falls back to the default');
        $this->assertSame('jg3tojg4', LegacyParams::convertLinks(self::params(['transformation' => 'jg3tojg4', 'direction' => 'id2path']))['transformation'], 'the new field wins');
        $this->assertSame('path2id', LegacyParams::convertLinks(self::params([]))['transformation']);
    }

    #[DataProvider('targets')]
    public function testTheTargetOfFreeText(?string $saved, string $expected): void
    {
        $params = $saved === null ? self::params([]) : self::params(['target' => $saved]);

        $this->assertSame($expected, LegacyParams::convertLinks($params)['target']);
    }

    public static function targets(): array
    {
        return [
            'not set'  => [null, 'tag'],
            'auto'     => ['auto', 'tag'],
            'tag'      => ['tag', 'tag'],
            'url'      => ['url', 'url'],
            'nonsense' => ['xyz', 'tag'],
        ];
    }

    public function testLinkSettingsFallBackToTheDefaults(): void
    {
        $old = LegacyParams::convertLinks(self::params([]));
        $this->assertSame('keep', $old['links']);
        $this->assertSame('page', $old['image_links']);

        $new = LegacyParams::convertLinks(self::params(['links' => 'direct', 'image_links' => 'file']));
        $this->assertSame('direct', $new['links']);
        $this->assertSame('file', $new['image_links']);

        $odd = LegacyParams::convertLinks(self::params(['links' => 'x', 'image_links' => 'y']));
        $this->assertSame('keep', $odd['links']);
        $this->assertSame('page', $odd['image_links']);
    }
}
