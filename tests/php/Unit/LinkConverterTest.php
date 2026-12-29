<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\JoomGalleryTasks\Tests\Support\Gallery;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;
use Tazzios\Plugin\Task\JoomGalleryTasks\Converter\LinkConverter;

final class LinkConverterTest extends TestCase
{
    private const PATH      = 'images/joomgallery/details/categorie1/cats-2_2_20261209.jpg';
    private const URL_PLAIN = 'index.php?option=com_joomgallery&view=image&format=raw&id=1&type=detail';
    private const URL_HTML  = 'index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;type=detail&amp;id=1';

    private function converter(): LinkConverter
    {
        return new LinkConverter(new ImageCatalog(Gallery::images(), Gallery::categories()));
    }

    public function testUrlTargetKeepsTheImgElementInHtml(): void
    {
        [$out, $count, $skipped] = $this->converter()->convert('<img src="' . self::PATH . '" alt="x">', 'path2id', 'url');

        $this->assertSame('<img src="' . self::URL_HTML . '" alt="cats-2_2_20261209">', $out, 'alt becomes the title (here the file name: no title)');
        $this->assertSame([1, 0], [$count, $skipped]);
    }

    public function testEveryFolderGivesItsType(): void
    {
        [$out] = $this->converter()->convert('<p>images/joomgallery/originals/categorie2/cats2-2_6.jpg images/joomgallery/thumbnails/categorie2/cats2-2_6.jpg</p>', 'path2id', 'url');

        $this->assertStringContainsString('type=original&amp;id=5', $out);
        $this->assertStringContainsString('type=thumbnail&amp;id=5', $out);
    }

    public function testPathWithSpaceAndSubCategory(): void
    {
        [$out, $count] = $this->converter()->convert('<img src="/images/joomgallery/details/categorie1/sub/sub%20image_3.png">', 'path2id', 'url');

        $this->assertSame(1, $count);
        $this->assertStringContainsString('id=3', $out);
    }

    public function testTagTargetMakesATagOfAnImgElement(): void
    {
        [$out, $count] = $this->converter()->convert('<p><img class="a" src="' . self::PATH . '" alt="x"></p>', 'path2id', 'tag');

        $this->assertSame('<p>{joomgallery:1 type=detail class=a}</p>', $out, 'the class is kept, the alt text is not');
        $this->assertSame(1, $count);
    }

    public function testTagTargetTurnsOtherPathsInHtmlIntoUrls(): void
    {
        $text = '<a href="' . self::PATH . '">download</a>';

        $this->assertSame(['<a href="index.php?option=com_joomgallery&amp;view=image&amp;id=1">download</a>', 1, 0], $this->converter()->convert($text, 'path2id', 'tag'), 'the default for a hyperlink is the page of the image');
    }

    public function testAutoMakesATagInHtmlAndAUrlForTheRest(): void
    {
        $text = '<p><img src="' . self::PATH . '"></p><a href="' . self::PATH . '">x</a>';

        [$out, $count] = $this->converter()->convert($text, 'path2id', 'auto');

        $this->assertSame('<p>{joomgallery:1 type=detail}</p><a href="index.php?option=com_joomgallery&amp;view=image&amp;id=1">x</a>', $out);
        $this->assertSame(2, $count);
    }

    public function testAnImageFieldBecomesAUrlNeverATag(): void
    {
        foreach (['auto', 'url'] as $target) {
            $this->assertSame([self::URL_PLAIN, 1, 0], $this->converter()->convert(self::PATH, 'path2id', $target, 'path'), $target);
        }
    }

    public function testTagTargetStillConvertsAPathField(): void
    {
        $this->assertSame([self::URL_PLAIN, 1, 0], $this->converter()->convert(self::PATH, 'path2id', 'tag'));
        $this->assertSame(['images/joomgallery/details/categorie1/none.jpg', 0, 0], $this->converter()->convert('images/joomgallery/details/categorie1/none.jpg', 'path2id', 'tag'));
    }

