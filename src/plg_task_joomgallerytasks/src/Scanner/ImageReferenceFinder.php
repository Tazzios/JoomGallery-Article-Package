<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Scanner;

\defined('_JEXEC') || die;

use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;

/**
 * Finds the JoomGallery images that a text uses: tags, links, URLs and file paths.
 */
final class ImageReferenceFinder
{
    /** Snippets that can be used to pre-filter rows in SQL. */
    public const NEEDLES = ['joomgallery', 'joomplu', '/image/'];

    public function __construct(private ImageCatalog $catalog)
    {
    }

    /**
     * @param   string  $text  Any text: HTML, JSON, plain text.
     *
     * @return  array{images: int[], categories: array<int, bool>}  Image IDs (unique, existing)
     *          and category IDs with true when the subcategories are included.
     */
    public function find(string $text): array
    {
        $images = [];
        $cats   = [];

        // JSON escapes slashes, and HTML escapes ampersands (once or twice)
        $text = str_replace('\\/', '/', $text);

        for ($i = 0; $i < 3 && strpos($text, '&amp;') !== false; $i++) {
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        // {joomgallery:ID ...} and {joomplu:ID ...}; the separator after the ID is a space, | or }
        if (preg_match_all('~\{(?:joomplu|joomgallery):(\d+)[\s|}]~', $text, $m)) {
            foreach ($m[1] as $id) {
                $images[(int) $id] = true;
            }
        }

        // <a href="joomgallery:ID"> and <a href="joomplulink:ID view=...">
        if (preg_match_all('~href\s*=\s*["\'](?:joomgallery|joomplulink):(\d+)~i', $text, $m)) {
            foreach ($m[1] as $id) {
                $images[(int) $id] = true;
            }
        }

        // {joomgallerycat:1,2 ...} and {joomplucat:1 ...}
        if (preg_match_all('~\{(?:joomplucat|joomgallerycat):(\d+(?:\s*,\s*\d+)*)([^}]*)\}~', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $subcats = (bool) preg_match('~(?:^|[\s|])subcats=1(?:[\s|]|$)~', $match[2]);

                foreach (preg_split('~\s*,\s*~', $match[1]) as $id) {
                    $cats[(int) $id] = ($cats[(int) $id] ?? false) || $subcats;
                }
            }
        }

        // URLs of the component: view=image (JoomGallery 4) or view=detail (JoomGallery 3) with an id.
        // A link to a category page does not show images, so it does not count.
        if (preg_match_all('~[^\s"\'<>]*[?&]option=com_joomgallery(?:&[^\s"\'<>]*)?~i', $text, $m)) {
            foreach ($m[0] as $url) {
                $this->fromUrl($url, $images);
            }
        }

        // SEF URLs in links and images: /image/ID or /image/ID-alias
        if (preg_match_all('~\b(?:href|src)\s*=\s*(["\'])(.*?)\1~is', $text, $m)) {
            foreach ($m[2] as $url) {
                if (preg_match('~/image/(\d+)(?:-|[/?#.]|$)~', $url, $n)) {
                    $images[(int) $n[1]] = true;
                }
            }
        }

        // Paths of image files: images/joomgallery/<originals|details|thumbnails>/<category path>/<file name>
        $folders = implode('|', array_keys(ImageCatalog::TYPES));

        if (preg_match_all('~images/joomgallery/(?:' . $folders . ')/([^\s"\'<>?#)]+)~i', $text, $m)) {
            foreach ($m[1] as $relative) {
                $id = $this->catalog->idForRelativePath(rawurldecode($relative));

                if ($id > 0) {
                    $images[$id] = true;
                }
            }
        }

        $ids = array_values(array_filter(array_keys($images), fn (int $id): bool => $this->catalog->has($id)));

        return ['images' => $ids, 'categories' => $cats];
    }

    /** Reads the image ID from one URL of the component. */
    private function fromUrl(string $url, array &$images): void
    {
        $query = (string) parse_url(str_replace('&amp;', '&', $url), PHP_URL_QUERY);
        parse_str($query, $q);

        $view = strtolower((string) ($q['view'] ?? ''));

        if ($view === 'image' || $view === 'detail') {
            $id = (int) ($q['id'] ?? $q['cid'] ?? 0);

            if ($id > 0) {
                $images[$id] = true;
            }
        }
    }
}
