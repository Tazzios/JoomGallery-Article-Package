<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Catalog;

\defined('_JEXEC') || die;

/**
 * Tables that are never scanned or changed: JoomGallery, logs, caches, sessions, backups.
 */
final class TableFilter
{
    /** Names and patterns (#__ is the table prefix, * is a wildcard). */
    public const DEFAULT_EXCLUDES = [
        '#__joomgallery*', '#__bildnachweis_bak', '#__action_logs*', '#__scheduler_*', '#__session',
        '#__user_keys', '#__postinstall_messages', '#__updates', '#__update_sites*', '#__finder_*',
        '#__redirect_links', '#__ucm_history', '#__history', '#__privacy_*', '#__guidedtour*',
        '#__extensions', '#__schemas', '#__assets', '#__overrider', '#__mail_templates',
        '#__usergroups', '#__viewlevels', '#__user_usergroup_map', '#__contentitem_tag_map', '#__content_frontpage',
        '#__content_rating', '#__content_types', '#__modules_menu', '#__languages', '#__template_styles', '#__workflow*',
        '#__messages*', '#__user_mfa', '#__users', '#__utf8_conversion', '#__ucm_*', '#__banner_*', '#__action_log_config', '#__menu_types', '#__banner_tracks', '#__banner_clients',
    ];

    /**
     * Columns that never hold an image, in any table: names, codes, meta data, settings of the system.
     */
    public const EXCLUDED_COLUMNS = [
        'id', 'asset_id', 'state', 'published', 'created_by', 'modified_by', 'parent_id', 'catid',
        'title', 'alias', 'name', 'path', 'language', 'access', 'note', 'username', 'email', 'password', 'element', 'type',
        'version', 'version_note', 'metakey', 'metadesc', 'metadata', 'attribs', 'created_by_alias', 'checked_out',
        'checked_out_time', 'hits', 'ordering', 'position', 'link', 'template', 'client_id', 'lft', 'rgt', 'level',
    ];

    /** Table names with one of these parts are skipped, too: backups, logs and caches. */
    private const EXCLUDED_PARTS = ['backup', '_bak', 'cache', '_log'];

    /**
     * Whether a column never holds an image (by name).
     */
    public static function isExcludedColumn(string $column): bool
    {
        return \in_array(strtolower($column), self::EXCLUDED_COLUMNS, true);
    }

    /**
     * @param   string    $table          Table name with #__.
     * @param   string[]  $extraPatterns  More names or patterns with *.
     */
    public static function isExcluded(string $table, array $extraPatterns = []): bool
    {
        foreach (array_merge(self::DEFAULT_EXCLUDES, $extraPatterns) as $pattern) {
            if (fnmatch($pattern, $table)) {
                return true;
            }
        }

        foreach (self::EXCLUDED_PARTS as $part) {
            if (stripos($table, $part) !== false) {
                return true;
            }
        }

        return false;
    }
}