    public function testTheMediaFieldSuffixIsRemovedWhenAPathBecomesAUrl(): void
    {
        $suffix = '#joomlaImage://local-images/joomgallery/details/categorie1/cats-2_2_20261209.jpg?width=800&height=600';

        [$out, $count] = $this->converter()->convert(self::PATH . $suffix, 'path2id', 'auto', 'path');

        $this->assertSame(self::URL_PLAIN, $out, 'the suffix names the old file and goes');
        $this->assertSame(1, $count, 'the path inside the suffix is not converted again');

        [$back, $count2] = $this->converter()->convert($out . $suffix, 'id2path', 'auto', 'path');

        $this->assertSame(self::PATH . $suffix, $back, 'the other direction does not touch it');
        $this->assertSame(1, $count2);

        [$unknown] = $this->converter()->convert('images/joomgallery/details/categorie1/none.jpg' . $suffix, 'path2id', 'auto', 'path');
        $this->assertSame('images/joomgallery/details/categorie1/none.jpg' . $suffix, $unknown);
    }

    public function testJsonOfTheImageFields(): void
    {
        $json = json_encode(['image_intro' => self::PATH . '#joomlaImage://local-images/x.jpg?width=1&height=2', 'image_intro_alt' => 'alt', 'float_intro' => '']);

        [$out, $count, $skipped] = $this->converter()->convert($json, 'path2id', 'auto', 'json');

        $data = json_decode($out, true);
        $this->assertSame(self::URL_PLAIN, $data['image_intro']);
        $this->assertSame('alt', $data['image_intro_alt']);
        $this->assertSame([1, 0], [$count, $skipped]);

        $this->assertSame([$out, 1, 0], $this->converter()->convert($json, 'path2id', 'tag', 'json'), 'the choice for free text does not change an image field');
    }

    public function testJsonWithAnIdUrlBecomesAPathAgain(): void
    {
        $json = json_encode(['image_intro' => self::URL_PLAIN, 'image_intro_alt' => 'alt']);

        [$out, $count] = $this->converter()->convert($json, 'id2path', 'auto', 'json');

        $this->assertSame(1, $count);
        $this->assertSame(self::PATH, json_decode($out, true)['image_intro']);
    }
    public function testJsonWithoutALinkIsNotRewritten(): void
    {
        $json = '{"a":"b\/c","d":1}';

        $this->assertSame([$json, 0, 0], $this->converter()->convert($json, 'path2id', 'auto', 'json'));
    }

    public function testKindIsDetectedFromTheValue(): void
    {
        $this->assertSame('json', LinkConverter::detectKind('{"image_intro":"x"}'));
        $this->assertSame('html', LinkConverter::detectKind('<p>text</p>'));
        $this->assertSame('html', LinkConverter::detectKind('{joomgallery:1}'));
        $this->assertSame('path', LinkConverter::detectKind('images/a.jpg'));

        // Without a given kind a bare path in a custom field behaves like an image field
        $this->assertSame([self::URL_PLAIN, 1, 0], $this->converter()->convert(self::PATH, 'path2id'));
    }

    public function testUnknownPathsStayAsTheyAre(): void
    {
        $text = '<img src="images/joomgallery/details/categorie1/unknown.jpg"> <img src="images/other/a.jpg">';

        foreach (['auto', 'url', 'tag'] as $target) {
            $this->assertSame([$text, 0, 0], $this->converter()->convert($text, 'path2id', $target));
        }
    }

    public function testRawUrlBecomesPath(): void
    {
        foreach ([
            self::URL_PLAIN,
            self::URL_HTML,
            str_replace('&amp;', '&amp;amp;', self::URL_HTML),
        ] as $url) {
            [$out, $count] = $this->converter()->convert('<img src="' . $url . '">', 'id2path');

            $this->assertSame(1, $count, $url);
            $this->assertSame('<img src="' . self::PATH . '">', $out);
        }
    }

