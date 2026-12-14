<?php

namespace Tazzios\Plugin\Task\JoomGalleryTasks\Extension;

\defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status as TaskStatus;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;
use Tazzios\Plugin\Task\JoomGalleryTasks\Converter\LinkConverter;
use Tazzios\Plugin\Task\JoomGalleryTasks\Joomla\JoomlaContentSource;
use Tazzios\Plugin\Task\JoomGalleryTasks\Joomla\JoomlaImageStore;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\ReportRenderer;
use Tazzios\Plugin\Task\JoomGalleryTasks\Report\ReportStore;
use Tazzios\Plugin\Task\JoomGalleryTasks\Task\ConvertLinksTask;
use Tazzios\Plugin\Task\JoomGalleryTasks\Task\UnpublishUnusedTask;

/**
 * Task plugin with scheduled tasks for JoomGallery 4.
 *
 * Link conversion and Unpublish unused images do the work; the logic is in the
 * classes Task\*, Scanner\*, Converter\* and Support\* (no Joomla needed to test them).
 */
final class JoomGalleryTasks extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;
    use DatabaseAwareTrait;

    // Task names containing "joomgallery" show up in the JoomGallery task list, too.
    protected const TASKS_MAP = [
        'joomgallery.convertlinks' => [
            'langConstPrefix' => 'PLG_TASK_JOOMGALLERYTASKS_TASK_CONVERTLINKS',
            'method'          => 'convertLinks',
            'form'            => 'convertlinks',
        ],
        'joomgallery.unpublishunused' => [
            'langConstPrefix' => 'PLG_TASK_JOOMGALLERYTASKS_TASK_UNPUBLISHUNUSED',
            'method'          => 'unpublishUnused',
            'form'            => 'unpublishunused',
        ],
    ];

    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'standardRoutineHandler',
            'onContentPrepareForm' => 'prepareTaskForm',
            'onAjaxJoomgallerytasks' => 'onAjax',
        ];
    }

    /**
     * Adds the form of the task and fills in the defaults of a new task: the execution rule is manual,
     * so a task that can change content never runs on its own. Existing tasks keep what they have.
     *
     * @param   EventInterface|Form  $context  The prepare form event, or the form.
     * @param   mixed                $data     The data, when $context is a form.
     */
    public function prepareTaskForm($context, $data = null): bool
    {
        $result = $this->enhanceTaskItemForm($context, $data);

        if ($context instanceof \Joomla\CMS\Event\Model\PrepareFormEvent) {
            $form = $context->getForm();
            $data = $context->getData();
        }
        elseif ($context instanceof Form) {
            $form = $context;
        }
        else {
            return $result;
        }

        if ($form->getName() !== 'com_scheduler.task' || !\array_key_exists($this->getRoutineId($form, $data), self::TASKS_MAP)) {
            return $result;
        }

        $id = (int) (\is_object($data) ? ($data->id ?? 0) : ($data['id'] ?? 0));

        if ($id === 0) {
            $this->loadLanguage();

            $form->setFieldAttribute('rule-type', 'default', 'manual', 'execution_rules');
            $form->setFieldAttribute('note', 'default', Text::_('PLG_TASK_JOOMGALLERYTASKS_NOTE_DEFAULT'));
        }

        return $result;
    }

    /**
     * Link conversion: a path to an image becomes a JoomGallery ID, or the other way round.
     */
    private function convertLinks(ExecuteTaskEvent $event): int
    {
        $params  = $event->getArgument('params');
        $options = $this->options($params);

        // The field was called direction before; tasks saved with that name keep working
        $transformation = (string) ($params->transformation ?? $params->direction ?? LinkConverter::PATH2ID);
        $options['transformation'] = \in_array($transformation, [LinkConverter::ID2PATH, LinkConverter::JG3TOJG4], true) ? $transformation : LinkConverter::PATH2ID;
        $links  = (string) ($params->links ?? LinkConverter::LINKS_KEEP);
        $options['links'] = \in_array($links, [LinkConverter::LINKS_REMOVE, LinkConverter::LINKS_DIRECT], true) ? $links : LinkConverter::LINKS_KEEP;
        $imageLinks = (string) ($params->image_links ?? 'page');
        $options['image_links'] = \in_array($imageLinks, ['file', 'keep'], true) ? $imageLinks : 'page';
        $target = (string) ($params->target ?? LinkConverter::AUTO);
        // Free text: tag (default; the old value auto means the same) or image URL
        $options['target']    = $target === LinkConverter::URL ? LinkConverter::URL : LinkConverter::TAG;

        return $this->execute($options, function (JoomlaContentSource $source, JoomlaImageStore $images) use ($options): int {
            $written = false;
            $result  = (new ConvertLinksTask($source, $images))->run($options, function (array $result) use ($options, &$written): void {
                // The report has the SQL to undo the changes: it is saved and checked before anything is written
                $this->saveReport('convertlinks', $result, $options, true);
                $written = true;
            });

            $this->logConvert($result, $options);

            if (!$written && $options['report']) {
                $this->saveReport('convertlinks', $result, $options, false);
            }

            return TaskStatus::OK;
        });
    }

    /**
     * Unpublish unused images: scan the chosen part of the database for hard links and IDs.
     */
    private function unpublishUnused(ExecuteTaskEvent $event): int
    {
        $options = $this->options($event->getArgument('params'));

        return $this->execute($options, function (JoomlaContentSource $source, JoomlaImageStore $images) use ($options): int {
            $written = false;
            $result  = (new UnpublishUnusedTask($source, $images))->run($options, function (array $result) use ($options, &$written): void {
                $this->saveReport('unpublishunused', $result, $options, true);
                $written = true;
            });

            if (!$result['ok']) {
                $this->logTask(Text::_('PLG_TASK_JOOMGALLERYTASKS_LOG_NO_COLUMNS'), 'error');

                return TaskStatus::KNOCKOUT;
            }

            $this->logUnused($result, $options);

            if (!$written && $options['report']) {
                $this->saveReport('unpublishunused', $result, $options, false);
            }

            return TaskStatus::OK;
        });
    }

    /**
     * Folder of the reports: the path in the plugin options (an absolute path, can be outside the web root),
     * else the log folder of Joomla.
     */
    public static function reportDir(): string
    {
        $plugin = \Joomla\CMS\Plugin\PluginHelper::getPlugin('task', 'joomgallerytasks');
        $path   = \is_object($plugin) ? trim((string) (new \Joomla\Registry\Registry($plugin->params ?? '{}'))->get('report_path', '')) : '';

        if (ReportStore::isAbsolutePath($path)) {
            return rtrim($path, '/\\');
        }

        return rtrim((string) Factory::getApplication()->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/\\') . '/joomgallerytasks';
    }

    /**
     * Writes the report of a run: the full CSV (with the SQL and the SQL to undo it) and a short HTML summary.
     * Keeps the last few and logs where it is.
     *
     * @param   string  $task     convertlinks or unpublishunused.
     * @param   array   $result   The result of the task, with the rows in $result['report'].
     * @param   array   $options  The task options.
     * @param   bool    $strict   True before a run writes to the database: the report must be saved and checked, or an
     *                            exception stops the run before anything is changed.
     */
    private function saveReport(string $task, array $result, array $options, bool $strict): void
    {
        $t       = static fn (string $key): string => Text::_('PLG_TASK_JOOMGALLERYTASKS_' . $key);
        $dry     = $options['dry_run'];
        $columns = $task === 'convertlinks'
            ? ['table' => $t('REPORT_COL_TABLE'), 'column' => $t('REPORT_COL_COLUMN'), 'key' => $t('REPORT_COL_KEY'), 'action' => $t('REPORT_COL_ACTION'),
                'reason' => $t('REPORT_COL_REASON'), 'before' => $t('REPORT_COL_BEFORE'), 'after' => $t('REPORT_COL_AFTER')]
            : ['image_id' => $t('REPORT_COL_IMAGE'), 'title' => $t('REPORT_COL_TITLE'), 'category' => $t('REPORT_COL_CATEGORY'), 'status' => $t('REPORT_COL_STATUS'),
                'found' => $t('REPORT_COL_FOUND'), 'action' => $t('REPORT_COL_ACTION')];

        // The CSV has the SQL statement and the SQL to undo it, too
        $csvColumns = $columns + ['sql' => $t('REPORT_COL_SQL'), 'undo_sql' => $t('REPORT_COL_UNDO_SQL')];

        $rows = [];

        foreach ($result['report']['rows'] as $row) {
            $row['action'] = $t('REPORT_ACTION_' . strtoupper($row['action']));

            if (isset($row['reason']) && $row['reason'] !== '') {
                $row['reason'] = $t('REPORT_REASON_' . strtoupper($row['reason']));
            }

            if (isset($row['status'])) {
                $row['status'] = $t('REPORT_STATUS_' . strtoupper($row['status']));
            }

            $rows[] = $row;
        }

        $total = $result['report']['total'];
        $title = $t('TASK_' . strtoupper($task) . '_TITLE') . ($dry ? ' ' . $t('LOG_DRYRUN_SUFFIX') : '') . ' - ' . \Joomla\CMS\HTML\HTMLHelper::_('date', 'now', 'd-m-Y H:i');

        try {
            $store = new ReportStore(self::reportDir());
            $name  = $store->save(
                $task,
                ReportRenderer::csv($rows, $csvColumns),
                $this->summaryHtml($task, $result, $options, $title),
                $options['report_keep'],
                time(),
                '',
                ['transformation' => $options['transformation'] ?? '', 'target' => $options['target'] ?? '', 'dry_run' => $dry]
            );

            $store->verify($name, \count($rows));

            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_REPORT', $name, \count($rows), $total)
                . (\count($rows) < $total ? ' ' . Text::_('PLG_TASK_JOOMGALLERYTASKS_LOG_REPORT_TRUNCATED') : ''));
        }
        catch (\Throwable $e) {
            if ($strict) {
                throw new \RuntimeException(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_REPORT_FIRST', $e->getMessage()), 0, $e);
            }

            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_REPORT_ERROR', $e->getMessage()), 'warning');
        }
    }

    /**
     * The HTML page of a report: a short summary and a link to the CSV.
     */
    private function summaryHtml(string $task, array $result, array $options, string $title): string
    {
        $t    = static fn (string $key): string => Text::_('PLG_TASK_JOOMGALLERYTASKS_' . $key);
        $dry  = $options['dry_run'];
        // One setting per line (label => value), then the notes
        $mode = $dry ? $t('SETTING_MODE_DRY') : $t('SETTING_MODE_REAL');
        $line = [];

        if ($task === 'convertlinks') {
            $line[$t('TRANSFORMATION')] = $t('TRANSFORMATION_' . strtoupper($options['transformation']));

            if ($options['transformation'] === LinkConverter::ID2PATH) {
                $line[$t('LINKS')] = $t('LINKS_' . strtoupper($options['links']));
            }

            if ($options['transformation'] === LinkConverter::PATH2ID) {
                $line[$t('IMAGE_LINKS')] = $t('IMAGE_LINKS_' . strtoupper($options['image_links']));
            }

            if ($options['transformation'] === LinkConverter::PATH2ID) {
                $line[$t('TARGET')] = $t('TARGET_' . strtoupper($options['target']));
            }
        }

        $line[$t('SETTING_MODE_LABEL')] = $mode;

        if ($task === 'unpublishunused') {
            [$cats, $subcats, $age] = $this->filterTexts($options, $result);

            $line[$t('CATEGORIES')] = $cats;

            if ($options['categories']) {
                $line[$t('SUBCATS')] = $subcats;
            }

            $line[$t('MIN_AGE')] = $age;
        }

        $line[] = $t('REPORT_UNDO_NOTE');

        if ($task === 'convertlinks') {
            $totals = [
                $t('REPORT_SUM_COLUMNS')                                     => $result['columns'],
                $t('REPORT_SUM_ROWS_LINKS')                                  => array_sum(array_column($result['per_column'], 'rows')),
                $t($dry ? 'REPORT_SUM_CHANGED_DRY' : 'REPORT_SUM_CHANGED')   => $result['changed_rows'],
                $t('REPORT_SUM_LINKS')                                       => $result['links'],
            ];

            if ($result['skipped_tag']) {
                $totals[$t('REPORT_SUM_SKIPPED_TAG')] = $result['skipped_tag'];
            }

            foreach (['category_tags' => 'REPORT_SUM_CATEGORY_TAGS', 'unknown_tags' => 'REPORT_SUM_UNKNOWN_TAGS', 'options_not_kept' => 'REPORT_SUM_OPTIONS_NOT_KEPT'] as $key => $label) {
                if ($result[$key]) {
                    $totals[$t($label)] = $result[$key];
                }
            }

            if ($result['skipped']) {
                $totals[$t('REPORT_SUM_READONLY')] = implode(', ', $result['skipped']);
            }

            $perColumn = [];
            $samples   = [];

            foreach ($result['per_column'] as $label => $stat) {
                $perColumn[] = [$label, $stat['rows'], $stat['changed'], $stat['links'], $stat['skipped_tag']];
                $samples[$label] = \array_slice($stat['samples'], 0, 3);
            }

            $tables = [['title' => $t('REPORT_SUM_PER_COLUMN'), 'headings' => [$t('REPORT_COL_COLUMN'), $t('REPORT_SUM_ROWS_LINKS'), $t('REPORT_SUM_CHANGED_DRY'), $t('REPORT_SUM_LINKS'), $t('REPORT_SUM_SKIPPED_TAG')], 'rows' => $perColumn]];
        }
        else {
            $totals = [
                $t('REPORT_SUM_COLUMNS')                                      => $result['columns'],
                $t('REPORT_SUM_ROWS_SCANNED')                                 => $result['rows'],
                $t('REPORT_SUM_IMAGES')                                       => $result['images'],
                $t('REPORT_SUM_USED')                                         => $result['used'],
                $t($dry ? 'REPORT_SUM_UNUSED_DRY' : 'REPORT_SUM_UNUSED')      => \count($result['unused']),
            ];

            if ($result['too_new'] > 0) {
                $totals[$t('REPORT_SUM_TOO_NEW')] = $result['too_new'];
            }

            $perColumn = [];

            foreach ($result['per_column'] as $label => $count) {
                $perColumn[] = [$label, $count];
            }

            $unused = [];

            foreach ($result['report']['rows'] as $row) {
                if (($row['status'] ?? '') === 'unused' && \count($unused) < UnpublishUnusedTask::MAX_LIST) {
                    // The ID links to the edit page of the image in the backend
                    $unused[] = [
                        ['text' => (string) $row['image_id'], 'href' => Uri::root() . 'administrator/index.php?option=com_joomgallery&task=image.edit&id=' . (int) $row['image_id']],
                        $row['title'],
                        $row['category'],
                    ];
                }
            }

            $tables  = [
                ['title' => $t('REPORT_SUM_PER_COLUMN'), 'headings' => [$t('REPORT_COL_COLUMN'), $t('REPORT_SUM_ROWS_REFERENCE')], 'rows' => $perColumn],
                ['title' => $t('REPORT_SUM_UNUSED_LIST'), 'headings' => [$t('REPORT_COL_IMAGE'), $t('REPORT_COL_TITLE'), $t('REPORT_COL_CATEGORY')], 'rows' => $unused],
            ];
            $samples = [];
        }

        return ReportRenderer::summary($title, $line, $totals, $tables, $samples, $t('REPORT_SUM_CSV_LINK'));
    }
    /**
     * Opens a report: only for super users and with the token of the session. Called as
     * index.php?option=com_ajax&plugin=joomgallerytasks&group=task&format=raw&file=<name>.html|csv&<token>=1
     *
     * @param   mixed  $event  The com_ajax event.
     */
    public function onAjax($event = null): void
    {
        $app  = Factory::getApplication();
        $user = $app->getIdentity();

        if (!$user || !$user->authorise('core.admin')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        if (!Session::checkToken('get')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN_NOTICE'), 403);
        }

        $file    = basename((string) $app->getInput()->getString('file', ''));
        $content = (new ReportStore(self::reportDir()))->read($file);

        if ($content === null) {
            throw new \RuntimeException(Text::_('PLG_TASK_JOOMGALLERYTASKS_REPORT_NOT_FOUND'), 404);
        }

        if ($content !== null && str_ends_with($file, '.html')) {
            // The page has a link to its CSV; the secure link (with the token of this session) is made here
            $csv     = 'index.php?option=com_ajax&plugin=joomgallerytasks&group=task&format=raw&' . Session::getFormToken() . '=1&file=' . rawurlencode(basename($file, '.html') . '.csv');
            $content = str_replace(ReportRenderer::CSV_PLACEHOLDER, htmlspecialchars($csv, ENT_QUOTES, 'UTF-8'), $content);
        }

        if (str_ends_with($file, '.csv')) {
            $app->getDocument()->setMimeEncoding('text/csv');
            $app->setHeader('Content-Disposition', 'attachment; filename="' . $file . '"', true);
        }

        if ($event instanceof \Joomla\CMS\Event\Plugin\AjaxEvent) {
            $event->addResult($content);
        }
        elseif (\is_object($event) && method_exists($event, 'addResult')) {
            $event->addResult($content);
        }
    }
    /**
     * The options all working tasks share.
     *
     * @return  array{scope: string, extra_columns: string[], exclude_tables: string[], dry_run: bool}
     */
    private function options(object $params): array
    {
        // Write to database: off by default. A task that was saved with the old switch (dry run) keeps what it had.
        $write   = isset($params->write) ? (int) $params->write === 1 : (isset($params->dry_run) && (int) $params->dry_run === 0);
        $lines   = static fn (string $text): array => array_values(array_filter(array_map('trim', preg_split('~\R~', $text) ?: [])));
        // Tasks made before the list of columns have a scope; new tasks have none, and then only the chosen columns count
        $scope   = isset($params->scope) ? (string) $params->scope : 'selected';
        $columns = array_values(array_filter(array_map('trim', array_map('strval', (array) ($params->columns ?? [])))));
        $extra   = $lines((string) ($params->extra_columns ?? ''));

        if ($columns) {
            $scope = 'selected';
            $extra = array_merge($columns, $extra);
        }
        elseif (!\in_array($scope, ['articles', 'content_fields', 'database'], true)) {
            $scope = 'selected';
        }

        return [
            'scope'          => $scope,
            'extra_columns'  => $extra,
            'exclude_tables' => $lines((string) ($params->exclude_tables ?? '')),
            'dry_run'        => !$write,
            'db_prefix'      => $this->getDatabase()->getPrefix(),
            // A run that writes always saves its report: it has the SQL to undo the changes
            'report'         => $write || (int) ($params->report ?? 1) === 1,
            'report_max'     => max(0, (int) ($params->report_max ?? 5000)),
            'report_keep'    => max(1, (int) ($params->report_keep ?? 10)),
            // Unpublish unused images: only these categories (empty: all), with their subcategories, at least this many days old
            'categories'     => array_values(array_filter(array_map('intval', (array) ($params->categories ?? [])))),
            'subcats'        => (int) ($params->subcats ?? 0) === 1,
            'min_age'        => max(0, (int) ($params->min_age ?? 0)),
        ];
    }

    /**
     * Writes the result of Link conversion to the task log: a summary, the columns and examples with the text before and after.
     */
    /**
     * One line with the settings of a run (transformation, convert to, mode), for the log and the top of the report.
     */
    private function settingsLine(string $task, array $options, ?array $result = null): string
    {
        $t      = static fn (string $key): string => Text::_('PLG_TASK_JOOMGALLERYTASKS_' . $key);
        $mode   = $options['dry_run'] ? $t('SETTING_MODE_DRY') : $t('SETTING_MODE_REAL');

        if ($task !== 'convertlinks') {
            [$cats, $subcats, $age] = $this->filterTexts($options, $result);

            return Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_SETTINGS_UNUSED', $mode, $cats, $subcats, $age);
        }

        $links = $options['transformation'] === LinkConverter::ID2PATH
            ? ' ' . Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_SETTINGS_LINKS', $t('LINKS_' . strtoupper($options['links'])))
            : ($options['transformation'] === LinkConverter::PATH2ID
                ? ' ' . Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_SETTINGS_LINKS', $t('IMAGE_LINKS_' . strtoupper($options['image_links'])))
                : '');

        $transformation = $t('TRANSFORMATION_' . strtoupper($options['transformation']));

        if ($options['transformation'] !== LinkConverter::PATH2ID) {
            return Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_SETTINGS_OTHER', $transformation, $mode) . $links;
        }

        return Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_SETTINGS_CONVERT', $transformation, $t('TARGET_' . strtoupper($options['target'])), $mode) . $links;
    }

    /**
     * The filters of Unpublish unused images as text: categories, with subcategories, minimum age.
     *
     * @return  string[]
     */
    private function filterTexts(array $options, ?array $result): array
    {
        $t    = static fn (string $key): string => Text::_('PLG_TASK_JOOMGALLERYTASKS_' . $key);
        $cats = $result['filters']['categories'] ?? $options['categories'];

        return [
            $cats ? implode(', ', $cats) : $t('SETTING_ALL'),
            Text::_($options['subcats'] ? 'JYES' : 'JNO'),
            $options['min_age'] > 0 ? Text::plural('PLG_TASK_JOOMGALLERYTASKS_SETTING_DAYS', $options['min_age']) : $t('SETTING_NO_LIMIT'),
        ];
    }

    private function logConvert(array $result, array $options): void
    {
        $dry = $options['dry_run'];

        $this->logTask($this->settingsLine('convertlinks', $options));

        $this->logTask(Text::sprintf(
            $dry ? 'PLG_TASK_JOOMGALLERYTASKS_LOG_CONVERT_WOULD' : 'PLG_TASK_JOOMGALLERYTASKS_LOG_CONVERT_DONE',
            $result['changed_rows'],
            $result['changed_columns'],
            $result['links'],
            $result['columns'],
            $result['rows']
        ) . ($dry ? ' ' . Text::_('PLG_TASK_JOOMGALLERYTASKS_LOG_DRYRUN_SUFFIX') : ''));

        foreach ($result['per_column'] as $label => $stat) {
            $this->logTask(Text::sprintf(
                'PLG_TASK_JOOMGALLERYTASKS_LOG_COLUMN',
                $label,
                $stat['rows'],
                $stat['changed'],
                $stat['links']
            ));

            foreach ($stat['samples'] as $sample) {
                $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_CHANGE', $sample['key'], $sample['before'], $sample['after']));
            }
        }

        if ($result['skipped_tag']) {
            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_SKIPPED_TAG', $result['skipped_tag']), 'warning');
        }

        if ($result['skipped']) {
            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_SKIPPED', implode(', ', $result['skipped'])));
        }
    }

    /**
     * Writes the result of Unpublish unused images to the task log.
     */
    private function logUnused(array $result, array $options): void
    {
        $dry = $options['dry_run'];

        $this->logTask($this->settingsLine('unpublishunused', $options, $result));

        $this->logTask(Text::sprintf(
            'PLG_TASK_JOOMGALLERYTASKS_LOG_UNUSED_SUMMARY',
            $result['columns'],
            $result['rows'],
            $result['images'],
            $result['used'],
            \count($result['unused'])
        ) . ($dry ? ' ' . Text::_('PLG_TASK_JOOMGALLERYTASKS_LOG_DRYRUN_SUFFIX') : ''));

        foreach ($result['per_column'] as $label => $rows) {
            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_UNUSED_COLUMN', $label, $rows));
        }

        foreach ($result['unused_list'] as $image) {
            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_UNUSED_IMAGE', $image['id'], $image['title']));
        }

        if (\count($result['unused']) > \count($result['unused_list'])) {
            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_MORE', \count($result['unused']) - \count($result['unused_list'])));
        }

        foreach ($result['used_places'] as $id => $places) {
            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_USED_IMAGE', $id, implode(', ', $places)));
        }

        if (!$dry) {
            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_UNPUBLISHED', $result['unpublished']));
        }
    }
    /**
     * Runs a task with the Joomla database classes; a real run is one transaction.
     *
     * @param   array     $options  The task options.
     * @param   callable  $work     Gets the content source and the image store, returns the task status.
     */
    private function execute(array $options, callable $work): int
    {
        $db      = $this->getDatabase();
        $started = false;

        // Log texts in the language of the site, not of the administrator or cron job
        $this->loadSiteDefaultLanguage();

        try {
            if (!$options['dry_run']) {
                $db->transactionStart();
                $started = true;
            }

            $status = $work(new JoomlaContentSource($db), new JoomlaImageStore($db));

            if ($started) {
                $db->transactionCommit();
            }

            return $status;
        }
        catch (\Throwable $e) {
            if ($started) {
                try {
                    $db->transactionRollback();
                }
                catch (\Throwable $e2) {
                }
            }

            $this->logTask(Text::sprintf('PLG_TASK_JOOMGALLERYTASKS_LOG_ERROR', $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }
    }

    /**
     * Load the language files of the site's default language for the log texts.
     */
    private function loadSiteDefaultLanguage(): void
    {
        $default = \Joomla\CMS\Component\ComponentHelper::getParams('com_languages')->get('site', 'en-GB');

        Factory::getApplication()->getLanguage()->load('plg_task_joomgallerytasks', JPATH_PLUGINS . '/task/joomgallerytasks', $default, true);
    }
}
