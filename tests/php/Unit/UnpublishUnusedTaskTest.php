<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\JoomGalleryTasks\Tests\Support\FakeContentSource;
use Tazzios\JoomGalleryTasks\Tests\Support\Gallery;
use Tazzios\Plugin\Task\JoomGalleryTasks\Task\UnpublishUnusedTask;

final class UnpublishUnusedTaskTest extends TestCase
{
    private function options(array $override = []): array
    {
        return $override + ['scope' => 'articles', 'extra_columns' => [], 'exclude_tables' => [], 'dry_run' => true];
    }

    private function source(): FakeContentSource
    {
        return new FakeContentSource([
            '#__content.introtext' => [
                '1' => '<p>{joomgallery:1 type=image|width=200}</p>',
                '2' => '<a href="index.php?option=com_joomgallery&amp;amp;view=image&amp;amp;id=2">x</a>',
            ],
            '#__content.fulltext' => [
                '1' => '<img src="images/joomgallery/details/categorie2/cats2-2_6.jpg">',
            ],
            '#__modules.content' => [
                '7' => '{joomgallerycat:3 subcats=1}',
            ],
        ]);
    }

    public function testDryRunWritesNothing(): void
    {
        $source = $this->source();
        $store  = Gallery::store();

        $result = (new UnpublishUnusedTask($source, $store))->run($this->options());

        $this->assertTrue($result['ok']);
        $this->assertSame(0, $store->writes);
        $this->assertSame(0, $source->writes);
        $this->assertSame(0, $result['unpublished']);
        $this->assertSame(3, $result['columns']);
    }

    public function testUsedImagesAreFoundInEveryColumnAndThroughCategories(): void
    {
        // 1: tag, 2: url, 5: path, 3: category tag with subcategories, 4 is not published anyway
        $result = (new UnpublishUnusedTask($this->source(), Gallery::store()))->run($this->options());

        $this->assertSame([], $result['unused']);
        $this->assertSame(4, $result['used']);
    }