    public function testOnlyRawImageUrlsOfExistingImagesAreConverted(): void
    {
        foreach ([
            '<a href="index.php?option=com_joomgallery&view=image&id=1">page</a>',
            '<img src="index.php?option=com_joomgallery&view=image&format=raw&type=detail&id=99">',
            '<img src="index.php?option=com_joomgallery&view=image&format=raw&type=unknown&id=1">',
            '<a href="index.php?option=com_content&view=article&id=1">x</a>',
        ] as $text) {
            $this->assertSame([$text, 0, 0], $this->converter()->convert($text, 'id2path'), $text);
        }
    }

    public function testRoundTripWithUrl(): void
    {
        $start = '<img src="images/joomgallery/thumbnails/categorie2/cats2-2_6.jpg">';

        [$url]  = $this->converter()->convert($start, 'path2id', 'url');
        [$back] = $this->converter()->convert($url, 'id2path');

        $this->assertSame($start, $back);
    }

    private function titled(): LinkConverter
    {
        $images = Gallery::images();
        $images[1]['title'] = 'Cat "one" & co';

        return new LinkConverter(new ImageCatalog($images, Gallery::categories()));
    }

    public function testToUrlAnExistingAltIsAlwaysReplacedByTheTitle(): void
    {
        foreach (['alt="my own text"', "alt='joomgallery:1'", 'alt=""', 'alt="Cat one"'] as $alt) {
            [$out] = $this->titled()->convert('<img src="' . self::PATH . '" ' . $alt . ' width="299" height="346">', 'path2id', 'url');

            $this->assertStringContainsString('Cat &quot;one&quot; &amp; co', $out, $alt);
            $this->assertStringContainsString('width="299" height="346"', $out);
        }
    }

    public function testToUrlAnImgWithoutAltGetsNone(): void
    {
        [$out] = $this->titled()->convert('<img src="' . self::PATH . '">', 'path2id', 'url');

        $this->assertSame('<img src="' . self::URL_HTML . '">', $out);
    }

    public function testToPathOnlyAReferenceAltBecomesTheTitle(): void
    {
        $img = static fn (string $alt): string => '<img src="' . self::URL_HTML . '" alt="' . $alt . '" width="299">';

        [$out] = $this->titled()->convert($img('joomgallery:1'), 'id2path');
        $this->assertSame('<img src="' . self::PATH . '" alt="Cat &quot;one&quot; &amp; co" width="299">', $out);

        [$out] = $this->titled()->convert($img('joomplu:1'), 'id2path');
        $this->assertStringContainsString('alt="Cat &quot;one&quot; &amp; co"', $out);

        [$out] = $this->titled()->convert($img('my own text'), 'id2path');
        $this->assertSame('<img src="' . self::PATH . '" alt="my own text" width="299">', $out);
    }

    public function testToTagTheAltIsGone(): void
    {
        [$out] = $this->titled()->convert('<img src="' . self::PATH . '" alt="x">', 'path2id', 'tag');

        $this->assertSame('{joomgallery:1 type=detail}', $out);
    }

    public function testTheAltOfAnImgThatIsNotConvertedIsLeftAlone(): void
    {
        $img = '<img src="images/joomgallery/details/categorie1/none.jpg" alt="joomgallery:1"> <img src="other.jpg" alt="joomgallery:1">';

        $this->assertSame([$img, 0, 0], $this->titled()->convert($img, 'path2id', 'url'));
        $this->assertSame([$img, 0, 0], $this->titled()->convert($img, 'id2path'));
    }

