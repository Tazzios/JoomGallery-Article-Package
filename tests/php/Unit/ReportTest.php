<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\JoomGalleryTasks\Tests\Support\FakeContentSource;
use Tazzios\JoomGalleryTasks\Tests\Support\Gallery;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\DiffMark;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\ReportRenderer;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\ReportStore;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\SqlBuilder;
use Tazzios\Plugin\Task\JoomGalleryTasks\Task\ConvertLinksTask;
use Tazzios\Plugin\Task\JoomGalleryTasks\Task\UnpublishUnusedTask;

final class ReportTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/jgt-report-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
            is_file($f) && unlink($f);
        }

        is_dir($this->dir) && rmdir($this->dir);
    }

    public function testDiffMarksOnlyTheChange(): void
    {
        [$b, $a] = DiffMark::mark('<p>see <img src="a.jpg"> here</p>', '<p>see {joomgallery:1} here</p>', 5);

        $this->assertStringContainsString('<del>', $b);
        $this->assertStringContainsString('<ins>{joomgallery:1}</ins>', $a);
        $this->assertStringContainsString('see ', $b);
    }

    public function testDiffEscapesHtml(): void
    {
        [$b] = DiffMark::mark('<script>alert(1)</script>', '<b>x</b>');

        $this->assertStringNotContainsString('<script>', $b);
        $this->assertStringContainsString('&lt;', $b);
    }

    public function testCsvHasBomQuotesAndIsSafeForSpreadsheets(): void
    {
        $csv = ReportRenderer::csv([['a' => 'x "q"; y', 'b' => '=1+1']], ['a' => 'A', 'b' => 'B']);

        $this->assertStringStartsWith("\xEF\xBB\xBF\"A\";\"B\"\r\n", $csv);
        $this->assertStringContainsString('"x ""q""; y";"\'=1+1"', $csv);
    }

    public function testSummaryHasTotalsATableExamplesAndTheLinkToTheCsv(): void
    {
        $html = ReportRenderer::summary(
            'T <b>',
            ['Mode' => 'x <b>', 'A sentence'],
            ['Rows' => 3],
            [['title' => 'Per column', 'headings' => ['Column', 'Rows'], 'rows' => [['#__content.introtext', 2]]], ['title' => 'Empty', 'headings' => ['A'], 'rows' => []]],
            ['#__content.introtext' => [['key' => '1', 'before' => 'a old b', 'after' => 'a new b']]],
            'Download'
        );

        $this->assertStringContainsString('T &lt;b&gt;', $html);
        $this->assertStringContainsString('<tr><th>Mode</th><td>x &lt;b&gt;</td></tr>', $html, 'one setting per line');
        $this->assertStringContainsString('<p>A sentence</p>', $html);
        $this->assertStringContainsString('<th>Rows</th><td>3</td>', $html);
        $this->assertStringContainsString('<td>#__content.introtext</td><td>2</td>', $html);
        $this->assertStringNotContainsString('Empty', $html, 'a table without rows is left out');
        $this->assertStringContainsString('<del>old</del>', $html);
        $this->assertStringContainsString('<ins>new</ins>', $html);
        $this->assertStringContainsString('href="' . ReportRenderer::CSV_PLACEHOLDER . '">Download</a>', $html);
    }

    public function testACellCanBeALinkThatOpensInANewTabAndIsEscaped(): void
    {
        $html = ReportRenderer::summary('T', [], [], [[
            'title'    => 'Unused',
            'headings' => ['Image', 'Title'],
            'rows'     => [[['text' => '7', 'href' => 'https://example.com/administrator/index.php?option=com_joomgallery&task=image.edit&id=7"><script>'], 'a <b>']],
        ]], [], 'CSV');

        $this->assertStringContainsString('<td><a href="https://example.com/administrator/index.php?option=com_joomgallery&amp;task=image.edit&amp;id=7&quot;&gt;&lt;script&gt;" target="_blank" rel="noopener">7</a></td>', $html);
        $this->assertStringContainsString('<td>a &lt;b&gt;</td>', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function testVerifyAcceptsAGoodReportAndRejectsABadOne(): void
    {
        $store = new ReportStore($this->dir);
        $csv   = ReportRenderer::csv([['a' => "x\ny"], ['a' => 'z']], ['a' => 'A']);
        $name  = $store->save('convertlinks', $csv, 'h', 5, 1700000000);

        $store->verify($name, 2);
        $this->addToAssertionCount(1);

        $this->expectException(\RuntimeException::class);
        $store->verify($name, 3);
    }

    public function testVerifyRejectsAnEmptyOrMissingCsv(): void
    {
        $store = new ReportStore($this->dir);
        $name  = $store->save('convertlinks', '', 'h', 5, 1700000000);

        $this->expectException(\RuntimeException::class);
        $store->verify($name, 0);
    }
    public function testStoreKeepsTheLastReportsAndProtectsTheFolder(): void
    {
        $store = new ReportStore($this->dir);

        foreach ([1, 2, 3, 4] as $i) {
            $store->save('convertlinks', 'csv' . $i, 'html' . $i, 2, 1700000000 + $i * 60);
        }

        $store->save('unpublishunused', 'c', 'h', 2, 1700000000);

        $this->assertCount(2, $store->list('convertlinks'));
        $this->assertCount(1, $store->list('unpublishunused'));
        $this->assertSame('html4', $store->read($store->list('convertlinks')[0] . '.html'));
        $this->assertFileExists($this->dir . '/.htaccess');
        $this->assertFileExists($this->dir . '/web.config');
        $this->assertFileExists($this->dir . '/index.html');
        $this->assertFileDoesNotExist($this->dir . '/convertlinks-20231114-221320.csv', 'oldest removed');
    }

    public function testStoreReadsOnlyReportNames(): void
    {
        $store = new ReportStore($this->dir);
        $name = $store->save('convertlinks', 'c', 'h', 5, 1700000000, 'abcdef0123456789');

        foreach (['../configuration.php', '..\\x.csv', '.htaccess', 'index.html', 'convertlinks-1.csv', 'convertlinks-20231114-221320.php', '/etc/passwd', "convertlinks-20231114-221320.csv\0.php"] as $bad) {
            $this->assertNull($store->read($bad), $bad);
        }

        $this->assertSame('convertlinks-20231114-221320-abcdef0123456789', $name);
        $this->assertSame('c', $store->read($name . '.csv'));
        $this->assertNull($store->read('convertlinks-20231114-221320-ABCDEF0123456789.csv'), 'token is hex');
    }

    public function testConvertReportListsEveryChangeAndCountsBeyondTheMaximum(): void
    {
        $rows = [];

        for ($i = 1; $i <= 6; $i++) {
            $rows[(string) $i] = '<img src="images/joomgallery/details/categorie1/cats-2_2_20261209.jpg">';
        }

        $source = new FakeContentSource(['#__content.introtext' => $rows]);
        $result = (new ConvertLinksTask($source, Gallery::store()))->run([
            'scope' => 'selected', 'extra_columns' => [], 'exclude_tables' => [], 'transformation' => 'path2id', 'target' => 'tag',
            'dry_run' => true, 'report_max' => 4,
        ]);

        $this->assertSame(6, $result['report']['total']);
        $this->assertCount(4, $result['report']['rows']);
        $this->assertSame('would_change', $result['report']['rows'][0]['action']);
        $this->assertSame('{joomgallery:1 type=detail}', $result['report']['rows'][0]['after']);
        $this->assertStringContainsString($result['report']['rows'][0]['before'], $rows['1'], 'only the part that changed is in the report');
        $this->assertLessThanOrEqual(\strlen($rows['1']), \strlen($result['report']['rows'][0]['before']));
        $this->assertSame(0, $source->writes);
    }

    public function testReportShowsSkippedTags(): void
    {
        // A tag in a field that holds a path cannot be turned into a path
        $source = new FakeContentSource(
            ['#__content.images' => ['1' => '{joomgallery:1}']],
            [new \Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column('#__content', 'images', ['id'], false, false, 'path')]
        );

        $result = (new ConvertLinksTask($source, Gallery::store()))->run([
            'scope' => 'selected', 'extra_columns' => [], 'exclude_tables' => [], 'transformation' => 'id2path', 'target' => 'tag',
            'dry_run' => false, 'report_max' => 10,
        ]);

        $this->assertSame('skipped', $result['report']['rows'][0]['action']);
        $this->assertSame('tag_not_supported', $result['report']['rows'][0]['reason']);
    }
    public function testUnusedReportListsAllImagesWithStatusAndPlaces(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['9' => '{joomgallery:1}']]);

        $result = (new UnpublishUnusedTask($source, Gallery::store()))->run([
            'scope' => 'selected', 'extra_columns' => [], 'exclude_tables' => [], 'dry_run' => true, 'report_max' => 100,
        ]);

        $rows = array_column($result['report']['rows'], null, 'image_id');

        $this->assertCount(5, $rows);
        $this->assertSame(['used', 'kept', '#__content.introtext#9'], [$rows['1']['status'], $rows['1']['action'], $rows['1']['found']]);
        $this->assertSame(['unused', 'would_unpublish'], [$rows['2']['status'], $rows['2']['action']]);
        $this->assertSame(['unpublished', 'kept'], [$rows['4']['status'], $rows['4']['action']]);
    }

    public function testReportIsOnlyOpenedForSuperUsersWithAToken(): void
    {
        $code = file_get_contents(__DIR__ . '/../../../src/plg_task_joomgallerytasks/src/Extension/JoomGalleryTasks.php');

        $this->assertStringContainsString("authorise('core.admin')", $code);
        $this->assertStringContainsString("Session::checkToken('get')", $code);
        $this->assertStringContainsString("'onAjaxJoomgallerytasks' => 'onAjax'", $code);
        $this->assertStringContainsString('basename(', $code);
        $this->assertLessThan(strpos($code, 'ReportStore(self::reportDir()))->read'), strpos($code, "checkToken('get')"));
    }

    public function testSqlLiteralsAreEscaped(): void
    {
        $this->assertSame('\'it\\\'s a \\\\ "x" \\n\'', SqlBuilder::literal("it's a \\ \"x\" \n"));
        $this->assertSame("'a\\\\b'", SqlBuilder::literal('a\\b'));
        $this->assertSame('`a``b`', SqlBuilder::name('a`b'));
    }

    public function testUpdateStatementWithPrefixAndKeys(): void
    {
        $this->assertSame(
            "UPDATE `f1la_content` SET `introtext` = '<p>x\\'y</p>' WHERE `id` = '26';",
            SqlBuilder::update('#__content', 'f1la_', 'introtext', "<p>x'y</p>", ['id'], ['26'])
        );
        $this->assertSame(
            "UPDATE `f1la_fields_values` SET `value` = 'n' WHERE `field_id` = '3' AND `item_id` = '9' AND MD5(`value`) = 'abc';",
            SqlBuilder::update('#__fields_values', 'f1la_', 'value', 'n', ['field_id', 'item_id'], ['3', '9'], 'abc')
        );
    }

    public function testConvertRowsHaveTheSqlOfTheUpdate(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['26' => "<img src=\"images/joomgallery/details/categorie1/cats-2_2_20261209.jpg\"> it's"]]);

        $result = (new ConvertLinksTask($source, Gallery::store()))->run([
            'scope' => 'selected', 'extra_columns' => [], 'exclude_tables' => [], 'transformation' => 'path2id', 'target' => 'tag',
            'dry_run' => true, 'report_max' => 10, 'db_prefix' => 'f1la_',
        ]);

        $this->assertSame("UPDATE `f1la_content` SET `introtext` = '{joomgallery:1 type=detail} it\\'s' WHERE `id` = '26';", $result['report']['rows'][0]['sql']);
    }

    public function testUnusedRowsHaveCategoryAndSqlOnlyWhenUnpublishing(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['9' => '{joomgallery:1}']]);

        $result = (new UnpublishUnusedTask($source, Gallery::store()))->run([
            'scope' => 'selected', 'extra_columns' => [], 'exclude_tables' => [], 'dry_run' => true, 'report_max' => 100, 'db_prefix' => 'f1la_',
        ]);

        $rows = array_column($result['report']['rows'], null, 'image_id');

        $this->assertSame('categorie1 (3)', $rows['1']['category']);
        $this->assertSame('categorie1/sub (5)', $rows['3']['category']);
        $this->assertSame('', $rows['1']['sql']);
        $this->assertSame('UPDATE `f1la_joomgallery` SET `published` = 0 WHERE `id` = 2;', $rows['2']['sql']);
        $this->assertSame('', $rows['4']['sql'], 'already unpublished');
    }

    public function testNamesCarryARandomTokenAndOlderNamesStillWork(): void
    {
        $store = new ReportStore($this->dir);

        $a = $store->save('convertlinks', 'c', 'h', 5, 1700000000);
        $b = $store->save('convertlinks', 'c', 'h', 5, 1700000000);

        $this->assertMatchesRegularExpression('~^convertlinks-20231114-221320-[a-f0-9]{16}$~', $a);
        $this->assertNotSame($a, $b, 'not predictable from task and time');

        file_put_contents($this->dir . '/convertlinks-20200101-000000.csv', 'old');
        $this->assertSame('old', $store->read('convertlinks-20200101-000000.csv'));
    }

    public function testFilesAreNotReadableByOthers(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('No unix permissions on Windows.');
        }

        $store = new ReportStore($this->dir);
        $name  = $store->save('convertlinks', 'c', 'h', 5, 1700000000);

        $this->assertSame('0640', substr(\sprintf('%o', fileperms($this->dir . '/' . $name . '.csv')), -4));
        $this->assertSame('0750', substr(\sprintf('%o', fileperms($this->dir)), -4));
    }

    public function testAFolderThatIsNotWritableGivesAClearError(): void
    {
        $file = sys_get_temp_dir() . '/jgt-notadir-' . bin2hex(random_bytes(4));
        file_put_contents($file, 'x');

        try {
            (new ReportStore($file . '/sub'))->save('convertlinks', 'c', 'h', 5, 1700000000);
            $this->fail('expected an exception');
        }
        catch (\RuntimeException $e) {
            $this->assertStringContainsString('report folder', $e->getMessage());
            $this->assertStringContainsString($file, $e->getMessage());
        }
        finally {
            unlink($file);
        }
    }

    public function testAnExistingFolderGetsTheProtectionFilesToo(): void
    {
        mkdir($this->dir, 0750, true);
        file_put_contents($this->dir . '/.htaccess', 'own');

        (new ReportStore($this->dir))->save('convertlinks', 'c', 'h', 5, 1700000000);

        $this->assertSame('own', file_get_contents($this->dir . '/.htaccess'), 'an existing file is not overwritten');
        $this->assertFileExists($this->dir . '/web.config');
    }

    public function testReportPathMustBeAbsoluteWithoutDotDot(): void
    {
        foreach (['/home/a/reports', 'C:\\reports', 'C:/reports'] as $ok) {
            $this->assertTrue(ReportStore::isAbsolutePath($ok), $ok);
        }

        foreach (['', 'reports', '../reports', '/home/../etc', 'relative/path'] as $bad) {
            $this->assertFalse(ReportStore::isAbsolutePath($bad), $bad);
        }
    }

    public function testTheSettingsOfARunAreKeptNextToTheReport(): void
    {
        $store = new ReportStore($this->dir);
        $name  = $store->save('convertlinks', 'c', 'h', 5, 1700000000, '', ['transformation' => 'path2id', 'target' => 'auto', 'dry_run' => true]);

        $this->assertSame(['transformation' => 'path2id', 'target' => 'auto', 'dry_run' => true], $store->meta($name));
        $this->assertSame([], $store->meta('convertlinks-20200101-000000'), 'a report without settings');
        $this->assertSame([], $store->meta('../configuration'), 'only report names');
        $this->assertNull($store->read($name . '.json'), 'the settings file is not handed out');
    }

    public function testPruningRemovesTheSettingsFileToo(): void
    {
        $store = new ReportStore($this->dir);

        foreach ([1700000000, 1700000100, 1700000200] as $time) {
            $store->save('convertlinks', 'c', 'h', 2, $time, '', ['dry_run' => true]);
        }

        $this->assertCount(2, glob($this->dir . '/convertlinks-*.json'));
    }
}
