<?php

namespace Tazzios\JoomGalleryTasks\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tazzios\Plugin\Task\JoomGalleryTasks\Joomla\JoomlaContentSource;

final class ContentSourceRulesTest extends TestCase
{
    public function testOwnBackupLogAndCacheTablesAreLeftOut(): void
    {
        $patterns = JoomlaContentSource::DEFAULT_EXCLUDES;

        foreach (['#__joomgallery', '#__joomgallery_categories', '#__bildnachweis_bak', '#__joomgallerytasks_bak', '#__action_logs', '#__session', '#__my_backup_2026', '#__cache_items', '#__scheduler_logs'] as $table) {
            $this->assertTrue(JoomlaContentSource::isExcluded($table, $patterns), $table);
        }

        foreach (['#__content', '#__modules', '#__fields_values', '#__categories', '#__menu'] as $table) {
            $this->assertFalse(JoomlaContentSource::isExcluded($table, $patterns), $table);
        }
    }

    public function testExtraExclusionsWithWildcard(): void
    {
        $this->assertTrue(JoomlaContentSource::isExcluded('#__my_archive', ['#__my_*']));
        $this->assertFalse(JoomlaContentSource::isExcluded('#__modules', ['#__my_*']));
    }
}
