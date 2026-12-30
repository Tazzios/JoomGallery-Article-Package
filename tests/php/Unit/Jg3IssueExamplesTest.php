<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\JoomGalleryTasks\Tests\Support\Gallery;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;
use Tazzios\Plugin\Task\JoomGalleryTasks\Converter\LinkConverter;

/**
 * The JoomGallery 3 examples of issue 15 (Small issues during testing), JoomGallery 3 to JoomGallery 4.
 * The output is what the JoomGallery content plugin of JoomGallery 4 understands:
 * href="joomgallery:ID", alt="joomgallery:ID" and the raw URL with type=thumbnail|detail|original.
 */
final class Jg3IssueExamplesTest extends TestCase
{
    /** @return array{0: string, 1: int, 2: int} */
    private function convert(string $text): array
    {
        return (new LinkConverter(new ImageCatalog(Gallery::images(), Gallery::categories())))->convert($text, 'jg3tojg4', 'auto', 'html');
    }

    public function testTheExampleOfItemOneAndTwoAndThree(): void
    {
        // The exact code of the issue: link with joomplu: and type=img, img with type=thumb, alt with joomplu:
        $in = '<p><a href="joomplu:19 type=img"><img class="jg_photo" src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;id=19&amp;type=thumb" alt="joomplu:19"></a></p>';

        [$out, $count, $skipped] = $this->convert($in);

        $this->assertSame(
            '<p><a href="joomgallery:19"><img class="jg_photo" src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;type=thumbnail&amp;id=19" alt="joomgallery:19"></a></p>',
            $out
        );
        $this->assertSame(3, $count, 'link, address and alt text');
        $this->assertSame(0, $skipped);
    }

    public function testTypeThumbOfTheAddressBecomesThumbnail(): void
    {
        [$out] = $this->convert('<img src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;id=19&amp;type=thumb">');

        $this->assertStringContainsString('type=thumbnail', $out);
        $this->assertStringNotContainsString('type=thumb&', $out);
    }

    public function testALinkWithJoomplu(): void
    {
        [$out, $count] = $this->convert('<a href="joomplu:19 type=img">x</a>');

        $this->assertSame('<a href="joomgallery:19">x</a>', $out);
        $this->assertSame(1, $count);
    }

    public function testALinkWithJoomplulink(): void
    {
        $this->assertSame('<a href="joomgallery:19">x</a>', $this->convert('<a href="joomplulink:19">x</a>')[0]);
    }

    public function testAnAltTextWithJoomplu(): void
    {
        $this->assertSame('<img src="a.jpg" alt="joomgallery:19">', $this->convert('<img src="a.jpg" alt="joomplu:19">')[0]);
    }

    public function testATagWithTypeThumb(): void
    {
        $this->assertSame('{joomgallery:19 type=thumbnail}', $this->convert('{joomplu:19 type=thumb}')[0]);
    }

    public function testTheResultStaysTheSameWhenItRunsAgain(): void
    {
        [$once] = $this->convert('<p><a href="joomplu:19 type=img"><img src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;id=19&amp;type=thumb" alt="joomplu:19"></a></p>');

        $this->assertSame([$once, 0, 0], $this->convert($once));
    }

    public function testTheTypeOfALinkIsKeptForThumbnailAndOriginal(): void
    {
        // The content plugin reads type= in a link; the detail page is the default, so img and detail are left out
        $this->assertSame('<a href="joomgallery:19 type=original">x</a>', $this->convert('<a href="joomplu:19 type=orig">x</a>')[0]);
        $this->assertSame('<a href="joomgallery:19 type=thumbnail">x</a>', $this->convert('<a href="joomplulink:19 type=thumb">x</a>')[0]);
        $this->assertSame('<a href="joomgallery:19">x</a>', $this->convert('<a href="joomplu:19 type=img">x</a>')[0]);
        $this->assertSame('<a href="joomgallery:19">x</a>', $this->convert('<a href="joomplu:19 type=detail">x</a>')[0]);
    }

    // The examples of issue 1 of mastervanleeuwen/JoomGalleryPlugin (the JoomGallery 3 code of the editor button)

    public function testPluginIssueDetailImageLinkingToTheOriginal(): void
    {
        $in = '<a href="joomplu:4098 type=orig"><img class="jg_photo" src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;id=4098&amp;type=img" alt="joomplu:4098" /></a>';

        [$out, $count] = $this->convert($in);

        // type=img of the address is the detail size of JoomGallery 4; type=orig of the link stays
        $this->assertSame('<a href="joomgallery:4098 type=original"><img class="jg_photo" src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;type=detail&amp;id=4098" alt="joomgallery:4098" /></a>', $out);
        $this->assertSame(3, $count);
    }

