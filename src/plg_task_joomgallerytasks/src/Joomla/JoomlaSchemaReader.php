<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Joomla;

\defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;

/**
 * Reads the structure of the database from the information schema (MySQL/MariaDB).
 */
final class JoomlaSchemaReader
{
    public function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * Text columns of all tables with the Joomla prefix.
     *
     * @return  array<int, array{table: string, column: string, type: string, length: ?int}>
     */
    public function textColumns(): array
    {
        $db     = $this->db;
        $prefix = $db->getPrefix();
        $rows   = $db->setQuery(
            'SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, ' . \strlen($prefix) . ') = ' . $db->quote($prefix)
            . " AND DATA_TYPE IN ('varchar','tinytext','text','mediumtext','longtext')"
            . ' ORDER BY TABLE_NAME, ORDINAL_POSITION'
        )->loadAssocList();

        $columns = [];

        foreach ($rows as $row) {
            $columns[] = [
                'table'  => '#__' . substr($row['TABLE_NAME'], \strlen($prefix)),
                'column' => $row['COLUMN_NAME'],
                'type'   => strtolower($row['DATA_TYPE']),
                'length' => $row['CHARACTER_MAXIMUM_LENGTH'] === null ? null : (int) $row['CHARACTER_MAXIMUM_LENGTH'],
            ];
        }

        return $columns;
    }

    /**
     * Estimated number of rows per table (cheap: from the information schema, not counted).
     *
     * @return  array<string, int>
     */
    public function tableRows(): array
    {
        $db     = $this->db;
        $prefix = $db->getPrefix();
        $rows   = $db->setQuery(
            'SELECT TABLE_NAME, TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND LEFT(TABLE_NAME, ' . \strlen($prefix) . ') = ' . $db->quote($prefix)
        )->loadAssocList();

        $result = [];

        foreach ($rows as $row) {
            $result['#__' . substr($row['TABLE_NAME'], \strlen($prefix))] = (int) $row['TABLE_ROWS'];
        }

        return $result;
    }

    /**
     * Primary key columns per table, only for tables with a primary key.
     *
     * @return  array<string, string[]>
     */
    public function primaryKeys(): array
    {
        $db     = $this->db;
        $prefix = $db->getPrefix();
        $rows   = $db->setQuery(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE'
            . " WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'PRIMARY'"
            . ' AND LEFT(TABLE_NAME, ' . \strlen($prefix) . ') = ' . $db->quote($prefix)
            . ' ORDER BY TABLE_NAME, ORDINAL_POSITION'
        )->loadAssocList();

        $keys = [];

        foreach ($rows as $row) {
            $keys['#__' . substr($row['TABLE_NAME'], \strlen($prefix))][] = $row['COLUMN_NAME'];
        }

        return $keys;
    }

    /**
     * Elements of the installed components (com_xyz).
     *
     * @return  string[]
     */
    public function components(): array
    {
        $db = $this->db;

        return $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('element'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
        )->loadColumn() ?: [];
    }
}
