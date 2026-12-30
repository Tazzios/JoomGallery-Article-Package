<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Converter;

\defined('_JEXEC') || die;

use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column;

/**
 * Converts links to JoomGallery images: file path to ID, or ID to file path.
 *
 * path2id: images/joomgallery/details/cat/file.jpg becomes
 *          index.php?option=com_joomgallery&view=image&format=raw&type=detail&id=N
 *          or, for an <img> element in HTML, the tag {joomgallery:N type=detail}.
 * id2path: the raw image URL becomes the file path again.
 *
 * Where the tag is allowed:
 *   - target "auto": a tag for <img> elements in free HTML text, a URL everywhere else (image fields, media fields, JSON).
 *   - target "url":  always a URL.
 *   - target "tag":  only <img> elements in HTML; a field that cannot hold a tag is left alone and counted as skipped.
 *
 * The alt text of an <img> element that is converted: to an ID or URL it becomes the title of the image
 * (an existing alt text is always replaced); to a path only an alt text that is a reference (joomgallery:12,
 * joomplu:12) becomes the title, a text written by a person stays.
 *
 * An image or media field (the intro image) holds a path or URL: a path becomes a URL with the ID, never a tag.
 * The media field suffix (path#joomlaImage://local-images/...?width=..&height=..) is removed when a path becomes a
 * URL (it names the old file); it is never converted itself and not touched in the other direction.
 *
 * id2path also turns image tags into an <img> with the file path (the type decides the folder, alt is the title,
 *          width and height are kept, align/float become a style). Category tags have no path: they are left alone
 *          and counted (notes()), like tags of an unknown image and options that an <img> cannot hold.
 *
 * jg3tojg4: JoomGallery 3 tags and URLs become the JoomGallery 4 ones, with the same IDs ({joomplu:12} to
 *           {joomgallery:12}, {joomplucat:3} to {joomgallerycat:3}, joomplulink:12 to joomgallery:12,
 *           view=detail to view=image, catid to id, cid to id, type thumb/img/orig to thumbnail/detail/original).
 *
 * Pure text in, text out: nothing here touches a database.
 */
final class LinkConverter
{
    public const PATH2ID = 'path2id';
    public const ID2PATH = 'id2path';
    public const JG3TOJG4 = 'jg3tojg4';

    /** What id2path does with hyperlinks (a href) to an image: leave them, remove the a element, or link to the file. */
    public const LINKS_KEEP   = 'keep';
    public const LINKS_REMOVE = 'remove';
    public const LINKS_DIRECT = 'direct';
    public const AUTO    = 'auto';
    public const URL     = 'url';
    public const TAG     = 'tag';

    /** What happened that is not a conversion, per convert() call; see notes(). */
    private array $notes = ['category_tags' => [], 'unknown' => [], 'options_not_kept' => 0, 'jg3_unsupported' => 0];

    private string $linkMode = self::LINKS_KEEP;

    /** path2id, a hyperlink to an image file: page (default: the JoomGallery page of the image), file (the URL with the ID) or keep (leave it). */
    private string $imageLinks = 'page';

    public function __construct(private ImageCatalog $catalog)
    {
    }

    /** Sets what path2id does with a hyperlink to an image file: 'page' (default), 'file' or 'keep'. */
    public function withImageLinks(string $mode): self
    {
        $this->imageLinks = \in_array($mode, ['file', 'keep'], true) ? $mode : 'page';

        return $this;
    }

    /** Sets what id2path does with hyperlinks to an image: LINKS_KEEP (default), LINKS_REMOVE or LINKS_DIRECT. */
    public function withLinkMode(string $mode): self
    {
        $this->linkMode = \in_array($mode, [self::LINKS_REMOVE, self::LINKS_DIRECT], true) ? $mode : self::LINKS_KEEP;

        return $this;
    }

    /**
     * What the last conversions left alone or lost, then cleared: the category tags (no path possible), the tags of an
     * image that does not exist, and the number of tags with options that an <img> cannot hold.
     *
     * @return  array{category_tags: string[], unknown: string[], options_not_kept: int, jg3_unsupported: int}
     */
    public function notes(): array
    {
        $notes       = $this->notes;
        $this->notes = ['category_tags' => [], 'unknown' => [], 'options_not_kept' => 0, 'jg3_unsupported' => 0];

        return $notes;
    }