    public function testPluginIssueThumbnailLinkingToTheDetailPage(): void
    {
        // Verbatim, including the closing p tag of the issue
        $in = '<a href="joomplu:4098 type=img"><img class="jg_photo" src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;id=4098&amp;type=thumb" alt="joomplu:4098" /></p>';

        $this->assertSame(
            '<a href="joomgallery:4098"><img class="jg_photo" src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;type=thumbnail&amp;id=4098" alt="joomgallery:4098" /></p>',
            $this->convert($in)[0]
        );
    }

    public function testPluginIssueCatlinkStaysForTheContentPlugin(): void
    {
        // catlink=1 is read by the content plugin (when it accepts legacy tags), the type img is the default
        $in = '<a href="joomplu:4098 type=img|catlink=1"><img class="jg_photo" src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;id=4098&amp;type=thumb" alt="joomplu:4098" /></a>';

        $this->assertStringContainsString('<a href="joomgallery:4098 catlink=1">', $this->convert($in)[0]);
    }

    public function testPluginIssueCategoryTag(): void
    {
        $this->assertSame('{joomgallerycat:8 limit=4}', $this->convert('{joomplucat:8 limit=4}')[0]);
    }

    public function testPluginIssueLinkToACategoryStaysACategoryLink(): void
    {
        // The content plugin reads href="joomgallerycat:ID"; joomgallery:8 would be image 8
        $this->assertSame('<a href="joomgallerycat:8">link</a>', $this->convert('<a href="joomplulink:8 view=category">link</a>')[0]);
        $this->assertSame('<a href="joomgallerycat:8">link</a>', $this->convert('<a href="joomplu:8 view=category">link</a>')[0]);
    }

    public function testOptionsWithoutAnEquivalentAreCounted(): void
    {
        $c = new LinkConverter(new ImageCatalog(Gallery::images(), Gallery::categories()));

        $out = $c->convert('{joomplu:19 type=thumb|adjust=1} <a href="joomplu:19 adjust=1|catlink=1">x</a> {joomplu:19}', 'jg3tojg4', 'auto', 'html')[0];

        $this->assertSame('{joomgallery:19 type=thumbnail|adjust=1} <a href="joomgallery:19 adjust=1 catlink=1">x</a> {joomgallery:19}', $out);
        $this->assertSame(2, $c->notes()['jg3_unsupported'], 'adjust of the tag and of the link; catlink is supported');
        $this->assertSame(0, $c->notes()['jg3_unsupported'], 'notes are cleared when they are read');
    }

    public function testTheContentPluginLinksATypedLinkToTheImageFile(): void
    {
        // Tested on the test site: href="joomgallery:1 type=original" must not become a route view=original (the home page)
        $code = file_get_contents(\dirname(__DIR__, 3) . '/src/plg_content_joomgallery/src/Extension/JoomGalleryPlugin.php');

        $this->assertStringContainsString('($type !== \'image\' && $type !== \'category\')', $code);
        $this->assertStringContainsString('? JoomHelper::getImg($id, $type)', $code);
    }

    public function testTheContentPluginReadsCatlinkOnlyWithLegacyTags(): void
    {
        $code = file_get_contents(\dirname(__DIR__, 3) . '/src/plg_content_joomgallery/src/Extension/JoomGalleryPlugin.php');

        $this->assertSame(2, preg_match_all('~\\$accept_legacy_tags && self::isOn\(\\$opts\[.catlink.\] \?\? .0.\)~', $code), 'link and image tag');
    }

    public function testPluginIssueAddressOfTheMediaField(): void
    {
        // A value of the intro image field, not wrapped in html
        $in = 'index.php?option=com_joomgallery&view=image&format=raw&id=17195&type=thumb';

        $this->assertSame('index.php?option=com_joomgallery&view=image&format=raw&type=thumbnail&id=17195', $this->convert($in)[0]);
    }

    public function testPluginIssueTagsWithPipeOptions(): void
    {
        // The options with | are understood by the content plugin (parseOptions): only the name changes
        $this->assertSame('{joomgallery:10 type=thumbnail|float=1|align=center|linked=0}', $this->convert('{joomplu:10 type=thumbnail|float=1|align=center|linked=0}')[0]);
        $this->assertSame('{joomgallerycat:2 type=thumbnail|limit=4}', $this->convert('{joomplucat:2 type=thumbnail|limit=4}')[0]);
    }
}
