<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Task;

\defined('_JEXEC') || die;

use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\SqlBuilder;
use Tazzios\Plugin\Task\JoomGalleryTasks\Scanner\UsageScanner;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ContentSource;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ImageStore;

/**
 * Unpublishes the published images that are not used anywhere in the scanned part of the database.
 * A dry run only counts; nothing is written.
 *
 * Optional filters for the images that may be unpublished: categories (with or without their subcategories) and a
 * minimum age in days (creation date of the image). The scan for where images are used always covers everything.
 */
final class UnpublishUnusedTask
{
    /** Images listed in the log. */
    public const MAX_LIST = 25;

    public function __construct(
        private ContentSource $source,
        private ImageStore $images
    ) {
    }

    /**
     * @param   array{scope: string, extra_columns: string[], exclude_tables: string[], dry_run: bool, categories?: int[], subcats?: bool, min_age?: int, now?: int}  $options
     * @param   ?callable  $beforeWrite  Called with the result before anything is unpublished; throw to stop.
     *
     * @return  array{
     *     report: array{rows: array<int, array<string, string>>, total: int},
     *     ok: bool, error: string, columns: int, rows: int, images: int, used: int, unused: int[], unpublished: int,
     *     per_column: array<string, int>, unused_list: array<int, array{id: int, title: string}>, used_places: array<int, string[]>
     * }
     */
    public function run(array $options, ?callable $beforeWrite = null): array
    {
        $catalog = new ImageCatalog($this->images->images(), $this->images->categories());
        $columns = $this->source->columns($options['scope'], $options['extra_columns'], $options['exclude_tables']);

        $categories = array_values(array_filter(array_map('intval', (array) ($options['categories'] ?? []))));
        $subcats    = !empty($options['subcats']);
        $minAge     = max(0, (int) ($options['min_age'] ?? 0));
        $latest     = (int) ($options['now'] ?? time()) - $minAge * 86400;
        $inScope    = $categories ? array_flip($catalog->imageIdsInCategories($categories, $subcats)) : null;
        $scope      = [];

        foreach ($catalog->images() as $image) {
            if ($inScope === null || isset($inScope[(int) $image['id']])) {
                $scope[] = $image;
            }
        }

        // Old enough: created at least $minAge days ago (an image without a date is not old enough)
        $oldEnough = static function (array $image) use ($minAge, $latest): bool {
            if ($minAge === 0) {
                return true;
            }

            $time = strtotime((string) ($image['created'] ?? '') . ' UTC');

            return $time !== false && $time <= $latest;
        };

        $result = [
            'ok' => true, 'error' => '', 'columns' => \count($columns), 'rows' => 0,
            'filters' => ['categories' => array_map(static fn (int $id): string => $catalog->categoryLabel($id), $categories), 'subcats' => $subcats, 'min_age' => $minAge],
            'too_new' => 0,
            'images' => \count($scope), 'used' => 0, 'unused' => [], 'unpublished' => 0,
            'per_column' => [], 'unused_list' => [], 'used_places' => [], 'report' => ['rows' => [], 'total' => 0],
        ];

        // Without anything scanned every image looks unused: never go on in that case
        if ($columns === []) {
            return ['ok' => false, 'error' => 'no_columns'] + $result;
        }

        $usage = (new UsageScanner($this->source, $catalog))->scan($columns);

        $result['rows'] = $usage['rows'];
        $result['used'] = \count($usage['used']);
        $result['per_column'] = $usage['per_column'];
        $result['used_places'] = \array_slice($usage['used'], 0, self::MAX_LIST, true);

        foreach ($scope as $image) {
            if ((int) $image['published'] !== 1 || isset($usage['used'][(int) $image['id']])) {
                continue;
            }

            if (!$oldEnough($image)) {
                $result['too_new']++;
            }
            else {
                $result['unused'][] = (int) $image['id'];

                if (\count($result['unused_list']) < self::MAX_LIST) {
                    $result['unused_list'][] = ['id' => (int) $image['id'], 'title' => (string) ($image['title'] ?? '')];
                }
            }
        }

        $unusedFlip = array_flip($result['unused']);
        $reportMax  = $options['dry_run'] ? max(0, (int) ($options['report_max'] ?? 0)) : PHP_INT_MAX; // a run that writes lists every image (the undo SQL)

        foreach ($scope as $image) {
            $id     = (int) $image['id'];
            $unused = isset($unusedFlip[$id]);
            $action = $unused ? ($options['dry_run'] ? 'would_unpublish' : 'unpublished') : 'kept';

            $result['report']['total']++;

            if (\count($result['report']['rows']) < $reportMax) {
                $result['report']['rows'][] = [
                    'image_id'  => (string) $id,
                    'title'     => (string) ($image['title'] ?? ''),
                    'category'  => $catalog->categoryLabel((int) $image['catid']),
                    'status'    => $unused ? 'unused' : ((int) $image['published'] !== 1 ? 'unpublished' : (isset($usage['used'][$id]) ? 'used' : 'too_new')),
                    'found'     => implode(' | ', $usage['used'][$id] ?? []),
                    'action'    => $action,
                    'sql'       => $unused ? self::publishSql((string) ($options['db_prefix'] ?? '#__'), $id, 0) : '',
                    'undo_sql'  => $unused ? self::publishSql((string) ($options['db_prefix'] ?? '#__'), $id, 1) : '',
                ];
            }
        }

        if ($options['dry_run'] || $result['unused'] === []) {
            return $result;
        }

        if ($beforeWrite !== null) {
            $beforeWrite($result);
        }

        $this->images->unpublish($result['unused']);
        $result['unpublished'] = \count($result['unused']);

        return $result;
    }

    private static function publishSql(string $prefix, int $id, int $state): string
    {
        return 'UPDATE ' . SqlBuilder::name($prefix . 'joomgallery') . ' SET ' . SqlBuilder::name('published') . ' = ' . $state . ' WHERE ' . SqlBuilder::name('id') . ' = ' . $id . ';';
    }
}
