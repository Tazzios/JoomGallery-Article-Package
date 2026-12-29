<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Joomla;

\defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;
use Tazzios\Plugin\Task\JoomGalleryTasks\Support\ImageStore;

/**
 * The JoomGallery 4 tables #__joomgallery and #__joomgallery_categories.
 */
final class JoomlaImageStore implements ImageStore
{
    public function __construct(private DatabaseInterface $db)
    {
    }

    public function images(): array
    {
        $db = $this->db;

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'catid', 'filename', 'published', 'title', 'created_time']))
                ->from($db->quoteName('#__joomgallery'))
                ->order($db->quoteName('id'))
        )->loadAssocList('id');

        foreach ($rows as &$row) {
            $row = ['id' => (int) $row['id'], 'catid' => (int) $row['catid'], 'filename' => (string) $row['filename'], 'published' => (int) $row['published'], 'title' => (string) $row['title'], 'created' => (string) $row['created_time']];
        }

        return $rows;
    }

    public function categories(): array
    {
        $db = $this->db;

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'parent_id', 'path']))
                ->from($db->quoteName('#__joomgallery_categories'))
        )->loadAssocList('id');

        foreach ($rows as &$row) {
            $row = ['id' => (int) $row['id'], 'parent_id' => (int) $row['parent_id'], 'path' => (string) $row['path']];
        }

        return $rows;
    }

    public function unpublish(array $ids): void
    {
        $db  = $this->db;
        $ids = array_values(array_filter(array_map('intval', $ids)));

        foreach (array_chunk($ids, 500) as $chunk) {
            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName('#__joomgallery'))
                    ->set($db->quoteName('published') . ' = 0')
                    ->whereIn($db->quoteName('id'), $chunk)
                    ->where($db->quoteName('published') . ' = 1')
            )->execute();
        }
    }
}
