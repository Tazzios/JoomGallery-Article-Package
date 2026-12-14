<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\ComponentAliases;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\TableFilter;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\TableInventory;

final class TableInventoryTest extends TestCase
{
    private function col(string $table, string $column, string $type = 'text', ?int $length = null): array
    {
        return ['table' => $table, 'column' => $column, 'type' => $type, 'length' => $length];
    }

    private function schema(): array
    {
        return [
            $this->col('#__content', 'introtext', 'mediumtext'),
            $this->col('#__content', 'fulltext', 'mediumtext'),
            $this->col('#__content', 'title', 'varchar', 255),
            $this->col('#__content', 'alias', 'varchar', 10),
            $this->col('#__content', 'state', 'tinyint'),
            $this->col('#__fields_values', 'value', 'text'),
            $this->col('#__fields', 'default_value', 'text'),
            $this->col('#__modules', 'content', 'text'),
            $this->col('#__menu', 'params', 'text'),
            $this->col('#__contact_details', 'misc', 'mediumtext'),
            $this->col('#__user_profiles', 'profile_value', 'text'),
            $this->col('#__joomgallery', 'description', 'text'),
            $this->col('#__joomgallery_categories', 'description', 'text'),
            $this->col('#__joomgallerytasks_bak', 'old_value', 'mediumtext'),
            $this->col('#__action_logs', 'message', 'text'),
            $this->col('#__session', 'data', 'mediumtext'),
            $this->col('#__my_backup_2026', 'x', 'text'),
            $this->col('#__jdownloads_files', 'description', 'text'),
            $this->col('#__jdownloads_categories', 'description', 'text'),
            $this->col('#__unknown_table', 'text', 'longtext'),
        ];
    }

    private function build(): array
    {
        return TableInventory::build(
            $this->schema(),
            ['#__content' => 120],
            ['#__content' => ['id'], '#__modules' => ['id'], '#__menu' => ['id']],
            ['com_content', 'com_joomgallery', 'com_jdownloads', 'com_contact']
        );
    }

    private function groupKeys(array $groups): array
    {
        return array_column($groups, 'key');
    }

    public function testGroupsPerExtensionWithOtherLast(): void
    {
        $this->assertSame(['content', 'fields', 'modules', 'menus', 'contacts', 'users', 'jdownloads', 'other'], $this->groupKeys($this->build()));
    }

    public function testOwnLogCacheSessionAndBackupTablesNeverAppear(): void
    {
        $tables = [];

        foreach ($this->build() as $group) {
            foreach ($group['tables'] as $table) {
                $tables[] = $table['table'];
            }
        }

        foreach (['#__joomgallery', '#__joomgallery_categories', '#__joomgallerytasks_bak', '#__action_logs', '#__session', '#__my_backup_2026'] as $hidden) {
            $this->assertNotContains($hidden, $tables);
        }
    }

    public function testOnlyTextColumnsLongEnoughForALink(): void
    {
        $content = $this->build()[0]['tables'][0];

        $this->assertSame(120, $content['rows']);
        $this->assertSame(['introtext', 'fulltext'], array_column($content['columns'], 'name'), 'title never holds an image');
    }

    public function testWritableOnlyWithAPrimaryKey(): void
    {
        $groups = $this->build();
        $byGroup = array_column($groups, null, 'key');

        $this->assertTrue($byGroup['content']['tables'][0]['columns'][0]['writable']);
        $this->assertTrue($byGroup['fields']['tables'][0]['columns'][0]['writable'] ?? false, 'fields_values is changed by field and item');
        $this->assertFalse($byGroup['contacts']['tables'][0]['columns'][0]['writable']);
        $this->assertFalse($byGroup['users']['tables'][0]['columns'][0]['writable']);
    }

    public function testThirdPartyComponentTablesAreGroupedByTheComponent(): void
    {
        $byGroup = array_column($this->build(), null, 'key');

        $this->assertSame('jDownloads (#__jdownloads_*)', $byGroup['jdownloads']['label']);
        $this->assertFalse($byGroup['jdownloads']['labelIsKey']);
        $this->assertSame(['#__jdownloads_files', '#__jdownloads_categories'], array_column($byGroup['jdownloads']['tables'], 'table'));
        $this->assertSame(['#__unknown_table'], array_column($byGroup['other']['tables'], 'table'));
    }

    public function testGroupLabelsAreLanguageKeys(): void
    {
        $ini = parse_ini_file(__DIR__ . '/../../../src/plg_task_joomgallerytasks/language/en-GB/plg_task_joomgallerytasks.ini');

        foreach (array_merge(array_column(TableInventory::CORE_GROUPS, 0), ['PLG_TASK_JOOMGALLERYTASKS_GROUP_OTHER']) as $key) {
            $this->assertArrayHasKey($key, $ini, $key);
        }

        $this->assertStringContainsString('com_fields', $ini['PLG_TASK_JOOMGALLERYTASKS_GROUP_FIELDS']);
    }