    /**
     * What a value is: JSON, free HTML text (also a text with a tag) or a plain path/URL.
     */
    public static function detectKind(string $text): string
    {
        $trim = trim($text);

        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[') && \is_array(json_decode($trim, true))) {
            return Column::KIND_JSON;
        }

        return preg_match('~[<{]~', $trim) ? Column::KIND_HTML : Column::KIND_PATH;
    }

    /**
     * @param   string  $text       The value.
     * @param   string  $transformation  path2id, id2path or jg3tojg4.
     * @param   string  $target     auto, url or tag.
     * @param   string  $kind       A Column::KIND_ constant; auto: look at the value.
     *
     * @return  array{0: string, 1: int, 2: int}  The new text, the number of conversions and
     *          the number of links that were left alone because the field cannot hold a tag.
     */
    public function convert(string $text, string $transformation, string $target = self::AUTO, string $kind = Column::KIND_AUTO): array
    {
        if ($kind === Column::KIND_AUTO) {
            $kind = self::detectKind($text);
        }

        if ($transformation === self::JG3TOJG4 && $kind !== Column::KIND_JSON) {
            return $this->jg3ToJg4($text);
        }

        if ($kind === Column::KIND_JSON) {
            return $this->convertJson($text, $transformation, $target);
        }

        if ($transformation === self::ID2PATH) {
            if ($kind !== Column::KIND_HTML) {
                // A path or media field cannot hold a tag
                return $this->idToPath($text, $this->countImageTags($text));
            }

            // Hyperlinks first; the ones that are kept are put aside so that the rest does not touch them
            $masks = [];
            [$text, $links] = $this->hyperlinks($text, $masks);
            [$text, $tags] = $this->tagsToImg($this->altTexts($text, self::ID2PATH));
            [$text, $urls, $skip] = $this->idToPath($text);

            return [strtr($text, $masks), $tags + $links + $urls, $skip];
        }

        // An image or media field (the intro image) always gets the URL with the ID, whatever is chosen for free text
        if ($kind === Column::KIND_PATH) {
            return $this->pathToUrl($text, '&');
        }

        // Hyperlinks to the page of the image (when chosen) are set first and put aside
        $masks = [];
        [$text, $pages] = $this->linksToPages($text, $masks);

        if ($target === self::URL) {
            [$text, $urls, $skip] = $this->pathToUrl($this->altTexts($text, self::PATH2ID), '&amp;');

            return [strtr($text, $masks), $urls + $pages, $skip];
        }

        // Free text, target tag (auto is the same): an img becomes a tag, other paths a URL
        [$text, $tags]       = $this->imgToTag($text);
        [$text, $urls, $skip] = $this->pathToUrl($text, '&amp;');

        return [strtr($text, $masks), $tags + $urls + $pages, $skip];
    }

    /** The type values of JoomGallery 3 and the ones that JoomGallery 4 knows. */
    private const JG3_TYPES = ['thumb' => 'thumbnail', 'thumbnail' => 'thumbnail', 'img' => 'detail', 'image' => 'detail', 'detail' => 'detail', 'orig' => 'original', 'original' => 'original'];

