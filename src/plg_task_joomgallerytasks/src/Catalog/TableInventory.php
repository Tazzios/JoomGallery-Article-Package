<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Catalog;

\defined('_JEXEC') || die;

/**
 * Groups the text columns of the database per extension, to show them as a list of checkboxes.
 *
 * This is a heuristic on the table name: a table belongs to the core part or the component
 * whose name it starts with. It cannot know what a column is used for.
 */
final class TableInventory
{
    /** Smallest varchar length that can hold a link. */
    public const MIN_VARCHAR = 40;

    /**
     * Core groups: key => [language key of the label, patterns of the table names without #__ (regular expressions)].
     * Order = order in the list.
     */
    public const CORE_GROUPS = [
        'content'    => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_CONTENT', '~^content(_|$)~'],
        'fields'     => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_FIELDS', '~^fields(_|$)~'],
        'categories' => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_CATEGORIES', '~^categories$~'],
        'modules'    => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_MODULES', '~^modules(_|$)~'],
        'menus'      => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_MENUS', '~^menu(_|$)~'],
        'contacts'   => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_CONTACTS', '~^contact_details$~'],
        'tags'       => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_TAGS', '~^tags$~'],
        'banners'    => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_BANNERS', '~^banner(s|_clients)$~'],
        'newsfeeds'  => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_NEWSFEEDS', '~^newsfeeds$~'],
        'users'      => ['PLG_TASK_JOOMGALLERYTASKS_GROUP_USERS', '~^user(s|_profiles|_notes)$~'],
    ];

    /** Columns that are checked in a new task. */
    public const DEFAULT_COLUMNS = [
        '#__content.introtext', '#__content.fulltext', '#__content.images',
        '#__categories.description', '#__categories.params', '#__modules.content',
    ];

    /**
     * @param   array<int, array{table: string, column: string, type: string, length: ?int}>  $columns   Columns of all tables (table with #__).
     * @param   array<string, int>                                                              $rows      Estimated number of rows per table.
     * @param   array<string, string[]>                                                         $keys      Primary key columns per table.
     * @param   string[]                                                                         $elements  Elements of the installed components (com_xyz).
     *
     * @return  array<int, array{key: string, label: string, labelIsKey: bool, tables: array<int, array{table: string, rows: ?int, columns: array<int, array{name: string, type: string, writable: bool}>}>}>
     */
    public static function build(array $columns, array $rows, array $keys, array $elements): array
    {
        $groups = [];

        foreach (self::CORE_GROUPS as $key => [$label]) {
            $groups[$key] = ['key' => $key, 'label' => $label, 'labelIsKey' => true, 'tables' => []];
        }

        $components = [];

        foreach ($elements as $element) {
            $name = preg_replace('~^com_~', '', $element);

            if ($name !== '' && !self::isCoreName($name)) {
                $components[$name] = $element;
            }
        }

        // Longest name first: com_joomgallery before a component called "joom"
        uksort($components, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        // Tables of an extension that is not (or no longer) in the list of components still share a first word: jevents_*
        $segments = self::sharedSegments(array_unique(array_column($columns, 'table')));

        foreach ($columns as $column) {
            $table = $column['table'];

            if (TableFilter::isExcluded($table) || TableFilter::isExcludedColumn($column['column']) || !self::isTextColumn($column)) {
                continue;
            }

            $groupKey = self::groupFor($table, $components, $segments);

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = $groupKey === 'other'
                    ? ['key' => 'other', 'label' => 'PLG_TASK_JOOMGALLERYTASKS_GROUP_OTHER', 'labelIsKey' => true, 'tables' => []]
                    : ['key' => $groupKey, 'label' => ComponentAliases::label($groupKey, $components[$groupKey] ?? null), 'labelIsKey' => false, 'tables' => []];
            }

            $tableKey = $table;

            if (!isset($groups[$groupKey]['tables'][$tableKey])) {
                $groups[$groupKey]['tables'][$tableKey] = ['table' => $table, 'rows' => $rows[$table] ?? null, 'columns' => []];
            }

            $groups[$groupKey]['tables'][$tableKey]['columns'][] = [
                'name'     => $column['column'],
                'type'     => $column['type'],
                'writable' => !empty($keys[$table]) || $table === '#__fields_values',
            ];
        }

        // "Other tables" last, empty groups never
        $other = $groups['other'] ?? null;
        unset($groups['other']);

        if ($other !== null) {
            $groups['other'] = $other;
        }

        $result = [];

        foreach ($groups as $group) {
            if ($group['tables']) {
                $group['tables'] = array_values($group['tables']);
                $result[]        = $group;
            }
        }

        return $result;
    }

    public static function isTextColumn(array $column): bool
    {
        $type = strtolower($column['type']);

        if ($type === 'varchar') {
            return (int) ($column['length'] ?? 0) >= self::MIN_VARCHAR;
        }

        return \in_array($type, ['tinytext', 'text', 'mediumtext', 'longtext'], true);
    }

    /**
     * @param   array<string, string>  $components  Name without com_ => element, longest name first.
     * @param   string[]               $segments    First words that several tables share (see sharedSegments).
     */
    public static function groupFor(string $table, array $components, array $segments = []): string
    {
        $name = preg_replace('~^#__~', '', $table);

        foreach (self::CORE_GROUPS as $key => [, $pattern]) {
            if (preg_match($pattern, $name)) {
                return $key;
            }
        }

        foreach ($components as $short => $element) {
            if ($name === $short || str_starts_with($name, $short . '_')) {
                return $short;
            }
        }

        $first = explode('_', $name, 2)[0];

        return \in_array($first, $segments, true) ? $first : 'other';
    }

    /**
     * First words of table names (before the first _) that at least two tables have.
     *
     * @param   string[]  $tables  Tables with #__.
     *
     * @return  string[]
     */
    public static function sharedSegments(array $tables): array
    {
        $count = [];

        foreach ($tables as $table) {
            $name = preg_replace('~^#__~', '', $table);

            if (str_contains($name, '_')) {
                $first = explode('_', $name, 2)[0];
                $count[$first] = ($count[$first] ?? 0) + 1;
            }
        }

        return array_keys(array_filter($count, static fn (int $n): bool => $n >= 2));
    }

    private static function isCoreName(string $name): bool
    {
        foreach (self::CORE_GROUPS as [, $pattern]) {
            if (preg_match($pattern, $name)) {
                return true;
            }
        }

        return false;
    }
}
