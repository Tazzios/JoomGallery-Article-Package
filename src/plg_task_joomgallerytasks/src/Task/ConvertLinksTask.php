<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Task;

\defined('_JEXEC') || die;

use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ImageCatalog;
use Tazzios\Plugin\Task\JoomGalleryTasks\Converter\LinkConverter;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\SqlBuilder;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ContentSource;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Excerpt;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ImageStore;

/**
 * Converts image links in the chosen columns: path to ID, or ID to path.
 * A report-only run only counts and shows examples; nothing is written. A run that writes first hands the complete
 * result (with the SQL to undo every change) to the callback, and only changes the database when that did not fail.
 */
final class ConvertLinksTask
{
    public const MAX_SAMPLES = 5;

    public function __construct(
        private ContentSource $source,
        private ImageStore $images
    ) {
    }

    /**
     * @param   array{scope: string, extra_columns: string[], exclude_tables: string[], transformation: string, target: string, dry_run: bool}  $options
     * @param   ?callable  $beforeWrite  Called with the result before the first change is written; throw to stop.
     *
     * @return  array{
     *     report: array{rows: array<int, array<string, string>>, total: int},
     *     ok: bool, error: string, columns: int, skipped: string[], rows: int, changed_rows: int, changed_columns: int,
     *     links: int, skipped_tag: int,
     *     per_column: array<string, array{rows: int, changed: int, links: int, skipped_tag: int, samples: array<int, array{key: string, before: string, after: string}>}>
     * }
     */
    public function run(array $options, ?callable $beforeWrite = null): array
    {
        $catalog   = new ImageCatalog($this->images->images(), $this->images->categories());
        $converter = (new LinkConverter($catalog))->withLinkMode((string) ($options['links'] ?? LinkConverter::LINKS_KEEP))->withImageLinks((string) ($options['image_links'] ?? 'page'));
        $columns   = $this->source->columns($options['scope'], $options['extra_columns'], $options['exclude_tables']);

        $result = [
            'ok' => true, 'error' => '', 'columns' => 0, 'skipped' => [], 'rows' => 0, 'changed_rows' => 0,
            'changed_columns' => 0, 'links' => 0, 'skipped_tag' => 0, 'category_tags' => 0, 'unknown_tags' => 0, 'options_not_kept' => 0, 'jg3_unsupported' => 0, 'per_column' => [],
            'report' => ['rows' => [], 'total' => 0],
        ];
        $reportMax = $options['dry_run'] ? max(0, (int) ($options['report_max'] ?? 0)) : PHP_INT_MAX; // a run that writes lists every change (the undo SQL)
        $pending   = [];

        // Quick pre-filter for the rows: what the links look like in this transformation
        $needles = match ($options['transformation']) {
            LinkConverter::ID2PATH   => ['com_joomgallery', 'joomgallery:', 'joomplu:', 'joomplulink:', 'joomgallerycat:', 'joomplucat:'],
            LinkConverter::JG3TOJG4 => ['joomplu', 'com_joomgallery'],
            default                 => ['images/joomgallery', 'images\\/joomgallery'],
        };

        foreach ($columns as $column) {
            if (!$column->writable()) {
                $result['skipped'][] = $column->label();

                continue;
            }

            $result['columns']++;

            $stat = ['rows' => 0, 'changed' => 0, 'links' => 0, 'skipped_tag' => 0, 'samples' => []];

            foreach ($this->source->rows($column, $needles) as [$key, $text]) {
                $stat['rows']++;

                [$new, $count, $skippedTag] = $converter->convert((string) $text, $options['transformation'], $options['target'], $column->kind);

                $stat['skipped_tag'] += $skippedTag;

                $notes = $converter->notes();

                // Tags that could not be converted are reported, but they are not a change
                if ($notes['category_tags']) {
                    $result['category_tags'] += \count($notes['category_tags']);
                    self::addReportRow($result, $reportMax, $column->table, $column->column, (string) $key, 'skipped', 'category_tag', implode(' ', $notes['category_tags']), '', '', '');
                }

                if ($notes['unknown']) {
                    $result['unknown_tags'] += \count($notes['unknown']);
                    self::addReportRow($result, $reportMax, $column->table, $column->column, (string) $key, 'skipped', 'unknown_image', implode(' ', $notes['unknown']), '', '', '');
                }

                if ($count === 0 || $new === $text) {
                    if ($skippedTag > 0) {
                        self::addReportRow($result, $reportMax, $column->table, $column->column, (string) $key, 'skipped', 'tag_not_supported', (string) $text, '', '', '');
                    }

                    continue;
                }

                $parts = explode('|', (string) $key);
                $hash  = $column->hashed ? array_pop($parts) : null;
                $prefix = (string) ($options['db_prefix'] ?? '#__');
                $sql    = SqlBuilder::update($column->table, $prefix, $column->column, $new, $column->keys, $parts, $hash);
                // Undo: the old value back, found by the new value where the key is not unique
                $undo   = SqlBuilder::update($column->table, $prefix, $column->column, (string) $text, $column->keys, $parts, $hash === null ? null : md5($new));

                self::addReportRow($result, $reportMax, $column->table, $column->column, (string) $key, $options['dry_run'] ? 'would_change' : 'changed', $notes['options_not_kept'] > 0 ? 'options_not_kept' : ($notes['jg3_unsupported'] > 0 ? 'jg3_option_unsupported' : ''), ...[...array_map(static fn (string $part): string => str_replace('\\/', '/', $part), Excerpt::changed((string) $text, $new)), $sql, $undo]);

                $stat['changed']++;
                $result['options_not_kept'] += $notes['options_not_kept'];
                $result['jg3_unsupported'] += $notes['jg3_unsupported'];
                $stat['links'] += $count;

                if (\count($stat['samples']) < self::MAX_SAMPLES) {
                    [$b, $a] = Excerpt::around((string) $text, $new);

                    $stat['samples'][] = ['key' => (string) $key, 'before' => $b, 'after' => $a];
                }

                if ($options['dry_run']) {
                    continue;
                }

                $pending[] = [$column, $key, $new];
            }

            $result['rows'] += $stat['rows'];
            $result['changed_rows'] += $stat['changed'];
            $result['links'] += $stat['links'];
            $result['skipped_tag'] += $stat['skipped_tag'];

            if ($stat['changed'] > 0) {
                $result['changed_columns']++;
            }

            $result['per_column'][$column->label()] = $stat;
        }

        if ($options['dry_run'] || $pending === []) {
            return $result;
        }

        if ($beforeWrite !== null) {
            $beforeWrite($result);
        }

        foreach ($pending as [$column, $key, $new]) {
            $this->source->update($column, $key, $new);
        }

        return $result;
    }

    /**
     * Adds a row to the report, as long as the maximum is not reached; the total is always counted.
     */
    private static function addReportRow(array &$result, int $max, string $table, string $column, string $key, string $action, string $reason, string $before, string $after, string $sql, string $undo): void
    {
        $result['report']['total']++;

        if (\count($result['report']['rows']) < $max) {
            $result['report']['rows'][] = ['table' => $table, 'column' => $column, 'key' => $key, 'action' => $action, 'reason' => $reason, 'before' => $before, 'after' => $after, 'sql' => $sql, 'undo_sql' => $undo];
        }
    }
}
