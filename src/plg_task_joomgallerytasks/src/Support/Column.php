<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Support;

\defined('_JEXEC') || die;

/**
 * A text column of a table that is scanned or changed.
 */
final class Column
{
    /** What the column contains: free HTML text, a plain path or URL, JSON, or unknown (look at each value). */
    public const KIND_AUTO = 'auto';
    public const KIND_HTML = 'html';
    public const KIND_PATH = 'path';
    public const KIND_JSON = 'json';

    /**
     * @param   string    $table     Table name with the #__ prefix, for example #__content.
     * @param   string    $column    Column name.
     * @param   string[]  $keys      Primary key column(s). Empty: the column can be scanned but not changed.
     * @param   bool      $scanOnly  True for columns that must never be changed.
     * @param   bool      $hashed    True when the key is not unique (several rows per key): the MD5 of the old value is part of the key.
     * @param   string    $kind      One of the KIND_ constants.
     */
    public function __construct(
        public readonly string $table,
        public readonly string $column,
        public readonly array $keys = [],
        public readonly bool $scanOnly = false,
        public readonly bool $hashed = false,
        public readonly string $kind = self::KIND_AUTO
    ) {
    }

    public function label(): string
    {
        return $this->table . '.' . $this->column;
    }

    public function writable(): bool
    {
        return !$this->scanOnly && $this->keys !== [];
    }
}