    public function testToTagTheSizeIsKeptAsOptions(): void
    {
        $c = $this->titled();

        $cases = [
            '<img src="' . self::PATH . '" width="299" height="346">'                => '{joomgallery:1 type=detail width=299 height=346}',
            '<img src="' . self::PATH . '" width="200">'                             => '{joomgallery:1 type=detail width=200}',
            '<img src="' . self::PATH . '" width="50%">'                             => '{joomgallery:1 type=detail width=50%}',
            '<img src="' . self::PATH . '" style="float:left; width: 120px;height:80px">' => '{joomgallery:1 type=detail width=120 height=80}',
            '<img src="' . self::PATH . '" width="10em" height="abc">'               => '{joomgallery:1 type=detail}',
            '<img src="' . self::PATH . '" alt="x" class="a">'                       => '{joomgallery:1 type=detail class=a}',
            '<img src="' . self::PATH . '" class=" float-start  rounded float-start col-md:6 " width="10">' => '{joomgallery:1 type=detail width=10 class=float-start,rounded,col-md6}',
            '<img src="' . self::PATH . '" class="$%">'                                  => '{joomgallery:1 type=detail}',
        ];

        foreach ($cases as $in => $expected) {
            $this->assertSame($expected, $c->convert($in, 'path2id', 'tag')[0], $in);
        }
    }

    public function testToTagTheAttributeSizeWinsOverTheStyle(): void
    {
        [$out] = $this->titled()->convert('<p><a href="x"><img src="' . self::PATH . '" width="299" style="width:100px"></a></p>', 'path2id', 'tag');

        $this->assertSame('<p><a href="x">{joomgallery:1 type=detail width=299}</a></p>', $out);
    }

    public function testAnImageFieldGetsTheValueOfTheChooseFromJoomGalleryButton(): void
    {
        // The button of the Article Package stores exactly this: plain ampersands, id before type, no suffix
        [$out] = $this->converter()->convert(self::PATH, 'path2id', 'auto', 'path');
        $this->assertSame('index.php?option=com_joomgallery&view=image&format=raw&id=1&type=detail', $out);

        // ...and this value, and the one with type before id, go back to the path
        foreach ([$out, 'index.php?option=com_joomgallery&view=image&format=raw&type=detail&id=1'] as $value) {
            $this->assertSame([self::PATH, 1], \array_slice($this->converter()->convert($value, 'id2path', 'auto', 'path'), 0, 2));
        }
    }

    public function testJoomGallery3TagsBecomeJoomGallery4Tags(): void
    {
        [$out, $count] = $this->converter()->convert('a {joomplu:12 type=thumb align=right} b {joomplucat:3 type=img} <a href="joomplulink:12 view=detail">x</a>', 'jg3tojg4');

        $this->assertSame('a {joomgallery:12 type=thumbnail align=right} b {joomgallerycat:3 type=detail} <a href="joomgallery:12">x</a>', $out);
        $this->assertSame(3, $count);
    }

    public function testJoomGallery3UrlsBecomeJoomGallery4Urls(): void
    {
        $c = $this->converter();

        [$out, $n] = $c->convert('<a href="index.php?option=com_joomgallery&amp;view=detail&amp;id=5&amp;catid=2&amp;Itemid=9">x</a>', 'jg3tojg4');
        $this->assertSame('<a href="index.php?option=com_joomgallery&amp;view=image&amp;id=5&amp;Itemid=9">x</a>', $out);

        [$out] = $c->convert('<img src="index.php?option=com_joomgallery&controller=images&view=image&format=raw&type=thumb&cid=7">', 'jg3tojg4');
        $this->assertSame('<img src="index.php?option=com_joomgallery&view=image&format=raw&type=thumbnail&id=7">', $out);

        [$out] = $c->convert('index.php?option=com_joomgallery&view=category&catid=4', 'jg3tojg4');
        $this->assertSame('index.php?option=com_joomgallery&view=category&id=4', $out);
        $this->assertSame($n, 1);
    }

