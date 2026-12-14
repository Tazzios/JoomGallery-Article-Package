<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Support;

\defined('_JEXEC') || die;

/**
 * Where the text to scan or convert comes from. The Joomla implementation reads
 * the database; tests use an array.
 */
interface ContentSource
{
    /**
     * The columns to work on for a scope.
     *
     * @param   string    $scope          articles, content_fields or database.
     * @param   string[]  $extraColumns   Extra columns as table.column.
     * @param   string[]  $excludeTables  Tables to leave out (#__name, * allowed).
     *
     * @return  Column[]
     */
    public function columns(string $scope, array $extraColumns, array $excludeTables): array;

    /**
     * The rows of a column that may contain one of the needles (cheap pre-filter, case insensitive).
     *
     * @param   Column    $column   The column.
     * @param   string[]  $needles  Text snippets; a row is returned when it contains at least one.
     *
     * @return  iterable<array{0: string, 1: string}>  Pairs of row key (key values joined with |) and text.
     */
    public function rows(Column $column, array $needles): iterable;

    /**
     * Writes a new value.
     */
    public function update(Column $column, string $key, string $value): void;
}
