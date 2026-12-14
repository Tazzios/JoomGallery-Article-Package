<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tazzios\JoomGalleryTasks\Tests\Support\Gallery;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;
use Tazzios\Plugin\Task\JoomGalleryTasks\Scanner\ImageReferenceFinder;

final class ImageReferenceFinderTest extends TestCase
{
    private function find(string $text): array
    {
        return (new ImageReferenceFinder(new ImageCatalog(Gallery::images(), Gallery::categories())))->find($text);
    }

    public static function imageProvider(): array
    {
        return [
            'tag with space'         => ['{joomgallery:1 type=image|width=200}', [1]],
            'tag with pipe'          => ['{joomgallery:2|type=thumbnail}', [2]],
            'tag without options'    => ['{joomgallery:3}', [3]],
            'legacy joomplu tag'     => ['{joomplu:5 type=orig}', [5]],
            'two tags, one twice'    => ['{joomgallery:1} and {joomplu:2} and {joomgallery:1 caption}', [1, 2]],
            'joomplulink'            => ['<a href="joomplulink:3 view=image">x</a>', [3]],
            'joomgallery link'       => ['<a href="joomgallery:2">x</a>', [2]],
            'plain url'              => ['<a href="index.php?option=com_joomgallery&view=image&id=1">', [1]],
            'escaped url'            => ['<a href="index.php?option=com_joomgallery&amp;view=image&amp;id=2">', [2]],
            'double escaped url'     => ['<img src="index.php?option=com_joomgallery&amp;amp;view=image&amp;amp;format=raw&amp;amp;type=detail&amp;amp;id=3">', [3]],
            'joomgallery 3 detail'   => ['index.php?option=com_joomgallery&view=detail&id=5', [5]],
            'joomgallery 3 raw'      => ['index.php?option=com_joomgallery&controller=images&view=image&format=raw&type=img&cid=1', [1]],
            'sef url'                => ['<a href="/gallery/image/2-cats">', [2]],
            'sef url without alias'  => ['<a href="/image/3">', [3]],
            'details path'           => ['<img src="images/joomgallery/details/categorie1/cats-2_2_20261209.jpg">', [1]],
            'original path, slash'   => ['<img src="/images/joomgallery/originals/categorie1/sub/sub%20image_3.png">', [3]],
            'json escaped path'      => ['{"image_intro":"images\/joomgallery\/thumbnails\/categorie2\/cats2-2_6.jpg"}', [5]],
        ];
    }

    #[DataProvider('imageProvider')]
    public function testFindsImages(string $text, array $expected): void
    {
        $found = $this->find($text)['images'];
        sort($found);
        $this->assertSame($expected, $found);
    }

    public function testIgnoresWhatIsNotAnImageReference(): void
    {
        foreach ([
            '{joomgallery:99}',
            'index.php?option=com_joomgallery&view=category&id=3',
            'index.php?option=com_content&view=article&id=1',
            '<a href="/article/1-test">',
            'images/joomgallery/details/categorie1/missing.jpg',
            '{joomgalleryx:1}',
        ] as $text) {
            $this->assertSame([], $this->find($text)['images'], $text);
        }
    }

    public function testFindsCategoryTags(): void
    {
        $this->assertSame([3 => false], $this->find('{joomgallerycat:3 limit=6}')['categories']);
        $this->assertSame([3 => true], $this->find('{joomplucat:3|subcats=1}')['categories']);
        $this->assertSame([3 => false, 4 => false], $this->find('{joomgallerycat:3,4}')['categories']);
        $this->assertSame([], $this->find('index.php?option=com_joomgallery&view=category&id=3')['categories']);
    }
}
