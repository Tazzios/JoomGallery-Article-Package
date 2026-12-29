<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Report;

\defined('_JEXEC') || die;

/**
 * Makes the SQL statements of the report (MySQL/MariaDB), to read or to run by hand.
 */
final class SqlBuilder
{
    /** A text as a MySQL string literal. */
    public static function literal(string $value): string
    {
        return "'" . strtr($value, [
            '\\'   => '\\\\',
            "'"    => "\\'",
            "\0"   => '\\0',
            "\n"   => '\\n',
            "\r"   => '\\r',
            "\x1a" => '\\Z',
        ]) . "'";
    }

    /** A table or column name between backticks. */
    public static function name(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    /**
     * UPDATE table SET column = value WHERE key = value [AND MD5(column) = hash];
     *
     * @param   string    $table    Table with #__.
     * @param   string    $prefix   The real table prefix that replaces #__.
     * @param   string    $column   Column to change.
     * @param   string    $value    New value.
     * @param   string[]  $keys     Key column names.
     * @param   string[]  $values   Key values, same order as $keys.
     * @param   ?string   $hash     MD5 of the old value, for tables where the key is not unique.
     */
    public static function update(string $table, string $prefix, string $column, string $value, array $keys, array $values, ?string $hash = null): string
    {
        $where = [];

        foreach ($keys as $i => $key) {
            $where[] = self::name($key) . ' = ' . self::literal((string) ($values[$i] ?? ''));
        }

        if ($hash !== null) {
            $where[] = 'MD5(' . self::name($column) . ') = ' . self::literal($hash);
        }

        return 'UPDATE ' . self::name(preg_replace('~^#__~', $prefix, $table)) . ' SET ' . self::name($column) . ' = ' . self::literal($value)
            . ' WHERE ' . implode(' AND ', $where) . ';';
    }
}
