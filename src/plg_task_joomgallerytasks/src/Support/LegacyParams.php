<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Support;

use Tazzios\Plugin\Task\JoomGalleryTasks\Converter\LinkConverter;

/**
 * The settings of a task (the params of the scheduler) as options of the working classes.
 *
 * Tasks that were saved by an earlier version keep working: the field direction is now transformation,
 * the switch dry run is now Write to database, the choice auto for free text now means tag, and a task with a
 * scope (articles, content_fields, database) and no list of columns keeps its scope. No Joomla needed.
 */
final class LegacyParams
{
    /**
     * The options all working tasks share (without the database prefix, which comes from Joomla).
     *
     * @return  array{scope: string, extra_columns: string[], exclude_tables: string[], dry_run: bool, report: bool, report_max: int, report_keep: int, categories: int[], subcats: bool, min_age: int}
     */
    public static function options(object $params): array
    {
        // Write to database: off by default. A task that was saved with the old switch (dry run) keeps what it had.
        $write   = isset($params->write) ? (int) $params->write === 1 : (isset($params->dry_run) && (int) $params->dry_run === 0);
        $lines   = static fn (string $text): array => array_values(array_filter(array_map('trim', preg_split('~\R~', $text) ?: [])));
        // Tasks made before the list of columns have a scope; new tasks have none, and then only the chosen columns count
        $scope   = isset($params->scope) ? (string) $params->scope : 'selected';
        $columns = array_values(array_filter(array_map('trim', array_map('strval', (array) ($params->columns ?? [])))));
        $extra   = $lines((string) ($params->extra_columns ?? ''));

        if ($columns) {
            $scope = 'selected';
            $extra = array_merge($columns, $extra);
        }
        elseif (!\in_array($scope, ['articles', 'content_fields', 'database'], true)) {
            $scope = 'selected';
        }

        return [
            'scope'          => $scope,
            'extra_columns'  => $extra,
            'exclude_tables' => $lines((string) ($params->exclude_tables ?? '')),
            'dry_run'        => !$write,
            // A run that writes always saves its report: it has the SQL to undo the changes
            'report'         => $write || (int) ($params->report ?? 1) === 1,
            'report_max'     => max(0, (int) ($params->report_max ?? 5000)),
            'report_keep'    => max(1, (int) ($params->report_keep ?? 10)),
            // Unpublish unused images: only these categories (empty: all), with their subcategories, at least this many days old
            'categories'     => array_values(array_filter(array_map('intval', (array) ($params->categories ?? [])))),
            'subcats'        => (int) ($params->subcats ?? 0) === 1,
            'min_age'        => max(0, (int) ($params->min_age ?? 0)),
        ];
    }

    /**
     * The extra options of Link conversion.
     *
     * @return  array{transformation: string, links: string, image_links: string, target: string}
     */
    public static function convertLinks(object $params): array
    {
        // The field was called direction before; tasks saved with that name keep working
        $transformation = (string) ($params->transformation ?? $params->direction ?? LinkConverter::PATH2ID);
        $links          = (string) ($params->links ?? LinkConverter::LINKS_KEEP);
        $imageLinks     = (string) ($params->image_links ?? 'page');
        $target         = (string) ($params->target ?? LinkConverter::AUTO);

        return [
            'transformation' => \in_array($transformation, [LinkConverter::ID2PATH, LinkConverter::JG3TOJG4], true) ? $transformation : LinkConverter::PATH2ID,
            'links'          => \in_array($links, [LinkConverter::LINKS_REMOVE, LinkConverter::LINKS_DIRECT], true) ? $links : LinkConverter::LINKS_KEEP,
            'image_links'    => \in_array($imageLinks, ['file', 'keep'], true) ? $imageLinks : 'page',
            // Free text: tag (default; the old values auto and tag mean the same) or image URL
            'target'         => $target === LinkConverter::URL ? LinkConverter::URL : LinkConverter::TAG,
        ];
    }
}