    public function testJoomGallery4TextAndOtherLinksAreLeftAlone(): void
    {
        $text = '{joomgallery:1 type=detail} <a href="index.php?option=com_joomgallery&view=image&id=1">x</a> <a href="index.php?option=com_content&view=article&id=3">y</a>';

        [$out, $count] = $this->converter()->convert($text, 'jg3tojg4');

        $this->assertSame($text, $out);
        $this->assertSame(0, $count);
    }

    public function testJoomGallery3InsideJsonIsConverted(): void
    {
        [$out, $count] = $this->converter()->convert(json_encode(['intro' => '{joomplu:2 type=orig}']), 'jg3tojg4');

        $this->assertSame(1, $count);
        $this->assertSame(['intro' => '{joomgallery:2 type=original}'], json_decode($out, true));
    }

    public function testIdToPathTurnsAnImageTagIntoAnImg(): void
    {
        $c = $this->converter();

        [$out, $count] = $c->convert('<p>{joomgallery:1 type=thumbnail width=100 height=50 align=right}</p>', 'id2path');

        $this->assertSame('<p><img src="images/joomgallery/thumbnails/categorie1/cats-2_2_20261209.jpg" alt="cats-2_2_20261209" width="100" height="50" style="float:right;"></p>', $out);
        $this->assertSame(1, $count);
        $this->assertSame(0, $c->notes()['options_not_kept']);
    }

    public function testIdToPathDefaultsToDetailAndAcceptsTheOldTagAndPipes(): void
    {
        [$out] = $this->converter()->convert('{joomplu:1|width=20}', 'id2path');

        $this->assertSame('<img src="images/joomgallery/details/categorie1/cats-2_2_20261209.jpg" alt="cats-2_2_20261209" width="20">', $out);
    }

    public function testOptionsAnImgCannotHoldAreCounted(): void
    {
        $c = $this->converter();

        $c->convert('{joomgallery:1 caption linked}', 'id2path');

        $this->assertSame(1, $c->notes()['options_not_kept']);
        $this->assertSame(0, $c->notes()['options_not_kept'], 'notes are cleared when they are read');
    }

    public function testCategoryTagsAndUnknownImagesAreLeftAloneAndNoted(): void
    {
        $c    = $this->converter();
        $text = '<p>{joomgallerycat:3 subcats=1} {joomplucat:4} {joomgallery:999} {joomgallery:1 type=custom}</p>';

        [$out, $count] = $c->convert($text, 'id2path');

        $this->assertSame($text, $out);
        $this->assertSame(0, $count);
        $notes = $c->notes();
        $this->assertSame(['{joomgallerycat:3 subcats=1}', '{joomplucat:4}'], $notes['category_tags']);
        $this->assertSame(['{joomgallery:999}', '{joomgallery:1 type=custom}'], $notes['unknown']);
    }

    private const DETAIL = 'images/joomgallery/details/categorie1/cats-2_2_20261209.jpg';

    public function testHyperlinksAreLeftAloneByDefault(): void
    {
        $text = '<a href="joomgallery:1"><img src="index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;type=detail&amp;id=1" alt="x"></a> <a href="index.php?option=com_joomgallery&amp;view=image&amp;id=1">y</a>';

        [$out, $count] = $this->converter()->convert($text, 'id2path');

        $this->assertSame('<a href="joomgallery:1"><img src="' . self::DETAIL . '" alt="x"></a> <a href="index.php?option=com_joomgallery&amp;view=image&amp;id=1">y</a>', $out, 'only the img src changes; the links are not touched');
        $this->assertSame(1, $count);
    }

    public function testHyperlinksCanBeRemovedAndTheContentStays(): void
    {
        $text = '<a href="joomgallery:1"><img src="x.jpg"></a> <a class="c" href="index.php?option=com_joomgallery&amp;view=image&amp;id=1">y</a> <a href="https://example.com">z</a> <a href="index.php?option=com_joomgallery&amp;view=category&amp;id=3">cat</a>';

        [$out, $count] = $this->converter()->withLinkMode('remove')->convert($text, 'id2path');

        $this->assertSame('<img src="x.jpg"> y <a href="https://example.com">z</a> <a href="index.php?option=com_joomgallery&amp;view=category&amp;id=3">cat</a>', $out);
        $this->assertSame(2, $count);
    }