    /**
     * JoomGallery 3 tags and URLs to JoomGallery 4, IDs unchanged.
     *
     * @return  array{0: string, 1: int, 2: int}
     */
    private function jg3ToJg4(string $text): array
    {
        $count = 0;

        // {joomplu:12 type=thumb ...} and {joomplucat:3 ...}
        $text = preg_replace_callback('~\{(joomplucat|joomplu):(\d[^}]*)\}~i', function (array $m) use (&$count): string {
            $count++;
            $this->notes['jg3_unsupported'] += preg_match_all('~(?<=[\s|])adjust=~i', $m[2]);
            $name = strtolower($m[1]) === 'joomplucat' ? 'joomgallerycat' : 'joomgallery';
            $rest = preg_replace_callback('~(?<=[\s|])type=([A-Za-z]+)~', static fn (array $t): string => 'type=' . (self::JG3_TYPES[strtolower($t[1])] ?? $t[1]), $m[2]);

            return '{' . $name . ':' . $rest . '}';
        }, $text);

        // <a href="joomplulink:12 ..."> and <a href="joomplu:12 type=orig|catlink=1">
        $link = function (string $prefix, string $id, string $rest) use (&$count): string {
            $count++;
            [$name, $options, $unsupported] = $this->legacyLinkOptions($rest);
            $this->notes['jg3_unsupported'] += $unsupported;

            return $prefix . $name . ':' . $id . $options;
        };
        $text = preg_replace_callback('~\bjoomplulink:(\d+)([^"\'<>}]*)~i', static fn (array $m): string => $link('', $m[1], $m[2]), $text);
        $text = preg_replace_callback('~(href=["\'])joomplu:(\d+)([^"\'<>}]*)~i', static fn (array $m): string => $link($m[1], $m[2], $m[3]), $text);
        // <img alt="joomplu:12">
        $text = preg_replace_callback('~(alt=["\'])joomplu:(\d+)~i', function (array $m) use (&$count): string {
            $count++;

            return $m[1] . 'joomgallery:' . $m[2];
        }, $text);

        // index.php?option=com_joomgallery&... in the form of JoomGallery 3
        return [preg_replace_callback('~index\.php\?[^\s"\'<>#]+~i', function (array $m) use (&$count): string {
            $amp   = str_contains($m[0], '&amp;') ? '&amp;' : '&';
            $query = str_replace(['&amp;amp;', '&amp;'], '&', substr($m[0], \strlen('index.php?')));

            parse_str($query, $q);

            if (strtolower((string) ($q['option'] ?? '')) !== 'com_joomgallery') {
                return $m[0];
            }

            $view = strtolower((string) ($q['view'] ?? ''));
            $new  = $q;

            if ($view === 'detail') {
                $new['view'] = 'image';
                unset($new['catid']);
            }
            elseif ($view === 'category' && isset($q['catid']) && !isset($q['id'])) {
                $new['id'] = $q['catid'];
                unset($new['catid']);
            }
            elseif ($view === 'image' && isset($q['cid']) && !isset($q['id'])) {
                $new['id'] = $q['cid'];
            }

            if (isset($new['cid'], $new['id'])  ) {
                unset($new['cid']);
            }

            if (isset($new['controller']) && strtolower((string) $new['controller']) === 'images') {
                unset($new['controller']);
            }

            if (isset($new['type'], self::JG3_TYPES[strtolower((string)$new['type'])])   ) {
                $new['type'] = self::JG3_TYPES[strtolower((string) $new['type'])];
            }

            if ($new === $q) {
                return $m[0];
            }

            $count++;

            // Same order as JoomGallery 4 writes it: option, view, format, type, id, then the rest
            $ordered = [];

            foreach (['option', 'view', 'format', 'type', 'id'] as $key) {
                if (isset($new[$key])) {
                    $ordered[$key] = $new[$key];
                }
            }

            $ordered += $new;

            return 'index.php?' . implode($amp, array_map(static fn ($k, $v): string => $k . '=' . $v, array_keys($ordered), $ordered));
        }, $text), $count, 0];
    }

    /**
     * The options of a JoomGallery 3 link (joomplulink:12 view=category, joomplu:12 type=orig|catlink=1) for JoomGallery 4:
     * view=category becomes a category link, the type stays when it is thumbnail or original (the detail page is the default),
     * the other options stay (catlink is read by the content plugin when it accepts legacy tags).
     * adjust has no equivalent in JoomGallery 4: it stays and is counted in notes() as jg3_unsupported.
     *
     * @return  array{0: string, 1: string, 2: int} Link name (joomgallery or joomgallerycat), the options with a space in front, options without equivalent.
     */
    private function legacyLinkOptions(string $rest): array
    {
        $category = false;
        $unsupported = 0;
        $keep        = [];

        foreach (preg_split('~[|\s]+~', trim($rest), -1, PREG_SPLIT_NO_EMPTY) as $option) {
            [$key, $value] = array_pad(explode('=', $option, 2), 2, '');
            $key   = strtolower($key);
            $value = strtolower($value);

            if ($key === 'view') {
                $category = $category || $value === 'category';
            }
            elseif ($key === 'type') {
                $type = self::JG3_TYPES[$value] ?? null;

                if ($type === 'thumbnail' || $type === 'original') {
                    $keep[] = 'type=' . $type;
                }
            }
            else {
                $unsupported += $key === 'adjust' ? 1 : 0;
                $keep[]       = $option;
            }
        }

        if ($category) {
            return ['joomgallerycat', '', $unsupported];
        }

        return ['joomgallery', $keep ? ' ' . implode(' ', $keep) : '', $unsupported];
    }

