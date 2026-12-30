<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\JoomGalleryTasks\Tests\Support\FakeContentSource;
use Tazzios\JoomGalleryTasks\Tests\Support\Gallery;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column;
use Tazzios\Plugin\Task\JoomGalleryTasks\Task\ConvertLinksTask;

final class ConvertLinksTaskTest extends TestCase
{
    private const PATH = '<img src="images/joomgallery/details/categorie1/cats-2_2_20261209.jpg">';
    private const URL  = '<img src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;type=detail&amp;id=1">';

    private function options(array $override = []): array
    {
        return $override + ['scope' => 'articles', 'extra_columns' => [], 'exclude_tables' => [], 'transformation' => 'path2id', 'target' => 'url', 'dry_run' => true];
    }

    public function testDryRunCountsAndWritesNothing(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => self::PATH, '2' => '<p>no image</p>']]);

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options());

        $this->assertSame(1, $result['changed_rows']);
        $this->assertSame(1, $result['links']);
        $sample = $result['per_column']['#__content.introtext']['samples'][0];
        $this->assertSame('1', $sample['key']);
        $this->assertStringContainsString('images/joomgallery/details', $sample['before']);
        $this->assertStringContainsString('id=1', $sample['after']);
        $this->assertSame(1, $result['changed_columns']);
        $this->assertSame(0, $source->writes);
        $this->assertSame(self::PATH, $source->data['#__content.introtext']['1']);
    }

    public function testJoomGallery3OptionsWithoutAnEquivalentAreReported(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => '{joomplu:1 type=thumb|adjust=1}', '2' => '{joomplu:1}']]);

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['transformation' => 'jg3tojg4', 'report_max' => 100]));

        $this->assertSame(2, $result['changed_rows']);
        $this->assertSame(1, $result['jg3_unsupported']);
        $reasons = array_column($result['report']['rows'] ?? [], 'reason');
        $this->assertContains('jg3_option_unsupported', $reasons);
    }

    public function testRealRunChangesTheText(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => self::PATH]]);

        (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['dry_run' => false]));

        $this->assertSame(self::URL, $source->data['#__content.introtext']['1']);
    }

    public function testOtherDirection(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => self::URL]]);

        (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['dry_run' => false, 'transformation' => 'id2path']));

        $this->assertSame(self::PATH, $source->data['#__content.introtext']['1']);
    }

    public function testColumnsThatCannotBeChangedAreSkipped(): void
    {
        $source = new FakeContentSource(
            ['#__content.images' => ['1' => self::PATH], '#__other.text' => ['1' => self::PATH]],
            [new Column('#__content', 'images', ['id'], true), new Column('#__other', 'text', [])]
        );

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['dry_run' => false]));

        $this->assertSame(0, $source->writes);
        $this->assertSame(['#__content.images', '#__other.text'], $result['skipped']);
    }

    public function testAnImageFieldIsLeftAloneAndAFreeTextBecomesATag(): void
    {
        $json = json_encode(['image_intro' => 'images/joomgallery/details/categorie1/cats-2_2_20261209.jpg']);

        $source = new FakeContentSource(
            ['#__content.introtext' => ['1' => self::PATH], '#__content.images' => ['1' => $json]],
            [new Column('#__content', 'introtext', ['id'], false, false, Column::KIND_HTML), new Column('#__content', 'images', ['id'], false, false, Column::KIND_JSON)]
        );

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['dry_run' => false, 'target' => 'auto', 'report_max' => 50]));

        $this->assertSame('{joomgallery:1 type=detail}', $source->data['#__content.introtext']['1']);
        $this->assertSame(
            'index.php?option=com_joomgallery&view=image&format=raw&id=1&type=detail',
            json_decode($source->data['#__content.images']['1'], true)['image_intro']
        );
        $this->assertSame(2, $result['changed_rows']);
    }

    public function testTheFreeTextChoiceDoesNotChangeAnImageField(): void
    {
        $json   = json_encode(['image_intro' => 'images/joomgallery/details/categorie1/cats-2_2_20261209.jpg']);
        $source = new FakeContentSource(
            ['#__content.images' => ['1' => $json]],
            [new Column('#__content', 'images', ['id'], false, false, Column::KIND_JSON)]
        );

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['dry_run' => false, 'target' => 'tag']));

        $this->assertSame(1, $source->writes, 'an image field is always converted, also when the free text choice is tag');
        $this->assertSame(0, $result['skipped_tag']);
        $this->assertSame(1, $result['changed_rows']);
    }

    public function testDryRunReportsPerColumnWithAtMostFiveExamples(): void
    {
        $rows = [];

        for ($i = 1; $i <= 8; $i++) {
            $rows[(string) $i] = '<p>' . str_repeat('word ', 40) . self::PATH . '</p>';
        }

        $source = new FakeContentSource(['#__content.introtext' => $rows, '#__content.fulltext' => ['1' => '<p>none</p>']]);

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['target' => 'url']));

        $column = $result['per_column']['#__content.introtext'];

        $this->assertSame(8, $column['rows']);
        $this->assertSame(8, $column['changed']);
        $this->assertCount(5, $column['samples']);
        $this->assertLessThan(160, mb_strlen($column['samples'][0]['before']));
        $this->assertSame(8, $result['changed_rows']);
        $this->assertSame(1, $result['changed_columns']);
        $this->assertSame(0, $source->writes);
        $this->assertSame($rows['1'], $source->data['#__content.introtext']['1']);
    }

    public function testTheReportWithTheUndoSqlIsHandedOverBeforeAnythingIsWritten(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => self::PATH]]);
        $seen   = null;

        (new ConvertLinksTask($source, Gallery::store()))->run(
            $this->options(['dry_run' => false, 'db_prefix' => 'f1la_', 'report_max' => 0]),
            function (array $result) use ($source, &$seen): void {
                $seen = ['writes' => $source->writes, 'rows' => $result['report']['rows']];
            }
        );

        $this->assertSame(0, $seen['writes'], 'nothing was written yet');
        $this->assertCount(1, $seen['rows'], 'a run that writes lists every change, whatever the maximum');
        $this->assertSame("UPDATE `f1la_content` SET `introtext` = '" . self::PATH . "' WHERE `id` = '1';", $seen['rows'][0]['undo_sql']);
        $this->assertSame(1, $source->writes);
    }

    public function testWhenTheCallbackFailsNothingIsWritten(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => self::PATH, '2' => self::PATH]]);

        try {
            (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['dry_run' => false]), function (): void {
                throw new \RuntimeException('disk full');
            });
            $this->fail('expected the exception');
        }
        catch (\RuntimeException $e) {
            $this->assertSame('disk full', $e->getMessage());
        }

        $this->assertSame(0, $source->writes);
        $this->assertSame(self::PATH, $source->data['#__content.introtext']['1']);
    }

    public function testTheCallbackIsNotCalledForAReportOnlyRun(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => self::PATH]]);
        $called = false;

        (new ConvertLinksTask($source, Gallery::store()))->run($this->options(), function () use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
        $this->assertSame(0, $source->writes);
    }

    public function testTheUndoSqlOfAnImageFieldHasTheWholeOldValue(): void
    {
        $json   = json_encode(['image_intro' => self::PATH . '#joomlaImage://local-images/x.jpg?width=1&height=2', 'image_intro_alt' => "it's"]);
        $source = new FakeContentSource(['#__content.images' => ['1' => $json]], [new Column('#__content', 'images', ['id'], false, false, Column::KIND_JSON)]);

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['db_prefix' => 'f1la_', 'report_max' => 10]));

        $undo = $result['report']['rows'][0]['undo_sql'];
        $this->assertStringStartsWith('UPDATE `f1la_content` SET `images` = \'', $undo);
        $this->assertStringContainsString("it\\'s", $undo, 'quotes are escaped');
        $this->assertStringContainsString('joomlaImage:\\\\/\\\\/local-images\\\\/x.jpg?width=1&height=2', $undo, 'the old suffix is in the undo');
        $this->assertStringEndsWith("' WHERE `id` = '1';", $undo);
    }

    public function testTheUndoSqlOfATableWithoutAUniqueKeyFindsTheRowByTheNewValue(): void
    {
        $column = new Column('#__fields_values', 'value', ['field_id', 'item_id'], false, true, Column::KIND_AUTO);
        $old    = self::PATH;
        $source = new FakeContentSource(['#__fields_values.value' => ['3|9|' . md5($old) => $old]], [$column]);

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['db_prefix' => 'f1la_', 'report_max' => 10]));

        $row = $result['report']['rows'][0];
        $this->assertStringContainsString("WHERE `field_id` = '3' AND `item_id` = '9' AND MD5(`value`) = '" . md5($old) . "';", $row['sql']);
        $this->assertStringContainsString("SET `value` = '" . $old . "' WHERE `field_id` = '3' AND `item_id` = '9' AND MD5(`value`) = '" . md5(self::URL) . "';", $row['undo_sql']);
    }

    public function testIdToPathReportsCategoryTagsAndChangesImageTags(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => '{joomgallery:1} {joomgallerycat:3}', '2' => '{joomgallerycat:3 subcats=1}']]);

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['transformation' => 'id2path', 'report_max' => 10]));

        $this->assertSame(1, $result['changed_rows']);
        $this->assertSame(2, $result['category_tags']);
        $reasons = array_column($result['report']['rows'], 'reason', 'key');
        $this->assertSame('category_tag', $reasons['2']);
        $actions = array_column($result['report']['rows'], 'action');
        $this->assertContains('would_change', $actions);
        $this->assertContains('skipped', $actions);
    }

    public function testBeforeAndAfterInTheReportAreWholeValuesWithoutJsonEscaping(): void
    {
        $json   = json_encode(['image_intro' => 'images/joomgallery/details/categorie1/cats-2_2_20261209.jpg', 'image_intro_alt' => 'x']);
        $source = new FakeContentSource(['#__content.images' => ['1' => $json]], [new Column('#__content', 'images', ['id'], false, false, Column::KIND_JSON)]);

        $result = (new ConvertLinksTask($source, Gallery::store()))->run($this->options(['report_max' => 10]));

        $row = $result['report']['rows'][0];
        $this->assertStringStartsWith('images/joomgallery/details/', $row['before'], 'not cut in a word, no JSON escaping');
        $this->assertStringContainsString('cats-2_2_20261209.jpg', $row['before']);
        $this->assertStringStartsWith('index.php?option=com_joomgallery', $row['after']);
        $this->assertStringContainsString('\\/', $row['undo_sql'], 'the SQL keeps the real value');
    }
}
