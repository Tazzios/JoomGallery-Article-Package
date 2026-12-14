<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\JoomGalleryTasks\Tests\Support\Gallery;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;

final class ImageCatalogTest extends TestCase
{
    public function testPaths(): void
    {
        $catalog = new ImageCatalog(Gallery::images(), Gallery::categories());

        $this->assertSame('categorie1/cats-2_2_20261209.jpg', $catalog->relativePath(1));
        $this->assertSame('images/joomgallery/originals/categorie1/sub/sub image_3.png', $catalog->filePath(3, 'originals'));
        $this->assertNull($catalog->filePath(99));
        $this->assertSame(1, $catalog->idForRelativePath('Categorie1/CATS-2_2_20261209.jpg'));
        $this->assertSame(0, $catalog->idForRelativePath('categorie1/nope.jpg'));
    }

    public function testCategoryWithAndWithoutSubcategories(): void
    {
        $catalog = new ImageCatalog(Gallery::images(), Gallery::categories());

        $this->assertSame([1, 2], $catalog->imageIdsInCategories([3], false));
        $this->assertSame([1, 2, 3], $catalog->imageIdsInCategories([3], true));
        $this->assertSame([4, 5], $catalog->imageIdsInCategories([4], false));
    }
}
