<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Scanner;

\defined('_JEXEC') || die;

use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ContentSource;

/**
 * Finds out which JoomGallery images are used in the chosen part of the database.
 * Only reads.
 */
final class UsageScanner
{
    private const MAX_SAMPLES = 3;

    public function __construct(private ContentSource $source, private ImageCatalog $catalog)
    {
    }

    /**
     * @param   \Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column[]  $columns  The columns to scan.
     *
     * @return  array{used: array<int, string[]>, columns: int, rows: int, per_column: array<string, int>}
     *          used: image ID => places where it is used (a few samples, as table.column#key).
     */
    public function scan(array $columns): array
    {
        $finder  = new ImageReferenceFinder($this->catalog);
        $used    = [];
        $rows    = 0;
        $catUsed = [];
        $perColumn = [];

        foreach ($columns as $column) {
            foreach ($this->source->rows($column, ImageReferenceFinder::NEEDLES) as [$key, $text]) {
                $rows++;
                $perColumn[$column->label()] = ($perColumn[$column->label()] ?? 0) + 1;
                $found = $finder->find((string) $text);
                $where = $column->label() . '#' . $key;

                foreach ($found['images'] as $id) {
                    $used[$id][] = $where;
                }

                foreach ($found['categories'] as $catId => $subcats) {
                    foreach ($this->catalog->imageIdsInCategories([$catId], $subcats) as $id) {
                        $catUsed[$id][] = $where;
                    }
                }
            }
        }

        // Images that are shown through a category tag count as used, too
        foreach ($catUsed as $id => $places) {
            $used[$id] = array_merge($used[$id] ?? [], $places);
        }

        foreach ($used as $id => $places) {
            $used[$id] = \array_slice(array_values(array_unique($places)), 0, self::MAX_SAMPLES);
        }

        return ['used' => $used, 'columns' => \count($columns), 'rows' => $rows, 'per_column' => $perColumn];
    }
}