    public function testArticlesAreTheDefault(): void
    {
        $this->assertSame(
            ['#__content.introtext', '#__content.fulltext', '#__content.images', '#__categories.description', '#__categories.params', '#__modules.content'],
            TableInventory::DEFAULT_COLUMNS
        );
    }

    public function testTableFilter(): void
    {
        $this->assertTrue(TableFilter::isExcluded('#__joomgallery_images'));
        $this->assertTrue(TableFilter::isExcluded('#__scheduler_tasks'));
        $this->assertFalse(TableFilter::isExcluded('#__content'));
        $this->assertTrue(TableFilter::isExcluded('#__content', ['#__content']));
    }

    public function testColumnsThatNeverHoldAnImageAreNotListed(): void
    {
        $groups = TableInventory::build(
            [
                $this->col('#__content', 'title', 'varchar', 255),
                $this->col('#__content', 'metakey', 'text'),
                $this->col('#__content', 'attribs', 'varchar', 5120),
                $this->col('#__content', 'introtext', 'mediumtext'),
                $this->col('#__modules', 'title', 'varchar', 100),
                $this->col('#__modules', 'content', 'text'),
                $this->col('#__usergroups', 'title', 'varchar', 100),
                $this->col('#__languages', 'description', 'text'),
            ],
            [],
            [],
            []
        );

        $listed = [];

        foreach ($groups as $group) {
            foreach ($group['tables'] as $table) {
                foreach ($table['columns'] as $column) {
                    $listed[] = $table['table'] . '.' . $column['name'];
                }
            }
        }

        $this->assertSame(['#__content.introtext', '#__modules.content'], $listed);
        $this->assertTrue(TableFilter::isExcludedColumn('PASSWORD'));
        $this->assertFalse(TableFilter::isExcludedColumn('description'));
    }

    public function testSystemTablesAreExcluded(): void
    {
        foreach (['#__users', '#__usergroups', '#__viewlevels', '#__extensions', '#__session', '#__scheduler_tasks', '#__ucm_content', '#__banner_clients', '#__workflow_stages', '#__finder_links', '#__joomgallery_images', '#__joomgallerytasks_bak', '#__bildnachweis_bak'] as $table) {
            $this->assertTrue(TableFilter::isExcluded($table), $table);
        }
    }

    public function testTheFieldHasAllOnAllOffButtonsPerTableGroupAndOverall(): void
    {
        $code = file_get_contents(__DIR__ . '/../../../src/plg_task_joomgallerytasks/src/Field/TextcolumnsField.php');

        // overall, per group and per table
        $this->assertSame(4, substr_count($code, 'data-jgt-box'), 'overall, group, table and the script');
        $this->assertGreaterThanOrEqual(6, substr_count($code, 'data-jgt-set='));
        $this->assertStringContainsString("closest('[data-jgt-box]')", $code);
        $this->assertStringContainsString('addInlineScript', $code);
        $this->assertStringContainsString('COLUMNS_ALL_ON', $code);
    }

    public function testTablesOfAnExtensionThatIsNotInstalledAreStillGroupedByTheirFirstWord(): void
    {
        $groups = TableInventory::build(
            [
                $this->col('#__jevents_vevent', 'data', 'text'),
                $this->col('#__jevents_vevdetail', 'description', 'longtext'),
                $this->col('#__jevents_rrule', 'until', 'text'),
                $this->col('#__single_table', 'text', 'text'),
            ],
            [],
            [],
            ['com_content']
        );

        $byGroup = array_column($groups, null, 'key');

        $this->assertSame(['#__jevents_vevent', '#__jevents_vevdetail', '#__jevents_rrule'], array_column($byGroup['jevents']['tables'], 'table'));
        $this->assertSame('JEvents (#__jevents_*)', $byGroup['jevents']['label']);
        $this->assertSame(['#__single_table'], array_column($byGroup['other']['tables'], 'table'));

        // With the component installed the group gets its name
        $named = TableInventory::build([$this->col('#__jevents_vevent', 'data', 'text')], [], [], ['com_jevents']);
        $this->assertSame('JEvents (#__jevents_*)', $named[0]['label']);
        $this->assertSame('com_unknownthing', ComponentAliases::label('unknownthing', 'com_unknownthing'));
        $this->assertSame('#__unknownthing_*', ComponentAliases::label('unknownthing', null));
    }
}
