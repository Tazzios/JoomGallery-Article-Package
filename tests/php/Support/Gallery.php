<?php

namespace Tazzios\JoomGalleryTasks\Tests\Support;

use Tazzios\Plugin\Task\JoomGalleryTasks\Support\BackupWriter;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ContentSource;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ImageStore;

/**
 * The gallery used in the tests:
 *   category 3 "categorie1" with sub category 5 "categorie1/sub"; category 4 "categorie2"
 *   image 1, 2 in category 3, image 3 in category 5, image 4 in category 4 (unpublished), image 5 in category 4
 */
final class Gallery
{
    public static function categories(): array
    {
        return [
            3 => ['id' => 3, 'parent_id' => 1, 'path' => 'categorie1'],
            4 => ['id' => 4, 'parent_id' => 1, 'path' => 'categorie2'],
            5 => ['id' => 5, 'parent_id' => 3, 'path' => 'categorie1/sub'],
        ];
    }

    public static function images(): array
    {
        return [
            1 => ['id' => 1, 'catid' => 3, 'filename' => 'cats-2_2_20261209.jpg', 'published' => 1],
            2 => ['id' => 2, 'catid' => 3, 'filename' => 'cats-4_4_20261209.jpg', 'published' => 1],
            3 => ['id' => 3, 'catid' => 5, 'filename' => 'sub image_3.png', 'published' => 1],
            4 => ['id' => 4, 'catid' => 4, 'filename' => 'cats2-1_5.jpg', 'published' => 0],
            5 => ['id' => 5, 'catid' => 4, 'filename' => 'cats2-2_6.jpg', 'published' => 1],
        ];
    }

    public static function store(): FakeImageStore
    {
        return new FakeImageStore(self::images(), self::categories());
    }
}
