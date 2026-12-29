<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\JoomGalleryTasks\Tests\Support\Gallery;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;
use Tazzios\Plugin\Task\JoomGalleryTasks\Converter\LinkConverter;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column;

/**
 * Round trip: path -> ID -> path (and ID -> path -> ID) and compare with the original.
 * The tests describe what is lost on the way back; they do not claim it is identical.
 */
final class RoundTripTest extends TestCase
{
    private const DETAILS = 'images/joomgallery/details/categorie1/cats-2_2_20261209.jpg';

    private function converter(string $imageLinks = 'page', string $links = 'keep'): LinkConverter
    {
        return (new LinkConverter(new ImageCatalog(Gallery::images(), Gallery::categories())))->withImageLinks($imageLinks)->withLinkMode($links);
    }

    /**
     * @return array{0: string, 1: string} The text after path -> ID and after the way back.
     */
    private function trip(string $text, string $target, string $kind = Column::KIND_HTML, string $imageLinks = 'page', string $links = 'keep'): array
    {
        $id   = $this->converter($imageLinks, $links)->convert($text, 'path2id', $target, $kind)[0];
        $back = $this->converter($imageLinks, $links)->convert($id, 'id2path', 'auto', $kind)[0];

        return [$id, $back];
    }

    /** @return array<string, array{0: string, 1: string}> name => [text, kind] */
    public static function samples(): array
    {
        $d = self::DETAILS;

        return [
            'plain img'             => ['<p><img src="' . $d . '" alt="Mijn kat"></p>', Column::KIND_HTML],
            'img with size'         => ['<img src="' . $d . '" width="299" height="346">', Column::KIND_HTML],
            'img with class+style'  => ['<img class="float-start rounded" style="margin:4px" src="' . $d . '" width="299" height="346" alt="x">', Column::KIND_HTML],
            'thumbnail folder'      => ['<img src="images/joomgallery/thumbnails/categorie1/cats-2_2_20261209.jpg" width="100" height="50">', Column::KIND_HTML],
            'original folder'       => ['<img src="images/joomgallery/originals/categorie1/cats-2_2_20261209.jpg">', Column::KIND_HTML],
            'a around img'          => ['<a href="' . $d . '"><img src="images/joomgallery/thumbnails/categorie1/cats-2_2_20261209.jpg" width="100" height="50"></a>', Column::KIND_HTML],
            'tag with options'      => ['{joomgallery:1 type=thumbnail width=100 height=50}', Column::KIND_HTML],
            'intro image path'      => [$d, Column::KIND_PATH],
            'intro image picker'    => ['index.php?option=com_joomgallery&view=image&format=raw&id=1&type=detail', Column::KIND_PATH],
            'json images field'     => ['{"image_intro":"' . $d . '","image_intro_alt":"","float_intro":"","image_fulltext":"images\/joomgallery\/details\/categorie1\/cats-2_2_20261209.jpg","image_fulltext_caption":""}', Column::KIND_JSON],
        ];
    }

    /**
     * What a round trip gives back, per sample and per way of converting. Documents today's behaviour.
     */
    public function testRoundTripPathToIdToPath(): void
    {
        $report = [];

        foreach (self::samples() as $name => [$text, $kind]) {
            foreach (['tag', 'url'] as $target) {
                foreach (['page', 'file'] as $links) {
                    [$id, $back] = $this->trip($text, $target, $kind, $links);
                    $report[$name . ' | ' . $target . ' | ' . $links] = ['same' => $back === $text, 'id' => $id, 'back' => $back];
                }
            }
        }

        if (getenv('ROUNDTRIP_DUMP')) {
            foreach ($report as $case => $r) {
                fwrite(STDERR, "\n[" . $case . '] ' . ($r['same'] ? 'IDENTICAL' : 'DIFFERENT') . "\n  id:   " . $r['id'] . "\n  back: " . $r['back'] . "\n");
            }
        }

        // Identical on the way back: images with the Image URL choice that have no alt text, class or style, and a media field path
        foreach (['img with size', 'thumbnail folder', 'original folder'] as $name) {
            $this->assertTrue($report[$name . ' | url | page']['same'], $name);
        }

        $this->assertTrue($report['intro image path | url | page']['same'], 'intro image path');

        // Not identical, on purpose: an alt text becomes the title of the image, and a tag has no class, style or alt text
        $this->assertStringContainsString('alt="cats-2_2_20261209"', $report['plain img | url | page']['back']);
        $this->assertStringNotContainsString('Mijn kat', $report['plain img | url | page']['back']);
        $this->assertStringContainsString('class="float-start rounded"', $report['img with class+style | tag | page']['back'], 'the class goes into the tag and back');
        $this->assertStringNotContainsString('style=', $report['img with class+style | tag | page']['back']);
        $this->assertStringContainsString('class="float-start rounded"', $report['img with class+style | url | page']['back']);

        // A hyperlink around an image keeps the new href on the way back (Hyperlinks of ID to path is "do nothing")
        $this->assertStringContainsString('<a href="index.php?option=com_joomgallery&amp;view=image&amp;id=1">', $report['a around img | url | page']['back']);
        $this->assertStringContainsString('format=raw&amp;type=detail&amp;id=1">', $report['a around img | url | file']['back']);

        // JSON: Joomla stores slashes as \/, so a value with a plain slash comes back with \/
        $this->assertStringContainsString('images\/joomgallery\/details', $report['json images field | url | page']['back']);
    }

    public function testALinkAroundAnImageComesBackWhenTheWayBackLinksDirectlyToThePhoto(): void
    {
        $text = '<a href="' . self::DETAILS . '"><img src="' . self::DETAILS . '" width="299" height="346"></a>';
        [, $back] = $this->trip($text, 'url', Column::KIND_HTML, 'page', 'direct');

        $this->assertSame($text, $back);
    }
    public function testRoundTripIdToPathToId(): void
    {
        $text = '{joomgallery:1 type=detail width=299 height=346}';
        $path = $this->converter()->convert($text, 'id2path', 'auto', Column::KIND_HTML)[0];
        $back = $this->converter()->convert($path, 'path2id', 'tag', Column::KIND_HTML)[0];

        $this->assertSame($text, $back);
    }
}
