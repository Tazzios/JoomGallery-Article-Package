<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Field;

\defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Tazzios\Plugin\Task\JoomGalleryTasks\Catalog\TableInventory;
use Tazzios\Plugin\Task\JoomGalleryTasks\Joomla\JoomlaSchemaReader;

/**
 * A list of check boxes with the text columns of the database, grouped per extension.
 *
 * The list is made from the information schema each time the form is opened. The grouping is a
 * heuristic on the table name. Tables of JoomGallery, logs, caches, sessions and backups are never shown.
 *
 * Attributes: default (columns that are checked in a new task, separated by commas).
 */
class TextcolumnsField extends FormField
{
    protected $type = 'Textcolumns';

    protected function getInput(): string
    {
        try {
            $reader = new JoomlaSchemaReader(Factory::getContainer()->get(DatabaseInterface::class));
            $groups = TableInventory::build($reader->textColumns(), $reader->tableRows(), $reader->primaryKeys(), $reader->components());
        }
        catch (\Throwable $e) {
            return '<div class="alert alert-danger">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
        }

        $value = $this->value;

        if (\is_string($value)) {
            $value = $value === '' ? [] : preg_split('~[\s,]+~', $value);
        }

        // A new task: the default
        if (!$value && !$this->form->getValue('id')) {
            $value = TableInventory::DEFAULT_COLUMNS;
        }

        $checked = array_flip((array) $value);

        Factory::getApplication()->getDocument()->getWebAssetManager()->addInlineScript(
            "document.addEventListener('click',function(e){var b=e.target.closest('[data-jgt-set]');if(!b){return;}e.preventDefault();"
            . "b.closest('[data-jgt-box]').querySelectorAll('input[type=checkbox]').forEach(function(c){c.checked=b.dataset.jgtSet==='1';});});"
        );
        $name    = $this->name . '[]';
        $html    = '<div id="' . $this->id . '" class="jgt-columns" data-jgt-box><div class="mb-2">'
            . '<button type="button" class="btn btn-sm btn-secondary" data-jgt-set="1">' . Text::_('PLG_TASK_JOOMGALLERYTASKS_COLUMNS_ALL_ON') . '</button> '
            . '<button type="button" class="btn btn-sm btn-secondary" data-jgt-set="0">' . Text::_('PLG_TASK_JOOMGALLERYTASKS_COLUMNS_ALL_OFF') . '</button></div>';

        foreach ($groups as $group) {
            $label = $group['labelIsKey'] ? Text::_($group['label']) : $group['label'];
            $open  = false;
            $items = '';

            foreach ($group['tables'] as $table) {
                $rows   = $table['rows'] === null ? '' : ' <small class="text-muted">' . Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_COLUMNS_ROWS', number_format($table['rows'], 0, '', '.')) . '</small>';
                $items .= '<div class="mb-2" data-jgt-box><strong>' . htmlspecialchars($table['table'], ENT_QUOTES, 'UTF-8') . '</strong>' . $rows
                    . ' <button type="button" class="btn btn-sm btn-link" data-jgt-set="1">' . Text::_('PLG_TASK_JOOMGALLERYTASKS_COLUMNS_ALL_ON') . '</button>'
                    . '<button type="button" class="btn btn-sm btn-link" data-jgt-set="0">' . Text::_('PLG_TASK_JOOMGALLERYTASKS_COLUMNS_ALL_OFF') . '</button>';

                foreach ($table['columns'] as $column) {
                    $key = $table['table'] . '.' . $column['name'];
                    $id  = $this->id . '_' . md5($key);
                    $on  = isset($checked[$key]);
                    $open = $open || $on;

                    $items .= '<div class="form-check ms-3"><input type="checkbox" class="form-check-input" id="' . $id . '" name="' . $name . '" value="'
                        . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '"' . ($on ? ' checked' : '') . '> <label class="form-check-label" for="' . $id . '">'
                        . htmlspecialchars($column['name'], ENT_QUOTES, 'UTF-8') . ' <small class="text-muted">' . $column['type']
                        . ($column['writable'] ? '' : ', ' . Text::_('PLG_TASK_JOOMGALLERYTASKS_COLUMNS_READONLY')) . '</small></label></div>';
                }

                $items .= '</div>';
            }

            $html .= '<details class="mb-2" data-jgt-box' . ($open ? ' open' : '') . '><summary><strong>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                . '</strong></summary><div class="ms-3 mt-2"><button type="button" class="btn btn-sm btn-link" data-jgt-set="1">' . Text::_('PLG_TASK_JOOMGALLERYTASKS_COLUMNS_ALL_ON')
                . '</button><button type="button" class="btn btn-sm btn-link" data-jgt-set="0">' . Text::_('PLG_TASK_JOOMGALLERYTASKS_COLUMNS_ALL_OFF') . '</button>'
                . $items . '</div></details>';
        }

        return $html . '</div>';
    }
}