    public function testHyperlinksCanLinkDirectlyToThePhoto(): void
    {
        [$out, $count] = $this->converter()->withLinkMode('direct')->convert('<a href="joomgallery:1">x</a> <a href="joomplulink:1 view=detail">y</a> <a href="index.php?option=com_joomgallery&amp;view=detail&amp;id=1&amp;catid=3">z</a> <a href="joomgallery:999">gone</a>', 'id2path');

        $this->assertSame('<a href="' . self::DETAIL . '">x</a> <a href="' . self::DETAIL . '">y</a> <a href="' . self::DETAIL . '">z</a> <a href="joomgallery:999">gone</a>', $out);
        $this->assertSame(3, $count);
    }
    public function testATagInAPathFieldIsSkippedNotConverted(): void
    {
        [$out, $count, $skipped] = $this->converter()->convert('{joomgallery:1}', 'id2path', 'auto', 'path');

        $this->assertSame(['{joomgallery:1}', 0, 1], [$out, $count, $skipped]);
    }

    public function testAHyperlinkToAFileCanLinkToTheFileUrl(): void
    {
        [$out, $count] = $this->converter()->withImageLinks('file')->convert('<a href="' . self::PATH . '"><img src="' . self::PATH . '"></a>', 'path2id', 'url');

        $this->assertSame('<a href="' . self::URL_HTML . '"><img src="' . self::URL_HTML . '"></a>', $out);
        $this->assertSame(2, $count);
    }

    public function testAHyperlinkCanLinkToThePageOfTheImage(): void
    {
        $page = 'index.php?option=com_joomgallery&amp;view=image&amp;id=1';

        foreach (['url', 'tag'] as $target) {
            [$out, $count] = $this->converter()->withImageLinks('page')->convert('<a class="x" href="' . self::PATH . '"><img src="' . self::PATH . '"></a> <a href="https://example.com">e</a>', 'path2id', $target);

            $inner = $target === 'tag' ? '{joomgallery:1 type=detail}' : '<img src="' . self::URL_HTML . '">';
            $this->assertSame('<a class="x" href="' . $page . '">' . $inner . '</a> <a href="https://example.com">e</a>', $out, $target);
            $this->assertSame(2, $count, $target);
        }
    }

    public function testAHyperlinkToAFileCanBeLeftAsIs(): void
    {
        [$out, $count] = $this->converter()->withImageLinks('keep')->convert('<a href="' . self::PATH . '"><img src="' . self::PATH . '"></a>', 'path2id', 'url');

        $this->assertSame('<a href="' . self::PATH . '"><img src="' . self::URL_HTML . '"></a>', $out);
        $this->assertSame(1, $count);
    }

    public function testAHyperlinkWithADomainAndAnUnknownPath(): void
    {
        [$out] = $this->converter()->withImageLinks('page')->convert('<a href="https://www.example.com/' . self::PATH . '">a</a> <a href="images/joomgallery/details/categorie1/none.jpg">b</a>', 'path2id', 'url');

        $this->assertSame('<a href="index.php?option=com_joomgallery&amp;view=image&amp;id=1">a</a> <a href="images/joomgallery/details/categorie1/none.jpg">b</a>', $out);
    }

    public function testAClassOfATagComesBackOnTheImg(): void
    {
        [$out] = $this->converter()->convert('{joomgallery:1 type=thumbnail width=100 class=border,shadow,bad!name}', 'id2path', 'auto', 'html');

        $this->assertSame('<img src="images/joomgallery/thumbnails/categorie1/cats-2_2_20261209.jpg" alt="cats-2_2_20261209" class="border shadow badname" width="100">', $out);
    }
}