    public function testRealRunUnpublishesOnlyUnusedPublishedImages(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => '{joomgallery:1}']]);
        $store  = Gallery::store();

        $result = (new UnpublishUnusedTask($source, $store))->run($this->options(['dry_run' => false]));

        $this->assertSame([2, 3, 5], $result['unused'], 'image 4 is already unpublished and is left alone');
        $this->assertSame([2, 3, 5], $store->unpublished);
        $this->assertSame(3, $result['unpublished']);
        $this->assertSame(0, $source->writes, 'the scan only reads');
    }

    public function testTheReportWithTheUndoSqlIsHandedOverBeforeAnythingIsUnpublished(): void
    {
        $source = new FakeContentSource(['#__content.introtext' => ['1' => '{joomgallery:1}']]);
        $store  = Gallery::store();
        $seen   = null;

        (new UnpublishUnusedTask($source, $store))->run(
            $this->options(['dry_run' => false, 'db_prefix' => 'f1la_']),
            function (array $result) use ($store, &$seen): void {
                $seen = ['unpublished' => $store->unpublished, 'rows' => $result['report']['rows']];
            }
        );

        $this->assertSame([], $seen['unpublished'], 'nothing was unpublished yet');
        $undo = array_values(array_filter(array_column($seen['rows'], 'undo_sql')));
        $this->assertSame([
            'UPDATE `f1la_joomgallery` SET `published` = 1 WHERE `id` = 2;',
            'UPDATE `f1la_joomgallery` SET `published` = 1 WHERE `id` = 3;',
            'UPDATE `f1la_joomgallery` SET `published` = 1 WHERE `id` = 5;',
        ], $undo);
        $this->assertSame([2, 3, 5], $store->unpublished);
    }

    public function testWhenTheCallbackFailsNothingIsUnpublished(): void
    {
        $store = Gallery::store();

        try {
            (new UnpublishUnusedTask(new FakeContentSource(['#__content.introtext' => ['1' => '{joomgallery:1}']]), $store))
                ->run($this->options(['dry_run' => false]), function (): void {
                    throw new \RuntimeException('disk full');
                });
            $this->fail('expected the exception');
        }
        catch (\RuntimeException) {
        }

        $this->assertSame([], $store->unpublished);
    }
    public function testNothingIsUnpublishedWhenNothingWasScanned(): void
    {
        $store  = Gallery::store();
        $result = (new UnpublishUnusedTask(new FakeContentSource([], []), $store))->run($this->options(['dry_run' => false]));

        $this->assertFalse($result['ok']);
        $this->assertSame('no_columns', $result['error']);
        $this->assertSame(0, $store->writes);
    }

    public function testDryRunListsUnusedImagesWithTitleAndWhereUsedImagesWereFound(): void
    {
        $images = Gallery::images();
        $images[2]['title'] = 'Cat two';
        $images[3]['title'] = 'Sub image';
        $store  = new \Tazzios\JoomGalleryTasks\Tests\Support\FakeImageStore($images, Gallery::categories());

        $source = new FakeContentSource(['#__content.introtext' => ['4' => '{joomgallery:1} {joomplu:5}']]);

        $result = (new UnpublishUnusedTask($source, $store))->run($this->options());

        $this->assertSame([['id' => 2, 'title' => 'Cat two'], ['id' => 3, 'title' => 'Sub image']], $result['unused_list']);
        $this->assertSame(['#__content.introtext#4'], $result['used_places'][1]);
        $this->assertSame(['#__content.introtext' => 1], $result['per_column']);
        $this->assertSame(0, $store->writes);
    }

    public function testTheListIsLimitedToTwentyFive(): void
    {
        $images = [];

        for ($i = 1; $i <= 40; $i++) {
            $images[$i] = ['id' => $i, 'catid' => 3, 'filename' => 'f' . $i . '.jpg', 'published' => 1, 'title' => 'T' . $i];
        }

        $store  = new \Tazzios\JoomGalleryTasks\Tests\Support\FakeImageStore($images, Gallery::categories());
        $result = (new UnpublishUnusedTask(new FakeContentSource(['#__content.introtext' => ['1' => 'x']]), $store))->run($this->options());

        $this->assertCount(40, $result['unused']);
        $this->assertCount(25, $result['unused_list']);
    }

    private function onlyImageOneIsUsed(): FakeContentSource
    {
        return new FakeContentSource(['#__content.introtext' => ['1' => '{joomgallery:1}']]);
    }

    public function testOnlyTheChosenCategoriesAreJudged(): void
    {
        $store  = Gallery::store();
        $result = (new UnpublishUnusedTask($this->onlyImageOneIsUsed(), $store))->run($this->options(['dry_run' => false, 'categories' => [3]]));

        $this->assertSame([2], $result['unused'], '3 is in a subcategory, 5 in another category');
        $this->assertSame([2], $store->unpublished);
        $this->assertSame(2, $result['images'], 'only the images of the category are counted');
        $this->assertSame(['categorie1 (3)'], $result['filters']['categories']);
        $ids = array_column($result['report']['rows'], 'image_id');
        $this->assertSame(['1', '2'], $ids);
    }

    public function testSubcategoriesCanBeIncluded(): void
    {
        $result = (new UnpublishUnusedTask($this->onlyImageOneIsUsed(), Gallery::store()))->run($this->options(['categories' => [3], 'subcats' => true]));

        $this->assertSame([2, 3], $result['unused']);
    }

    public function testNoCategoriesMeansAllCategories(): void
    {
        $result = (new UnpublishUnusedTask($this->onlyImageOneIsUsed(), Gallery::store()))->run($this->options(['categories' => []]));

        $this->assertSame([2, 3, 5], $result['unused']);
    }

    public function testUsageIsStillSearchedEverywhere(): void
    {
        // image 2 is used in a text; it is in the chosen category and must be kept
        $source = new FakeContentSource(['#__content.introtext' => ['1' => '{joomgallery:2}']]);

        $result = (new UnpublishUnusedTask($source, Gallery::store()))->run($this->options(['categories' => [3]]));

        $this->assertSame([1], $result['unused']);
    }

    public function testOnlyImagesOldEnoughAreUnpublished(): void
    {
        $now   = strtotime('2026-12-14 12:00:00 UTC');
        $store = Gallery::store();
        $store->imageList[2]['created'] = '2026-12-04 12:00:00'; // 10 days
        $store->imageList[3]['created'] = '2026-12-13 12:00:00'; // 1 day
        // image 5 has no date

        $result = (new UnpublishUnusedTask($this->onlyImageOneIsUsed(), $store))->run($this->options(['dry_run' => false, 'min_age' => 5, 'now' => $now]));

        $this->assertSame([2], $result['unused']);
        $this->assertSame([2], $store->unpublished);
        $this->assertSame(2, $result['too_new'], '3 is too new, 5 has no date');
        $status = array_column($result['report']['rows'], 'status', 'image_id');
        $this->assertSame('too_new', $status['3']);
        $this->assertSame('unused', $status['2']);
        $this->assertSame(5, $result['filters']['min_age']);

        $limit = (new UnpublishUnusedTask($this->onlyImageOneIsUsed(), Gallery::store()))->run($this->options(['min_age' => 0]));
        $this->assertSame([2, 3, 5], $limit['unused'], '0 days: no limit, also without a date');
    }
}
