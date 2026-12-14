<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Catalog;

\defined('_JEXEC') || die;

/**
 * Lookup tables for JoomGallery 4 images: ID, file path and category.
 *
 * A file lives in images/joomgallery/<originals|details|thumbnails>/<category path>/<file name>.
 */
final class ImageCatalog
{
    /** Folder in images/joomgallery per image type, and the type name used in raw image URLs. */
    public const TYPES = [
        'originals'  => 'original',
        'details'    => 'detail',
        'thumbnails' => 'thumbnail',
    ];

    public const BASE = 'images/joomgallery';

    /** @var array<string, int> lower case "category path/file name" => image ID */
    private array $byPath = [];

    /** @var array<int, int[]> parent category ID => child category IDs */
    private array $children = [];

    /**
     * @param   array<int, array{id: int, catid: int, filename: string, published: int}>  $images
     * @param   array<int, array{id: int, parent_id: int, path: string}>                   $categories
     */
    public function __construct(private array $images, private array $categories)
    {
        foreach ($images as $image) {
            $path = $this->relativePath((int) $image['id']);

            if ($path !== null) {
                $this->byPath[strtolower($path)] = (int) $image['id'];
            }
        }

        foreach ($categories as $category) {
            $this->children[(int) $category['parent_id']][] = (int) $category['id'];
        }
    }

    public function has(int $id): bool
    {
        return isset($this->images[$id]);
    }

    /** @return array<int, array{id: int, catid: int, filename: string, published: int}> */
    public function images(): array
    {
        return $this->images;
    }

    /** Path of the file inside the type folder: "<category path>/<file name>". */
    public function relativePath(int $id): ?string
    {
        $image = $this->images[$id] ?? null;

        if ($image === null || $image['filename'] === '') {
            return null;
        }

        $catPath = trim((string) ($this->categories[(int) $image['catid']]['path'] ?? ''), '/');

        return ($catPath === '' ? '' : $catPath . '/') . $image['filename'];
    }

    /** Title of an image for an alt text; the file name without extension when there is no title. */
    public function titleOf(int $id): string
    {
        $image = $this->images[$id] ?? null;

        if ($image === null) {
            return '';
        }

        $title = trim((string) ($image['title'] ?? ''));

        return $title !== '' ? $title : pathinfo((string) $image['filename'], PATHINFO_FILENAME);
    }

    /** The category of an image as text: the path and the ID. */
    public function categoryLabel(int $catid): string
    {
        $path = trim((string) ($this->categories[$catid]['path'] ?? ''), '/');

        return $path === '' ? (string) $catid : $path . ' (' . $catid . ')';
    }

    /** Full path of the file for a folder (originals, details or thumbnails). */
    public function filePath(int $id, string $folder = 'details'): ?string
    {
        $relative = $this->relativePath($id);

        return $relative === null ? null : self::BASE . '/' . $folder . '/' . $relative;
    }

    /** The image for "<category path>/<file name>", as found in a link. */
    public function idForRelativePath(string $relative): int
    {
        return $this->byPath[strtolower(trim($relative, '/'))] ?? 0;
    }

    /**
     * IDs of the images in categories, optionally including all subcategories.
     *
     * @param   int[]  $categoryIds  Category IDs.
     * @param   bool   $subcats      Include all subcategories.
     *
     * @return  int[]
     */
    public function imageIdsInCategories(array $categoryIds, bool $subcats): array
    {
        $cats = [];

        foreach ($categoryIds as $id) {
            $this->collectCategories((int) $id, $subcats, $cats);
        }

        $ids = [];

        foreach ($this->images as $image) {
            if (isset($cats[(int) $image['catid']])) {
                $ids[] = (int) $image['id'];
            }
        }

        return $ids;
    }

    private function collectCategories(int $id, bool $subcats, array &$cats): void
    {
        if (isset($cats[$id])) {
            return;
        }

        $cats[$id] = true;

        if ($subcats) {
            foreach ($this->children[$id] ?? [] as $child) {
                $this->collectCategories($child, true, $cats);
            }
        }
    }
}