    private function convertJson(string $text, string $transformation, string $target): array
    {
        $data = json_decode($text, true);

        if (!\is_array($data)) {
            return [$text, 0, 0];
        }

        $count = 0;
        $skip  = 0;
        $walk  = function (mixed $value) use (&$walk, &$count, &$skip, $transformation, $target): mixed {
            if (\is_array($value)) {
                return array_map($walk, $value);
            }

            if (!\is_string($value)) {
                return $value;
            }

            // Strings inside JSON: a path or URL, or text with HTML
            [$new, $c, $s] = $this->convert($value, $transformation, $target);
            $count += $c;
            $skip  += $s;

            return $new;
        };

        $new = $walk($data);

        return $count === 0 ? [$text, 0, $skip] : [json_encode($new), $count, $skip];
    }

    /**
     * Sets the alt text of the <img> elements that will be converted (see the class description).
     */
    private function altTexts(string $text, string $transformation): string
    {
        return preg_replace_callback('~<img\b[^>]*>~i', function (array $m) use ($transformation): string {
            $img = $m[0];

            if (!preg_match('~\bsrc\s*=\s*(["\'])(.*?)\1~is', $img, $src) || !preg_match('~\balt\s*=\s*(["\'])(.*?)\1~is', $img, $alt)) {
                return $img;
            }

            $id = $transformation === self::ID2PATH ? $this->idFromRawUrl($src[2]) : $this->idFromPath($src[2]);

            if ($id === 0) {
                return $img;
            }

            // To a path: only an alt text that is a reference is replaced
            if ($transformation === self::ID2PATH && !preg_match('~^\s*(?:joomgallery|joomplu):\d+\s*$~i', html_entity_decode($alt[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
                return $img;
            }

            $title = $this->catalog->titleOf($id);

            if ($title === '') {
                return $img;
            }

            $new = 'alt=' . $alt[1] . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $alt[1];

            return str_replace($alt[0], $new, $img);
        }, $text);
    }

    /** ID of the image that a file path in a src points to, 0 when it is not a gallery image. */
    private function idFromPath(string $src): int
    {
        if (!preg_match('~' . $this->pathPattern() . '~i', $src, $m)) {
            return 0;
        }

        return $this->catalog->idForRelativePath(rawurldecode($m[2]));
    }

    /** ID of the image that a raw image URL in a src points to, 0 when it is not one. */
    private function idFromRawUrl(string $src): int
    {
        if (!preg_match('~index\.php\?[^\s"\'<>#]+~i', $src, $m)) {
            return 0;
        }

        parse_str(str_replace(['&amp;amp;', '&amp;'], '&', substr($m[0], \strlen('index.php?'))), $q);

        if (strtolower((string) ($q['option'] ?? '')) !== 'com_joomgallery' || strtolower((string) ($q['view'] ?? '')) !== 'image' || strtolower((string) ($q['format'] ?? '')) !== 'raw') {
            return 0;
        }

        $id = (int) ($q['id'] ?? 0);

        return $this->catalog->has($id) ? $id : 0;
    }

    /** Path regex, without the media suffix and not as the end of a longer name (local-images/joomgallery/...). */
    private function pathPattern(): string
    {
        return '(?<![\w\-.])(?:/?)images/joomgallery/(' . implode('|', array_keys(ImageCatalog::TYPES)) . ')/([^\s"\'<>?#)]+)';
    }

    private function countPaths(string $text): int
    {
        $count = 0;

        preg_match_all('~' . $this->pathPattern() . '~i', $text, $m, PREG_SET_ORDER);

        foreach ($m as $match) {
            if ($this->catalog->idForRelativePath(rawurldecode($match[2])) > 0) {
                $count++;
            }
        }

        return $count;
    }

    /** @return array{0: string, 1: int, 2: int} */
    private function pathToUrl(string $text, string $amp): array
    {
        $count = 0;

        $text = preg_replace_callback(
            '~' . $this->pathPattern() . '(?:#joomlaImage://[^\s"\'<>]*)?~i',
            function (array $m) use (&$count, $amp): string {
                $id = $this->catalog->idForRelativePath(rawurldecode($m[2]));

                if ($id === 0) {
                    return $m[0];
                }

                $count++;

                $type = ImageCatalog::TYPES[strtolower($m[1])];

                // Plain ampersands are an image or media field: the value the "Choose from JoomGallery" button of the
                // Article Package stores (id before type). In text the type comes before the id.
                if ($amp === '&') {
                    return 'index.php?option=com_joomgallery&view=image&format=raw&id=' . $id . '&type=' . $type;
                }

                return 'index.php?option=com_joomgallery' . $amp . 'view=image' . $amp . 'format=raw' . $amp . 'type=' . $type . $amp . 'id=' . $id;
            },
            $text
        );

        return [$text, $count, 0];
    }

    /** @return array{0: string, 1: int} */
    private function imgToTag(string $text): array
    {
        $count = 0;

        $text = preg_replace_callback(
            '~<img\b[^>]*?\bsrc\s*=\s*(["\'])' . $this->pathPattern() . '\1[^>]*>~i',
            function (array $m) use (&$count): string {
                $id = $this->catalog->idForRelativePath(rawurldecode($m[3]));

                if ($id === 0) {
                    return $m[0];
                }

                $count++;

                return '{joomgallery:' . $id . ' type=' . ImageCatalog::TYPES[strtolower($m[2])] . $this->sizeOptions($m[0]) . $this->classOption($m[0]) . '}';
            },
            $text
        );

        return [$text, $count];
    }

    /**
     * The width and height of an <img> as tag options ( width=299 height=346): from the attributes, else from the
     * style. A number is pixels; px and % are kept, other units are ignored. These are the size options of the JoomGallery 4 tag.
     */
    private function sizeOptions(string $img): string
    {
        $out = '';

        foreach (['width', 'height'] as $key) {
            $value = '';

            if (preg_match('~\s' . $key . '\s*=\s*(["\'])\s*(\d+(?:\.\d+)?)\s*(px|%)?\s*\1~i', $img, $a)) {
                $value = $a[2] . (strtolower($a[3] ?? '') === '%' ? '%' : '');
            }
            elseif (preg_match('~\sstyle\s*=\s*(["\'])[^"\']*?(?<![\w-])' . $key . '\s*:\s*(\d+(?:\.\d+)?)\s*(px|%)[^"\']*\1~i', $img, $a)) {
                $value = $a[2] . ($a[3] === '%' ? '%' : '');
            }

            if ($value !== '') {
                $out .= ' ' . $key . '=' . $value;
            }
        }

        return $out;
    }

    /**
     * The class of an <img> as the tag option class=a,b. The tag only keeps letters, digits, hyphens and underscores,
     * and separates the classes with a comma because a space separates the options.
     */
    private function classOption(string $img): string
    {
        if (!preg_match('~\sclass\s*=\s*(["\'])(.*?)\1~is', $img, $a)) {
            return '';
        }

        $classes = [];

        foreach (preg_split('~\s+~', trim($a[2]), -1, PREG_SPLIT_NO_EMPTY) as $class) {
            $class = preg_replace('~[^A-Za-z0-9_-]~', '', $class);

            if ($class !== '' && !\in_array($class, $classes, true)) {
                $classes[] = $class;
            }
        }

        return $classes ? ' class=' . implode(',', $classes) : '';
    }

    private const TAG_FOLDERS = ['thumb' => 'thumbnails', 'thumbnail' => 'thumbnails', 'img' => 'details', 'image' => 'details', 'detail' => 'details', 'orig' => 'originals', 'original' => 'originals'];

    private function countImageTags(string $text): int
    {
        return (int) preg_match_all('~\{(?:joomgallery|joomplu):\d+[^}]*\}~i', $text);
    }

    /**
     * {joomgallery:12 type=thumb width=100 align=right} becomes an <img> with the file path. Category tags, tags of an
     * unknown image and of a type without a folder are left alone and noted.
     *
     * @return array{0: string, 1: int}
     */
    private function tagsToImg(string $text): array
    {
        $count = 0;

        $text = preg_replace_callback('~\{(joomgallerycat|joomplucat):[^}]*\}~i', function (array $m): string {
            $this->notes['category_tags'][] = $m[0];

            return $m[0];
        }, $text);

        $text = preg_replace_callback('~\{(?:joomgallery|joomplu):(\d+)([^}]*)\}~i', function (array $m) use (&$count): string {
            $id      = (int) $m[1];
            $options = [];
            $lost    = false;

            foreach (preg_split('~[\s|]+~', trim($m[2]), -1, PREG_SPLIT_NO_EMPTY) as $token) {
                [$key, $value] = array_pad(explode('=', $token, 2), 2, '');
                $key = strtolower($key);

                if (\in_array($key, ['type', 'width', 'height', 'align', 'float', 'class'], true) && $value !== '') {
                    $options[$key] = $value;
                }
                else {
                    $lost = true;
                }
            }

            $folder = self::TAG_FOLDERS[strtolower($options['type'] ?? 'detail')] ?? null;
            $path   = $folder === null ? null : $this->catalog->filePath($id, $folder);

            if ($path === null) {
                $this->notes['unknown'][] = $m[0];

                return $m[0];
            }

            $count++;

            if ($lost) {
                $this->notes['options_not_kept']++;
            }

            $img = '<img src="' . htmlspecialchars($path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt="' . htmlspecialchars($this->catalog->titleOf($id), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';

            if (isset($options['class'])) {
                $classes = array_unique(array_filter(array_map(static fn (string $c): string => (string) preg_replace('~[^A-Za-z0-9_-]~', '', $c), preg_split('~[,;]+~', $options['class'], -1, PREG_SPLIT_NO_EMPTY))));

                if ($classes) {
                    $img .= ' class="' . implode(' ', $classes) . '"';
                }
            }

            foreach (['width', 'height'] as $size) {
                if (isset($options[$size]) && preg_match('~^\d+(?:\.\d+)?%?$~', $options[$size])) {
                    $img .= ' ' . $size . '="' . $options[$size] . '"';
                }
            }

            $side = strtolower($options['align'] ?? $options['float'] ?? '');

            if (\in_array($side, ['left', 'right'], true)) {
                $img .= ' style="float:' . $side . ';"';
            }
            elseif ($side === 'center') {
                $img .= ' style="display:block;margin-left:auto;margin-right:auto;"';
            }
            elseif (isset($options['align']) || isset($options['float'])) {
                $this->notes['options_not_kept']++;
            }

            return $img . '>';
        }, $text);

        return [$text, $count];
    }

    /**
     * path2id with the option page or keep: <a href="images/joomgallery/details/cat/file.jpg"> goes to the page of the image,
     * index.php?option=com_joomgallery&view=image&id=N (page), or stays as it is (keep). The opening tag is put aside (see $masks) so that the rest of
     * the conversion does not change the href again; what is inside the link is converted as usual.
     *
     * @param   array<string, string>  $masks  Placeholder => the new opening tag; put back by the caller.
     *
     * @return  array{0: string, 1: int}
     */
    private function linksToPages(string $text, array &$masks): array
    {
        if ($this->imageLinks === 'file') {
            return [$text, 0]; // the file URL comes from the normal conversion
        }

        $count = 0;

        $text = preg_replace_callback('~(<a\b[^>]*?\bhref\s*=\s*(["\']))(.*?)(\2[^>]*>)~is', function (array $m) use (&$count, &$masks): string {
            $id = $this->idFromPath($m[3]);

            if ($id === 0) {
                return $m[0];
            }

            $key = "\x01JGP" . \count($masks) . "\x01";

            if ($this->imageLinks === 'keep') {
                $masks[$key] = $m[0];

                return $key;
            }

            $count++;

            $masks[$key] = $m[1] . 'index.php?option=com_joomgallery&amp;view=image&amp;id=' . $id . $m[4];

            return $key;
        }, $text);

        return [$text, $count];
    }

    /**
     * Hyperlinks to an image: <a href="joomgallery:12">, joomplulink:12, or a link to the page or the raw file of the
     * image (index.php?option=com_joomgallery&view=image&id=12). Depending on the link mode they are kept, the a
     * element is removed (its content stays), or the link goes straight to the file of the detail image.
     *
     * @param   string                $text    The text.
     * @param   array<string, string> $masks   Placeholder => original, for the links that are kept; put back by the caller.
     *
     * @return  array{0: string, 1: int}
     */
    private function hyperlinks(string $text, array &$masks): array
    {
        $count = 0;

        $text = preg_replace_callback('~<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>~is', function (array $m) use (&$count, &$masks): string {
            $id = $this->imageIdOfHref($m[2]);

            if ($id === 0) {
                return $m[0];
            }

            if ($this->linkMode === self::LINKS_REMOVE) {
                $count++;

                return $m[3];
            }

            if ($this->linkMode === self::LINKS_DIRECT) {
                $path = $this->catalog->filePath($id, 'details');

                if ($path !== null) {
                    $count++;

                    return str_replace($m[1] . $m[2] . $m[1], $m[1] . htmlspecialchars($path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $m[1], $m[0]);
                }
            }

            // Kept: only the opening tag (with the href) is put aside, an img inside is still converted
            $key         = "\x01JGL" . \count($masks) . "\x01";
            $masks[$key] = substr($m[0], 0, \strlen($m[0]) - \strlen($m[3]) - 4);

            return $key . $m[3] . '</a>';
        }, $text);

        return [$text, $count];
    }

    /** The image a hyperlink points to, 0 when it is not a link to an existing JoomGallery image. */
    private function imageIdOfHref(string $href): int
    {
        $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('~^\s*(?:joomgallery|joomplulink):(\d+)~i', $href, $m)) {
            return $this->catalog->has((int) $m[1]) ? (int) $m[1] : 0;
        }

        if (!preg_match('~index\.php\?([^\s"\'<>#]+)~i', $href, $m)) {
            return 0;
        }

        parse_str($m[1], $q);

        if (strtolower((string) ($q['option'] ?? '')) !== 'com_joomgallery' || !\in_array(strtolower((string) ($q['view'] ?? '')), ['image', 'detail'], true)) {
            return 0;
        }

        $id = (int) ($q['id'] ?? 0);

        return $this->catalog->has($id) ? $id : 0;
    }
    /** @return array{0: string, 1: int, 2: int} */
    private function idToPath(string $text, int $skipped = 0): array
    {
        $count = 0;
        $types = array_flip(ImageCatalog::TYPES);

        // The raw image URL, with & or &amp; (or &amp;amp;) between the parameters; it ends before a # (the media suffix)
        $text = preg_replace_callback(
            '~index\.php\?[^\s"\'<>#]+~i',
            function (array $m) use (&$count, $types): string {
                $query = str_replace(['&amp;amp;', '&amp;'], '&', substr($m[0], \strlen('index.php?')));
                parse_str($query, $q);

                if (strtolower((string) ($q['option'] ?? '')) !== 'com_joomgallery'
                    || strtolower((string) ($q['view'] ?? '')) !== 'image'
                    || strtolower((string) ($q['format'] ?? '')) !== 'raw') {
                    return $m[0];
                }

                $id     = (int) ($q['id'] ?? 0);
                $folder = $types[strtolower((string) ($q['type'] ?? 'detail'))] ?? null;
                $path   = $folder === null ? null : $this->catalog->filePath($id, $folder);

                if ($path === null) {
                    return $m[0];
                }

                $count++;

                return $path;
            },
            $text
        );

        return [$text, $count, $skipped];
    }
}
