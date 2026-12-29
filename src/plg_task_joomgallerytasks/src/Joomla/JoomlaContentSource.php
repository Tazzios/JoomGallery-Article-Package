<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Joomla;

\defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\TableFilter;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\TableInventory;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ContentSource;

/**
 * Reads and writes the text columns of the Joomla database.
 */
final class JoomlaContentSource implements ContentSource
{
    /** Kept for compatibility, see TableFilter. */
    public const DEFAULT_EXCLUDES = TableFilter::DEFAULT_EXCLUDES;

    /** @var array<string, string[]>|null Primary key columns per table */
    private ?array $primaryKeys = null;

    private JoomlaSchemaReader $schema;

    public function __construct(private DatabaseInterface $db)
    {
        $this->schema = new JoomlaSchemaReader($db);
    }

    /**
     * @param   string    $scope          selected (the columns in $extraColumns), or a scope of earlier versions:
     *                                    articles, content_fields or database.
     * @param   string[]  $extraColumns   Columns as table.column.
     * @param   string[]  $excludeTables  Tables to leave out in scope database.
     */
    public function columns(string $scope, array $extraColumns, array $excludeTables): array
    {
        $columns = [];

        if ($scope !== 'selected') {
            $columns = [
                new Column('#__content', 'introtext', ['id'], false, false, Column::KIND_HTML),
                new Column('#__content', 'fulltext', ['id'], false, false, Column::KIND_HTML),
                new Column('#__content', 'images', ['id'], false, false, Column::KIND_JSON),
            ];
        }

        if ($scope === 'content_fields' || $scope === 'database') {
            $columns[] = $this->column('#__fields_values', 'value');
        }

        if ($scope === 'database') {
            foreach ($this->schema->textColumns() as $row) {
                if (TableInventory::isTextColumn($row) && !TableFilter::isExcludedColumn($row['column']) && !TableFilter::isExcluded($row['table'], $excludeTables)) {
                    $columns[] = $this->column($row['table'], $row['column']);
                }
            }
        }

        foreach ($extraColumns as $line) {
            if (!preg_match('~^\s*([#\w]+)\.(\w+)\s*$~', $line, $m)) {
                continue;
            }

            // Chosen by name: never in a table that must be left alone
            if (TableFilter::isExcluded($m[1]) && $m[1] !== '#__fields_values') {
                continue;
            }

            $columns[] = $this->column($m[1], $m[2]);
        }

        // Every column once
        $unique = [];

        foreach ($columns as $column) {
            $unique[$column->label()] ??= $column;
        }

        return array_values($unique);
    }

    /**
     * A column with its keys and what it contains.
     */
    private function column(string $table, string $name): Column
    {
        if ($table === '#__content' && ($name === 'introtext' || $name === 'fulltext')) {
            return new Column($table, $name, ['id'], false, false, Column::KIND_HTML);
        }

        if ($table === '#__content' && $name === 'images') {
            return new Column($table, $name, ['id'], false, false, Column::KIND_JSON);
        }

        // No primary key: a value is found by field and item, and the old value
        if ($table === '#__fields_values') {
            return new Column($table, $name, ['field_id', 'item_id'], false, true);
        }

        return new Column($table, $name, $this->primaryKeys()[$table] ?? []);
    }

    public function rows(Column $column, array $needles): iterable
    {
        $db    = $this->db;
        $query = $db->getQuery(true)->from($db->quoteName($column->table));

        foreach ($column->keys as $key) {
            $query->select($db->quoteName($key));
        }

        $query->select($db->quoteName($column->column));

        $or = [];

        foreach ($needles as $needle) {
            $or[] = $db->quoteName($column->column) . ' LIKE ' . $db->quote('%' . $db->escape($needle, true) . '%');
        }

        if ($or) {
            $query->where('(' . implode(' OR ', $or) . ')');
        }

        // Without a key the rows are only read
        if ($column->keys === []) {
            $query->select('1 AS ' . $db->quoteName('no_key'));
        }

        $rows = $db->setQuery($query)->loadRowList();

        foreach ($rows as $i => $row) {
            if ($column->keys === []) {
                array_pop($row); // no_key
                $text = (string) array_pop($row);
                $key  = '#' . $i;
            }
            else {
                $text = (string) array_pop($row);
                $key  = implode('|', $row);
            }

            if ($column->hashed) {
                $key .= '|' . md5($text);
            }

            yield [$key, $text];
        }
    }

    public function update(Column $column, string $key, string $value): void
    {
        $db     = $this->db;
        $values = explode('|', $key);
        $hash   = $column->hashed ? array_pop($values) : null;
        $query  = $db->getQuery(true)
            ->update($db->quoteName($column->table))
            ->set($db->quoteName($column->column) . ' = ' . $db->quote($value));

        foreach ($column->keys as $i => $name) {
            $query->where($db->quoteName($name) . ' = ' . $db->quote($values[$i] ?? ''));
        }

        if ($hash !== null) {
            $query->where('MD5(' . $db->quoteName($column->column) . ') = ' . $db->quote($hash));
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Whether a table is left out (kept for compatibility).
     *
     * @param   string[]  $patterns  Names or patterns with *.
     */
    public static function isExcluded(string $table, array $patterns): bool
    {
        return TableFilter::isExcluded($table, $patterns);
    }

    /**
     * @return  array<string, string[]>
     */
    private function primaryKeys(): array
    {
        return $this->primaryKeys ??= $this->schema->primaryKeys();
    }
}
