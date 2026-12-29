<?php

namespace Tazzios\JoomGalleryTasks\Tests\Support;

use Tazzios\Plugin\Task\JoomGalleryTasks\Support\Column;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ContentSource;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ImageStore;

/**
 * Content source in memory: "table.column" => [key => text].
 */
final class FakeContentSource implements ContentSource
{
    /** @var array<string, array<string, string>> */
    public array $data;

    /** @var Column[] */
    public array $columnList;

    public int $writes = 0;

    public function __construct(array $data, ?array $columns = null)
    {
        $this->data       = $data;
        $this->columnList = $columns ?? array_map(
            static function (string $label): Column {
                [$table, $column] = explode('.', $label);

                return new Column($table, $column, ['id']);
            },
            array_keys($data)
        );
    }

    public function columns(string $scope, array $extraColumns, array $excludeTables): array
    {
        return $this->columnList;
    }

    public function rows(Column $column, array $needles): iterable
    {
        foreach ($this->data[$column->label()] ?? [] as $key => $text) {
            foreach ($needles as $needle) {
                if (stripos($text, $needle) !== false) {
                    yield [(string) $key, $text];

                    break;
                }
            }
        }
    }

    public function update(Column $column, string $key, string $value): void
    {
        $this->writes++;
        $this->data[$column->label()][$key] = $value;
    }
}
