<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Field;

\defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\Database\DatabaseInterface;

/**
 * A multiple choice list of the JoomGallery categories (indented by level). Nothing chosen means all categories.
 */
class JoomgallerycategoriesField extends FormField
{
    protected $type = 'Joomgallerycategories';

    protected function getInput(): string
    {
        try {
            $db   = Factory::getContainer()->get(DatabaseInterface::class);
            $rows = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'title', 'level']))
                    ->from($db->quoteName('#__joomgallery_categories'))
                    ->where($db->quoteName('level') . ' > 0')
                    ->order($db->quoteName('lft'))
            )->loadAssocList();
        }
        catch (\Throwable $e) {
            return '<div class="alert alert-danger">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
        }

        $value = array_map('intval', (array) $this->value);
        $html  = '<select id="' . $this->id . '" name="' . $this->name . '[]" class="form-select" multiple size="' . max(3, min(12, \count($rows))) . '">';

        foreach ($rows as $row) {
            $html .= '<option value="' . (int) $row['id'] . '"' . (\in_array((int) $row['id'], $value, true) ? ' selected' : '') . '>'
                . str_repeat('- ', max(0, (int) $row['level'] - 1)) . htmlspecialchars((string) $row['title'], ENT_QUOTES, 'UTF-8') . ' (' . (int) $row['id'] . ')</option>';
        }

        return $html . '</select>';
    }
}