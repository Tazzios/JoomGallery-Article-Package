<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Field;

\defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Tazzios\Plugin\Task\JoomGalleryTasks\Extension\JoomGalleryTasks;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\ReportStore;

/**
 * Shows the reports of earlier runs of a task with links to open them (HTML) or download them (CSV).
 * The links work for super users only and carry the token of the session.
 *
 * Attribute: task (convertlinks or unpublishunused).
 */
class ReportsField extends FormField
{
    protected $type = 'Reports';

    protected function getInput(): string
    {
        $task  = preg_replace('~[^a-z0-9]~', '', strtolower((string) ($this->element['task'] ?? '')));
        $store = new ReportStore(JoomGalleryTasks::reportDir());
        $names = $store->list($task);
        $token = Session::getFormToken();
        $base  = 'index.php?option=com_ajax&plugin=joomgallerytasks&group=task&format=raw&' . $token . '=1&file=';

        if (!$names) {
            return '<span class="text-muted">' . Text::_('PLG_TASK_JOOMGALLERYTASKS_REPORTS_NONE') . '</span>';
        }

        $html = '<ul class="list-unstyled">';

        foreach ($names as $name) {
            $html .= '<li>' . htmlspecialchars($this->describe($name, $store->meta($name)), ENT_QUOTES, 'UTF-8')
                . ' - <a href="' . htmlspecialchars($base . rawurlencode($name . '.html'), ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">HTML</a>'
                . ' - <a href="' . htmlspecialchars($base . rawurlencode($name . '.csv'), ENT_QUOTES, 'UTF-8') . '">CSV</a>'
                . '</li>';
        }

        $html .= '</ul><p class="small text-muted">' . Text::_('PLG_TASK_JOOMGALLERYTASKS_REPORT_CSV_NOTE') . '</p>';

        return $html;
    }

    /**
     * The line of a report: local time, mode, and for Convert image links the transformation and what it converts to.
     */
    private function describe(string $name, array $meta): string
    {
        $t    = static fn (string $key): string => Text::_('PLG_TASK_JOOMGALLERYTASKS_' . $key);
        $when = preg_match('~-(\d{4})(\d{2})(\d{2})-(\d{2})(\d{2})(\d{2})(?:-[a-f0-9]{16})?$~', $name, $m)
            ? HTMLHelper::_('date', "$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6] UTC", 'd-m-Y H:i')
            : $name;

        if (!$meta) {
            return $when;
        }

        $parts = [$when, !empty($meta['dry_run']) ? $t('SETTING_MODE_DRY') : $t('SETTING_MODE_REAL')];

        $transformation = (string) ($meta['transformation'] ?? $meta['direction'] ?? '');

        if ($transformation !== '') {
            // The choice for free text only exists for path to ID; the old value auto means tag
            $target = (string) ($meta['target'] ?? '') === 'url' ? 'url' : ((string) ($meta['target'] ?? '') !== '' ? 'tag' : '');
            $parts[] = $t('TRANSFORMATION_' . strtoupper($transformation)) . ($transformation === 'path2id' && $target !== '' ? ' (' . $t('TARGET_' . strtoupper($target)) . ')' : '');
        }

        return implode(' - ', $parts);
    }
}