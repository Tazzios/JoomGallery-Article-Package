<?php

namespace Tazzios\JoomGalleryTasks\Tests\Support;

use Tazzios\Plugin\Task\JoomGalleryTasks\Support\BackupWriter;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ContentSource;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ImageStore;

final class FakeImageStore implements ImageStore
{
    public int $writes = 0;

    /** @var int[] */
    public array $unpublished = [];

    public function __construct(public array $imageList, public array $categoryList)
    {
    }

    public function images(): array
    {
        return $this->imageList;
    }

    public function categories(): array
    {
        return $this->categoryList;
    }

    public function unpublish(array $ids): void
    {
        $this->writes++;
        $this->unpublished = $ids;

        foreach ($ids as $id) {
            $this->imageList[$id]['published'] = 0;
        }
    }
}
