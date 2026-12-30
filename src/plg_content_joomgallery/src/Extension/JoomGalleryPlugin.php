<?php
/**
 * JoomGallery Content Plugin
 *
 * @package     JoomGallery.Plugin
 * @copyright   (C) 2024 - 2026 JoomGallery::ProjectTeam; Tazzios
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

namespace Tazzios\Plugin\Content\Joomgallery\Extension;

// no direct access
\defined('_JEXEC') || die;

use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;


class JoomGalleryPlugin extends CMSPlugin implements SubscriberInterface
{
    protected $wa = false;

    /** Why the last checked image is not shown: not_available, no_permission or load_error (language keys). */
    protected string $problem = 'not_available';

    /** Highest number of images a tag can show. */
    public const MAX_LIMIT = 200;

    /** Tags handled so far on this page (see the max_tags setting). */
    protected int $tagCount = 0;

    /** True when the script that marks loaded images is on the page. */
    protected bool $loadScriptAdded = false;

    /** Places that can be ticked in the settings (setting 'places'): value => context. */
    public const PLACES = [
        'article'  => 'com_content.article',
        'category' => 'com_content.category',
        'featured' => 'com_content.featured',
        'module'   => 'mod_custom.content',
        'contact'  => 'com_contact.contact',
    ];

    /** Places that are ticked when the setting was never saved. */
    public const DEFAULT_PLACES = ['article', 'category', 'featured', 'module'];

    /** Contexts handled when no switch is set (the places that default to on). */
    public const DEFAULT_CONTEXTS = ['com_content.article', 'com_content.category', 'com_content.featured', 'mod_custom.content'];

    /**
     * True when the context is in the list of switched-on places ($places, default: DEFAULT_CONTEXTS) or in the
     * extra list (separated by lines, spaces or commas). A '*' in the extra list allows every context.
     */
    public static function contextAllowed(string $context, string $extra = '', ?array $places = null): bool
    {
        $allowed = array_merge($places ?? self::DEFAULT_CONTEXTS, preg_split('/[\s,]+/', trim($extra), -1, PREG_SPLIT_NO_EMPTY));

        return \in_array($context, $allowed, true) || \in_array('*', $allowed, true);
    }

    /** A list setting as array: a saved array is kept, the comma separated default from the XML is split. */
    protected function listParam(string $name, array $default): array
    {
        $value = $this->params->get($name, null);

        if ($value === null) {
            return $default;
        }

        if (\is_string($value)) {
            $value = explode(',', $value);
        }

        return array_values(array_filter(array_map('trim', (array) $value), static fn ($v) => $v !== ''));
    }

    /** Contexts of the places that are ticked in the settings (setting never saved = the default places). */
    protected function enabledPlaces(): array
    {
        $chosen = $this->listParam('places', self::DEFAULT_PLACES);

        return array_values(array_filter(array_map(static fn ($p) => self::PLACES[$p] ?? null, $chosen)));
    }

    /**
     * Counts a tag and tells whether it may still be handled (max_tags setting, 0 = no limit).
     */
    protected function tagAllowed(): bool
    {
        $max = (int) $this->params->get('max_tags', 50);

        return $max <= 0 || ++$this->tagCount <= $max;
    }

    /**
     * True when the current visitor may see the record (image or category):
     * published and an access level of this visitor. A record that is not found is not shown.
     */
    protected function canView($record): bool
    {
        if (!$record || empty($record->id)) {
            return false;
        }

        $levels = Factory::getApplication()->getIdentity()->getAuthorisedViewLevels();

        return (int) ($record->published ?? 0) === 1 && \in_array((int) ($record->access ?? 0), $levels, true);
    }

    /**
     * Reports a problem to the administrators (visitors only see the fixed text).
     */
    protected function report(string $message, string $event = '', string $kind = '', int $id = 0): void
    {
        if ($event !== '') {
            $this->notifyAdmins($event, $kind, $id, $message);
        }
    }

    /**
     * Sends a private message (Users > Private Messages) to the administrators chosen in the plugin
     * settings. Settings: notify (on/off), notify_events (which situations: missing, norights, error), notify_groups (recipients),
     * notify_hours (the same record is reported at most once in that time; 0 = every time) and
     * notify_max_day (most reports per day in total; 0 = no limit). What was sent is kept in a small
     * file in the Joomla tmp folder. Never throws: a failing notification must not break the page.
     *
     * @param  string  $event  norights, missing or error
     * @param  string  $kind   image or category
     */
    protected function notifyAdmins(string $event, string $kind, int $id, string $detail): void
    {
        try {
            if (!$this->params->get('notify', 1) || !\in_array($event, $this->listParam('notify_events', ['missing', 'norights', 'error']), true)) {
                return;
            }

            $groups = array_filter(array_map('intval', (array) $this->params->get('notify_groups', [8])));

            if (!$groups || !$this->reportAllowed($kind . ':' . $id . ':' . $event)) {
                return;
            }

            $db   = Factory::getContainer()->get('DatabaseDriver');
            $page = \Joomla\CMS\Uri\Uri::current();
            $user = Factory::getApplication()->getIdentity();
            $who  = $user && !$user->guest ? 'user ' . (int) $user->id : 'guest';

            $esc = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');

            // Subject and text in the language of the recipient (administrator language, else the default one)
            $compose = function (Language $lang) use ($event, $kind, $id, $page, $who, $esc): array {
                $subject = \sprintf($lang->_('PLG_JGAL_MSG_SUBJECT_' . strtoupper($event)), $kind, $id);
                $body    = '<p>' . $esc($lang->_('PLG_JGAL_MSG_REASON_' . strtoupper($event))) . '</p><ul>'
                    . '<li>' . $esc($lang->_('PLG_JGAL_MSG_ITEM')) . ': ' . $esc($kind . ' ' . $id) . '</li>'
                    . '<li>' . $esc($lang->_('PLG_JGAL_MSG_PAGE')) . ': ' . $esc($page) . '</li>'
                    . '<li>' . $esc($lang->_('PLG_JGAL_MSG_VISITOR')) . ': ' . $esc($who) . '</li>'
                    . '</ul>';

                return [$subject, $body];
            };
            $languages = [];
            $default   = (string) ComponentHelper::getParams('com_languages')->get('administrator', 'en-GB');

            $query = (method_exists($db, 'createQuery') ? $db->createQuery() : $db->getQuery(true))
                ->select('DISTINCT ' . $db->quoteName('u.id'))
                ->from($db->quoteName('#__users', 'u'))
                ->join('INNER', $db->quoteName('#__user_usergroup_map', 'm') . ' ON m.user_id = u.id')
                ->whereIn($db->quoteName('m.group_id'), $groups)
                ->where($db->quoteName('u.block') . ' = 0');

            foreach ($db->setQuery($query)->loadColumn() as $userId) {
                $to = \Joomla\CMS\User\User::getInstance((int) $userId);

                // Only people who can open the private messages
                if (!$to->authorise('core.login.admin') || !$to->authorise('core.manage', 'com_messages')) {
                    continue;
                }

                $tag = (string) ($to->getParam('admin_language') ?: $default);

                if (!isset($languages[$tag])) {
                    try {
                        $lang = Factory::getContainer()->get(LanguageFactoryInterface::class)->createLanguage($tag, false);
                        $lang->load('plg_content_joomgallery', JPATH_ADMINISTRATOR);
                        $lang->load('plg_content_joomgallery', JPATH_PLUGINS . '/content/joomgallery');
                    }
                    catch (\Throwable $e) {
                        $lang = Factory::getApplication()->getLanguage();
                    }

                    $languages[$tag] = $compose($lang);
                }

                [$subject, $body] = $languages[$tag];

                $row = (object) [
                    'user_id_from' => (int) $userId,
                    'user_id_to'   => (int) $userId,
                    'date_time'    => Factory::getDate()->toSql(),
                    'state'        => 0,
                    'priority'     => 0,
                    'subject'      => $subject,
                    'message'      => $body,
                ];
                $db->insertObject('#__messages', $row);
            }
        }
        catch (\Throwable $e) {
            // Do not break the page
        }
    }

    /**
     * True when this record may be reported now, and notes it: not within notify_hours of the last report
     * of the same record and under notify_max_day reports in the last 24 hours. The state is a small
     * JSON file in the Joomla tmp folder.
     */
    protected function reportAllowed(string $key): bool
    {
        $file   = rtrim((string) Factory::getApplication()->get('tmp_path'), '/\\') . '/plg_content_joomgallery_notify.json';
        $hours  = (int) $this->params->get('notify_hours', 24);
        $maxDay = (int) $this->params->get('notify_max_day', 10);
        $now    = time();
        $handle = @fopen($file, 'c+');

        if (!$handle) {
            return false;
        }

        try {
            flock($handle, LOCK_EX);
            $state = json_decode((string) stream_get_contents($handle), true);
            $state = \is_array($state) ? $state : [];
            $sent  = \is_array($state['sent'] ?? null) ? $state['sent'] : [];

            // Forget what is older than a day or the interval, whichever is longer
            $keep = max(86400, $hours * 3600);
            $sent = array_filter($sent, static fn ($t) => \is_int($t) && $t > $now - $keep);

            $lastDay = \count(array_filter($sent, static fn ($t) => $t > $now - 86400));

            if (($hours > 0 && isset($sent[$key]) && $sent[$key] > $now - $hours * 3600) || ($maxDay > 0 && $lastDay >= $maxDay)) {
                return false;
            }

            $sent[$key] = $now;
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode(['sent' => $sent]));

            return true;
        }
        finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Reports why a record is not shown: missing (removed or not published) or no rights (access level).
     * Returns true when the record may be shown.
     */
    protected function checkRecord($record, string $kind, int $id): bool
    {
        if (!$record || empty($record->id) || (int) ($record->published ?? 0) !== 1) {
            $this->report(ucfirst($kind) . ' ' . $id . ' requested in a tag but it does not exist or is not published', 'missing', $kind, $id);

            return false;
        }

        if (!$this->canView($record)) {
            $this->report(ucfirst($kind) . ' ' . $id . ' requested in a tag but it is not accessible for this visitor (access level)', 'norights', $kind, $id);

            return false;
        }

        return true;
    }

    /**
     * Loads an image by id: null when it does not exist, false when loading failed (reported).
     */
    protected function loadImage(int $id)
    {
        try {
            return JoomHelper::getRecord('image', $id) ?: null;
        }
        catch (\Throwable $e) {
            $this->report('Image ' . $id . ' could not be loaded: ' . $e->getMessage(), 'error', 'image', $id);

            return false;
        }
    }

    /**
     * True when the visitor may see the image and its category.
     */
    protected function canViewImage($image, int $id = 0): bool
    {
        if ($image === false) {
            $this->problem = 'load_error';

            return false;
        }

        if (!$this->checkRecord($image, 'image', $id)) {
            $this->problem = self::visitorProblem($image);

            return false;
        }

        try {
            $category = JoomHelper::getRecord('category', (int) $image->catid);
        }
        catch (\Throwable $e) {
            $this->report('Category ' . (int) $image->catid . ' of image ' . $id . ' could not be loaded: ' . $e->getMessage(), 'error', 'category', (int) $image->catid);
            $this->problem = 'load_error';

            return false;
        }

        if (!$this->checkRecord($category, 'category', (int) $image->catid)) {
            $this->problem = self::visitorProblem($category);

            return false;
        }

        return true;
    }

    /** not_available (missing or unpublished) or no_permission (access level), for a record the visitor may not see. */
    protected static function visitorProblem($record): string
    {
        return (!$record || empty($record->id) || (int) ($record->published ?? 0) !== 1) ? 'not_available' : 'no_permission';
    }

    /** Fixed message for the visitor about the last problem; $kind is image or category. */
    protected function problemMessage(string $kind): string
    {
        return Text::_('PLG_JGAL_' . strtoupper($kind) . '_' . strtoupper($this->problem));
    }

    /** Same message as one inline, escaped span, so it does not break the paragraph around the tag. */
    protected function problemNotice(string $kind): string
    {
        return '<span class="jg-notice" style="display:inline-block;padding:.25em .6em;border:1px solid #d9a3a3;border-radius:.25rem;background:#fdf0f0;color:#8a1f1f;font-size:.9em">' . htmlspecialchars($this->problemMessage($kind), ENT_QUOTES, 'UTF-8') . '</span>';
    }

    /**
     * Makes text from the database safe to place in a tag-processed page: no { or } so a title
     * can not become a tag itself (the tags are replaced one kind after the other).
     */
    protected static function safeText(string $text): string
    {
        return strtr(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), ['{' => '&#123;', '}' => '&#125;']);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepare' => 'replaceJGtags',
        ];
    }

    /**
     * A flag option: set without a value or with a value other than 0, no, false or off.
     */
    public static function isOn(string $value): bool
    {
        return !\in_array(strtolower(trim($value)), ['', '0', 'no', 'false', 'off'], true);
    }

    /**
     * Parses tag options. Options may be separated by '|' and/or spaces,
     * e.g. 'type=thumbnail align=right' or 'type=thumbnail|align=right'.
     * A bare word (e.g. 'caption', 'nolink') becomes a flag with value '1'.
     */
    public static function parseOptions(string $raw): array
    {
        $raw = str_replace('&nbsp;', ' ', $raw);
        $out = [];

        foreach (preg_split('/[|\s]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $kv = explode('=', $part, 2);
            $out[strtolower($kv[0])] = isset($kv[1]) ? trim($kv[1], '"\'') : '1';
        }

        return $out;
    }

    /**
     * Sorts the images of a category.
     *
     * $sort: ordering (gallery order), title, date (image date), created, id, hits, downloads or random.
     * $dir:  asc or desc. Unknown values leave the order as JoomGallery gives it.
     */
    public static function sortImages(array $images, string $sort, string $dir = 'asc'): array
    {
        $fields = ['ordering' => 'ordering', 'title' => 'title', 'date' => 'date', 'created' => 'created_time',
            'id' => 'id', 'hits' => 'hits', 'downloads' => 'downloads'];
        $sort = strtolower($sort);

        if ($sort === 'random') {
            shuffle($images);

            return $images;
        }

        if (!isset($fields[$sort])) {
            return $images;
        }

        $field = $fields[$sort];
        $get   = static fn ($image) => \is_array($image) ? ($image[$field] ?? null) : ($image->$field ?? null);
        $desc  = strtolower($dir) === 'desc' ? -1 : 1;

        usort($images, static function ($a, $b) use ($get, $field, $desc) {
            $x = $get($a);
            $y = $get($b);
            $result = $field === 'title' ? strnatcasecmp((string) $x, (string) $y) : ($x <=> $y);

            return $result * $desc;
        });

        return $images;
    }

    /**
     * Picks the images to show from the tag options:
     * sort (and dir) -> top (the first X of the sorted list) -> shuffle -> limit (show Y).
     */
    public static function selectImages(array $images, array $opts): array
    {
        if (isset($opts['sort'])) {
            $images = self::sortImages($images, $opts['sort'], $opts['dir'] ?? 'asc');
        }

        $top = (int) ($opts['top'] ?? 0);

        if ($top > 0) {
            $images = \array_slice($images, 0, $top);
        }

        if (($opts['shuffle'] ?? '0') !== '0') {
            shuffle($images);
        }

        $limit = min(self::MAX_LIMIT, (int) ($opts['limit'] ?? 0));

        return $limit > 0 ? \array_slice($images, 0, $limit) : $images;
    }

    function renderLinks(&$text, $accept_legacy_tags)
    {
        $regex_link = '/href="joomgallery:([0-9]+)([^}"]*)"/';

        if ($accept_legacy_tags) {
            $regex_link = '/href="(?:joomgallery|joomplulink|joomplu):([0-9]+)([^}"]*)"/';
        }

        if(preg_match_all($regex_link, $text, $matches, PREG_SET_ORDER))
        {
            foreach($matches as $match)
            {
                $type = 'image';
                $opts = self::parseOptions($match[2]);

                    // Only the known types: anything else would put free text in the route
                    if (isset($opts['type'])) {
                        $type = self::normalizeType($opts['type'], 'image', $this->imageTypes());
                        $type = $type === 'detail' ? 'image' : $type;
                    }

                    if (($opts['view'] ?? '') == 'category') $type = 'category';
                    $id = $match[1];

                    // JoomGallery 3 only (legacy tags): catlink=1 links to the category of the image
                    if ($accept_legacy_tags && self::isOn($opts['catlink'] ?? '0') && $type !== 'category') {
                        $linked = $this->loadImage((int) $match[1]);

                        if ($linked && !empty($linked->catid)) {
                            $type = 'category';
                            $id   = $linked->catid;
                        }
                    }

                    // type=thumbnail or original (or a type made in JoomGallery): the link goes to that image file, as in JoomGallery 3.
                    // There is no view with the name of the type, so a route would end on the home page.
                    $target = ($type !== 'image' && $type !== 'category')
                        ? JoomHelper::getImg($id, $type)
                        : JoomHelper::getViewRoute($type, $id);

                    $output = 'href="'.htmlspecialchars((string) $target, ENT_QUOTES, 'UTF-8').'"';
                $text = str_replace($match[0], $output, $text);
            }
        }
        $regex_catlink = '/href="joomgallerycat:([0-9]+)"/';

        if(preg_match_all($regex_catlink, $text, $matches, PREG_SET_ORDER))
        {
            foreach($matches as $match)
            {
            $output = 'href="'.htmlspecialchars((string) JoomHelper::getViewRoute('category', $match[1]), ENT_QUOTES, 'UTF-8').'"';
                $text = str_replace($match[0], $output, $text);
            }
        }
    }

    /**
     * Editor-made image (a link around an img, or an img) of an image the visitor may not see:
     * replaced as a whole by the notice, so no link or broken image is left.
     */
    function renderBlocked(&$text, $accept_legacy_tags)
    {
        $scheme = $accept_legacy_tags ? '(?:joomgallery|joomplulink|joomplu)' : 'joomgallery';
        $altScheme = $accept_legacy_tags ? '(?:joomgallery|joomplu)' : 'joomgallery';
        $replace = function (array $match): string {
            $image = $this->tagAllowed() ? $this->loadImage((int) $match[1]) : null;

            return $this->canViewImage($image, (int) $match[1]) ? $match[0] : $this->problemNotice('image');
        };

        $text = preg_replace_callback('/<a\b[^>]*\bhref="' . $scheme . ':([0-9]+)(?![0-9])[^"]*"[^>]*>(?:(?!<\/a>).)*?<img\b(?:(?!<\/a>).)*<\/a>/is', $replace, $text) ?? $text;
        // The editor writes a normal route as href and joomgallery:ID only in the alt of the img
        $text = preg_replace_callback('/<a\b[^>]*>(?:(?!<\/a>).)*?<img\b[^>]*\balt="' . $altScheme . ':([0-9]+)"(?:(?!<\/a>).)*<\/a>/is', $replace, $text) ?? $text;
        $text = preg_replace_callback('/<img\b[^>]*\balt="' . $altScheme . ':([0-9]+)"[^>]*>/i', $replace, $text) ?? $text;
    }

    /**
     * Legacy tags only: JoomGallery image URLs in img src: short type names (thumb, orig, img, image) become the real type
     */
    function renderImageUrls(&$text)
    {
        $text = preg_replace_callback('/<img\b[^>]*\bsrc="[^"]*option=com_joomgallery[^"]*"/i', function (array $match): string {
            return preg_replace_callback('/([?&;])type=([a-z]+)/i', function (array $m): string {
                return $m[1] . 'type=' . self::normalizeType($m[2], $m[2]);
            }, $match[0]) ?? $match[0];
        }, $text) ?? $text;
    }

    function renderTitles(&$text, $accept_legacy_tags)
    {
        $regex_alt  = $accept_legacy_tags ? '/alt="(?:joomgallery|joomplu):([0-9]+)"/' : '/alt="joomgallery:([0-9]+)"/';

        if (preg_match_all($regex_alt, $text, $matches, PREG_SET_ORDER))
        {
            foreach($matches as $match)
            {
                $image = $this->tagAllowed() ? $this->loadImage((int) $match[1]) : null;

                if($this->canViewImage($image, (int) $match[1]))
                {
                    $output = 'alt="'.self::safeText((string) $image->title).'"';
                }
                else
                {
                    $output = 'alt="'.htmlspecialchars($this->problemMessage('image'), ENT_QUOTES, 'UTF-8').'"';
                }
                $text = str_replace($match[0], $output, $text);
            }
        }
    }

    public function renderImages(&$text, $accept_legacy_tags)
    {
        $regex_tag  = '/{joomgallery:([0-9]+)([^}"]*)}/';

        if ($accept_legacy_tags) {
            $regex_tag = '/{(?:joomgallery|joomplu):([0-9]+)([^}"]*)}/';
        }

        if(preg_match_all($regex_tag, $text, $matches, PREG_SET_ORDER))
        {
            $params = ComponentHelper::getParams('com_joomgallery');
            $caption_align = $params->get('jg_category_view_caption_align', 'center', 'STRING');
            $align = '';

            foreach($matches as $match)
            {
                    $type = 'detail';
                    $linked = true;
                    $image = null;

                    $image = $this->tagAllowed() ? $this->loadImage((int) $match[1]) : null;

                    // Not published or no access for this visitor: same message as for a missing image
                    if($this->canViewImage($image, (int) $match[1]))
                    {
                        $figclass = 'joom-image text-center';
                        $opts = self::parseOptions($match[2]);
                        $linked = !isset($opts['nolink']) && ($opts['linked'] ?? '1') !== '0';
                        $floatfig = ($opts['float'] ?? '1') !== '0';
                        $align = $opts['align'] ?? '';
                        // The editor button writes type=image for the detail size

                        if (isset($opts['type'])) $type = self::normalizeType($opts['type'], $type, $this->imageTypes());

                        if ($floatfig) {
                            if ($align=='left') $figclass = 'jg-image float-start';

                            if ($align=='right') $figclass = 'jg-image float-end';
                        }
                        else {
                            if ($align=='left') $figclass='joom-image text-start';

                            if ($align=='right') $figclass='joom-image text-end';
                        }

                    $imageurl = JoomHelper::getImg($match[1], $type);
                    // JoomGallery 3 only (legacy tags): catlink=1 links to the category of the image
                    $linkroute = ($accept_legacy_tags && self::isOn($opts['catlink'] ?? '0') && !empty($image->catid))
                        ? JoomHelper::getViewRoute('category', $image->catid)
                        : JoomHelper::getViewRoute('image', $match[1]);
                    // NB: joom-image has width:100% which prevents floating; check other classes?
                    $output = "<figure class=\"figure $figclass\">\n";

                    if ($linked) $output .= '<a href="'.htmlspecialchars((string) $linkroute, ENT_QUOTES, 'UTF-8').'">';
                    $output .= '<img src="'.htmlspecialchars((string) $imageurl, ENT_QUOTES, 'UTF-8').'" class="figure-img img-fluid rounded'.self::extraClasses($opts).'"'.self::sizeStyle($opts).' alt="'.self::safeText((string) $image->title).'">'."\n";

                    if ($linked) $output .= '</a>';

                    if (isset($opts['caption'])) $output .= '<figcaption class="figure-caption '.htmlspecialchars((string) $caption_align, ENT_QUOTES, 'UTF-8').'">'.self::safeText((string) $image->title)."</figcaption>\n";
                    $output .= "</figure>\n";
                }
                else
                {
                    $output = $this->problemNotice('image');
                }

                $text = str_replace($match[0], $output, $text);
            }
        }
    }

    /**
     * Image type from a tag option. Accepts thumbnail, detail and original (also thumb, orig, image, img)
     * and the types in $custom ([lower case name or alias => type name], the types made in JoomGallery).
     * Anything else gives the default.
     */
    public static function normalizeType(string $type, string $default, array $custom = []): string
    {
        $map = ['thumbnail' => 'thumbnail', 'thumb' => 'thumbnail', 'detail' => 'detail', 'image' => 'detail',
            'img' => 'detail', 'original' => 'original', 'orig' => 'original'];

        return ($map + $custom)[strtolower($type)] ?? $default;
    }

    /**
     * All image types of JoomGallery, including the ones an administrator made:
     * [lower case type name or alias => type name]. Without database access only the built in ones are known.
     */
    protected function imageTypes(): array
    {
        static $types = null;

        if ($types !== null) {
            return $types;
        }

        $types = [];

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $query = (method_exists($db, 'createQuery') ? $db->createQuery() : $db->getQuery(true))
                ->select($db->quoteName(['typename', 'type_alias']))
                ->from($db->quoteName('#__joomgallery_img_types'));
            $db->setQuery($query);

            foreach ($db->loadObjectList() as $row) {
                $types[strtolower((string) $row->typename)] = (string) $row->typename;

                if (!empty($row->type_alias)) {
                    $types[strtolower((string) $row->type_alias)] = (string) $row->typename;
                }
            }
        }
        catch (\Throwable $e) {
            // keep the built in types
        }

        return $types;
    }

    /**
     * CSS classes from the class option, for example class=border,shadow.
     * Only letters, digits, hyphens and underscores are kept.
     */
    public static function extraClasses(array $opts): string
    {
        if (empty($opts['class'])) {
            return '';
        }
        $classes = [];

        foreach (preg_split('/[,;]+/', (string) $opts['class'], -1, PREG_SPLIT_NO_EMPTY) as $c) {
            $c = preg_replace('/[^A-Za-z0-9_-]/', '', $c);

            if ($c !== '' && $c !== null) {
                $classes[] = $c;
            }
        }

        return $classes ? ' ' . implode(' ', array_unique($classes)) : '';
    }

    /**
     * Size of an image from the width and height options, as a style attribute.
     * A plain number is pixels; px, %, em, rem, vw and vh are accepted too. Anything else is ignored.
     */
    public static function sizeStyle(array $opts): string
    {
        $css = [];

        foreach (['width', 'height'] as $key) {
            if (isset($opts[$key]) && preg_match('/^(\d+(?:\.\d+)?)(px|%|em|rem|vw|vh)?$/i', $opts[$key], $m)) {
                $css[] = $key . ':' . $m[1] . (strtolower($m[2] ?? '') ?: 'px');
            }
        }

        if (\count($css) === 2) {
            $css[] = 'object-fit:cover';
        }

        return $css ? ' style="' . implode(';', $css) . '"' : '';
    }

    /**
     * Turns '3', '3,5' or '3, 5, 3' into [3, 5].
     */
    public static function parseIds(string $raw): array
    {
        $ids = array_map('intval', preg_split('/\s*,\s*/', trim($raw), -1, PREG_SPLIT_NO_EMPTY));

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Ids of all categories below the given ones (any depth).
     */
    protected function descendantIds(array $ids): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        // createQuery() exists from Joomla 5.2, the old way is the fallback for older versions
        $query = (method_exists($db, 'createQuery') ? $db->createQuery() : $db->getQuery(true))
            ->select('DISTINCT c.id')
            ->from($db->quoteName('#__joomgallery_categories', 'c'))
            ->join('INNER', $db->quoteName('#__joomgallery_categories', 'p') . ' ON c.lft > p.lft AND c.rgt < p.rgt')
            ->whereIn($db->quoteName('p.id'), $ids)
            ->where($db->quoteName('c.published') . ' = 1')
            ->whereIn($db->quoteName('c.access'), Factory::getApplication()->getIdentity()->getAuthorisedViewLevels());
        $db->setQuery($query);

        return array_map('intval', $db->loadColumn());
    }

    /**
     * Loads all images of the categories (not only the first page), with the same filters
     * as JoomGallery uses for the category view. Sorting, top and limit are done afterwards.
     */
    protected function fetchImages($catModel, array $catids, array $opts, $configs): array
    {
        if (($opts['subcats'] ?? '0') !== '0') {
            $catids = array_values(array_unique(array_merge($catids, $this->descendantIds($catids))));
        }

        $app  = Factory::getApplication();
        $user = $app->getIdentity();
        $list = $catModel->component->getMVCFactory()->createModel('images', 'site', ['context' => 'com_joomgallery.category.images']);
        $list->setSearchProvider('sql');
        $list->getState();

        $fields = ['id', 'alias', 'catid', 'title', 'description', 'filename', 'filesystem', 'author', 'date', 'hits',
            'votes', 'votesum', 'ordering', 'created_time', 'downloads'];
        $list->setState('list.select', array_map(static fn ($f) => 'a.' . $f, $fields));
        $list->setState('filter.category', $catids);
        $list->setState('filter.access', $user->getAuthorisedViewLevels());
        $list->setState('filter.published', 1);
        $list->setState('filter.showunapproved', 0);
        // Everything is only needed when the list is sorted, cut or shuffled afterwards; otherwise the limit goes in the query
        $needsAll = isset($opts['sort']) || isset($opts['top']) || ($opts['shuffle'] ?? '0') !== '0';
        $list->setState('list.limit', $needsAll ? '5000' : (string) max(1, min(1000, (int) ($opts['fetchlimit'] ?? 1000))));
        $list->setState('list.start', 0);
        $list->setState('list.ordering', '');
        $list->setState('list.fullordering', $configs->get('jg_category_view_ord_images', 'a.date ASC', 'STRING'));

        return (array) $list->getItems();
    }

    public function renderCat(&$text, $accept_legacy_tags)
    {
        $regex_cat  = '/{joomgallerycat:([0-9]+(?:\s*,\s*[0-9]+)*)([^}]*)}/';

        if ($accept_legacy_tags) {
            $regex_cat  = '/{(?:joomgallerycat|joomplucat):([0-9]+(?:\s*,\s*[0-9]+)*)([^}]*)}/';
        }

        if(preg_match_all($regex_cat, $text, $matches, PREG_SET_ORDER))
        {
            foreach($matches as $match)
            {
                try {
                    $output = $this->renderCatTag($match);
                }
                catch (\Throwable $e) {
                    // No exception text for visitors
                    $this->report('Category tag {joomgallerycat:' . $match[1] . '} failed: ' . $e->getMessage(), 'error', 'category', (int) $match[1]);
                    $this->problem = 'load_error';
                    $output = $this->problemNotice('category');
                }

                $text = str_replace($match[0], $output, $text);
            }
        }
    }

    /**
     * Output for one {joomgallerycat:...} tag.
     */
    protected function renderCatTag(array $match): string
    {
        {
            {
                if (!$this->tagAllowed()) {
                    return '';
                }

                $app = \Joomla\CMS\Factory::getApplication();
                $joomgallery = $app->bootComponent('com_joomgallery')->getMVCFactory();

                $catids = self::parseIds($match[1]);
                $catid  = $catids[0];

                // The category model reads the request id (here: the article id), so point it to the category.
                $oldId = $app->input->getInt('id');
                $app->input->set('id', $catid);
                $catModel = $joomgallery->createModel('Category', 'site');
                $catModel->getItem($catid);
                $catModel->component->createConfig('com_joomgallery.category', $catid, true);
                $app->input->set('id', $oldId);
                $configs = $catModel->component->getConfig();
                // Subcategory params
                $subcategory_class          = $configs->get('jg_category_view_subcategory_class', 'masonry', 'STRING');

                // Image params
                $category_class   = $configs->get('jg_category_view_class', 'masonry', 'STRING');;
                $num_columns      = $configs->get('jg_category_view_num_columns', 6, 'INT');
                $image_type       = $configs->get('jg_category_view_type_images', 'thumbnail', 'STRING');
                $caption_align    = $configs->get('jg_category_view_caption_align', 'right', 'STRING');
                $image_class      = $configs->get('jg_category_view_image_class', '', 'STRING');
                $justified_height = $configs->get('jg_category_view_justified_height', 320, 'INT');
                $justified_gap    = $configs->get('jg_category_view_justified_gap', 5, 'INT');
                $show_title       = $configs->get('jg_category_view_images_show_title', 0, 'INT');
                $use_pagination   = $configs->get('jg_category_view_pagination', 0, 'INT');
                $reloaded_images  = $configs->get('jg_category_view_number_of_reloaded_images', 3, 'INT');
                $image_link       = $configs->get('jg_category_view_image_link', 'defaultview', 'STRING');
                $title_link       = $configs->get('jg_category_view_title_link', 'defaultview', 'STRING');
                $lightbox_image   = $configs->get('jg_category_view_lightbox_image', 'detail', 'STRING');
                $lightbox_thumbnails = $configs->get('jg_lightbox_thumbnails', 0, 'INT');
                $lightbox_zoom       = $configs->get('jg_lightbox_zoom', 0, 'INT');
                $show_description = $configs->get('jg_category_view_show_description', 0, 'INT');
                $show_imgdate     = $configs->get('jg_category_view_show_imgdate', 0, 'INT');
                $show_imgauthor   = $configs->get('jg_category_view_show_imgauthor', 0, 'INT');
                $show_tags        = $configs->get('jg_category_view_show_tags', 0, 'INT');

                $opts = self::parseOptions($match[2]);

                if (isset($opts['columns'])) $num_columns = max(1, min(12, (int) $opts['columns']));

                if (isset($opts['type'])) $image_type = self::normalizeType($opts['type'], $image_type, $this->imageTypes());

                if (!\is_null($catitem = $catModel->item) && $this->canView($catitem))
                {
                    // Import CSS & JS
                    if($subcategory_class == 'masonry' || $category_class == 'masonry')
                    {
                        $this->wa->useScript('com_joomgallery.masonry');
                    }

                    if($category_class == 'justified')
                    {
                        $this->wa->useScript('com_joomgallery.justified');
                        $this->wa->addInlineStyle('.jg-images[class*=" justified-"] .jg-image-caption-hover { right: ' . $justified_gap . 'px; }');
                    }

                    $lightbox = false;

                    if($image_link == 'lightgallery' || $title_link == 'lightgallery')
                    {
                        $lightbox = true;

                        $this->wa->useScript('com_joomgallery.lightgallery');
                        $this->wa->useScript('com_joomgallery.lg-hash');
                        $this->wa->useScript('com_joomgallery.lg-thumbnail');
                        $this->wa->useScript('com_joomgallery.lg-zoom');
                        $this->wa->useStyle('com_joomgallery.lightgallery-bundle');
                    }

                    $cache_id = $app->input->getInt('id', null);
                    $app->input->set('id', $catid);

                    // Without limit the number of images of the JoomGallery settings is shown (all with pagination)
                    if (!isset($opts['limit']) && !$use_pagination) {
                        $opts['limit'] = (string) $configs->get('jg_category_view_numb_images', 12, 'INT');
                    }

                    $opts['limit'] = (string) min(self::MAX_LIMIT, (int) $opts['limit']);
                    // Plain list: the query gets the limit. Otherwise (sort/top/shuffle) all are loaded, but never more than 1000.
                    $opts['fetchlimit'] = (int) $opts['limit'] > 0 ? (string) (int) $opts['limit'] : '1000';
                    $catimages = $this->fetchImages($catModel, $catids, $opts, $configs);
                    $app->input->set('id', $cache_id);

                    $catimages = self::selectImages($catimages, $opts);
                    $numb_images = \count($catimages);

                    // Add and initialize the grid script
                    $gridId = '1-' . (int) $catitem->id;
                    $grid   = [
                        'itemid'          => $gridId,
                        'pagination'      => (int) $use_pagination,
                        'layout'          => (string) $category_class,
                        'num_columns'     => (int) $num_columns,
                        'numb_images'     => (int) $numb_images,
                        'reloaded_images' => (int) $reloaded_images,
                        'lightbox'        => (bool) $lightbox,
                        'lightbox_params' => ['container' => 'lightgallery-' . $gridId, 'selector' => '.lightgallery-item'],
                        'thumbnails'      => (bool) $lightbox_thumbnails,
                        'zoom'            => (bool) $lightbox_zoom,
                        'justified'       => ['height' => (int) $justified_height, 'gap' => (int) $justified_gap],
                    ];
                    $iniJS = 'window.joomGrid[' . json_encode($gridId) . '] = '
                        . json_encode($grid, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';

                    $this->wa->useScript('com_joomgallery.joomgrid');
                    $this->wa->addInlineScript($iniJS, ['position' => 'after'], [], ['com_joomgallery.joomgrid']);

                    $imgsData = ['id' => '1-'.(int) $catitem->id, 'layout' => $category_class, 'items' => $catimages, 'num_columns' => (int) $num_columns,
                        'caption_align' => $caption_align, 'image_class' => $image_class, 'image_type' => $image_type, 'lightbox_type' => $lightbox_image, 'image_link' => $image_link,
                        'image_title' => (bool) $show_title, 'title_link' => $title_link, 'image_desc' => (bool) $show_description, 'image_date' => (bool) $show_imgdate,
                        'image_author' => (bool) $show_imgauthor, 'image_tags' => (bool) $show_tags,
                    ];
                    $output = LayoutHelper::render('joomgallery.grids.images', $imgsData, null, ['component' => 'com_joomgallery']);

                    // Loaded-class script: once per page, in its own scope
                    if (!$this->loadScriptAdded) {
                        $this->loadScriptAdded = true;
                        $this->wa->addInlineScript(
                            "document.addEventListener('DOMContentLoaded', function () {\n" .
                            "  document.querySelectorAll('.jg-image-thumb').forEach(function (image) {\n" .
                            "    var mark = function () { var box = image.closest('.jg-image'); if (box) { box.classList.add('loaded'); } };\n" .
                            "    if (image.complete) { mark(); } else { image.addEventListener('load', mark); }\n" .
                            "  });\n" .
                            '});'
                        );
                    }
                }
                else
                {
                    $this->problem = self::visitorProblem($catitem);
                    $output = $this->problemNotice('category');
                }

                return $output;
            }
        }
    }

    public function replaceJGtags(Event $event)
    {
        if (!$this->getApplication()->isClient('site')) {
            return;
        }

        [$context, $article, $params, $page] = array_values($event->getArguments());

        if (!self::contextAllowed((string) $context, (string) $this->params->get('contexts', ''), $this->enabledPlaces())) {
            return;
        }

        $text = $article->text; // text of the article

        if (strpos($article->text, 'joomgallery') === false && strpos($article->text, 'joomplu') === false)
        {
            return;
        }

        $language = Factory::getApplication()->getLanguage();
        $language->load('com_joomgallery', JPATH_ADMINISTRATOR . '/components/com_joomgallery');
        $language->load('com_joomgallery', JPATH_BASE . '/components/com_joomgallery');
        $language->load('plg_content_joomgallery', JPATH_BASE . '/plugins/content/joomgallery');

        // Check existence of JoomGallery and include the interface class
        if(!\Joomla\CMS\Component\ComponentHelper::isEnabled('com_joomgallery'))
        {
            $output = '<p><b>'.Text::_('PLG_JGAL_JG_NOT_INSTALLED').'</b></p>';
            $article->text  = $output.$article->text;

            return;
        }

        $app = Factory::getApplication();
        $this->wa = $app->getDocument()->getWebAssetManager();
        $this->wa->getRegistry()->addExtensionRegistryFile('com_joomgallery');
        $this->wa->useStyle('com_joomgallery.site');
        $this->wa->useStyle('com_joomgallery.jg-icon-font');

        $legacy_tags = 0;

        if ($this->params->get('accept_legacy_tags')) $legacy_tags = 1;
        // JoomGallery models read the request id (here: the article id) as their own id, so hide it while rendering.
        $oldId = $app->input->get('id');
        $app->input->set('id', null);

        try {
            $this->renderImages($article->text, $legacy_tags);
            $this->renderCat($article->text, $legacy_tags);
            $this->renderBlocked($article->text, $legacy_tags);
            $this->renderTitles($article->text, $legacy_tags);

            if ($legacy_tags) {
                $this->renderImageUrls($article->text);
            }
            $this->renderLinks($article->text, $legacy_tags);
        }
        finally {
            $app->input->set('id', $oldId);
        }
    }
}
?>
