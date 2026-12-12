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
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;


class JoomGalleryPlugin extends CMSPlugin implements SubscriberInterface
{
    protected $wa = false;

    public static function getSubscribedEvents(): array
    {
        return [
          'onContentPrepare' => 'replaceJGtags',
        ];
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

        $limit = (int) ($opts['limit'] ?? 0);

        return $limit > 0 ? \array_slice($images, 0, $limit) : $images;
    }

    function renderLinks(&$text, $accept_legacy_tags)
    {
        $regex_link = '/href="joomgallery:([0-9]+)([^}"]*)"/';

        if ($accept_legacy_tags) {
            $regex_link = '/href="(?:joomgallery|joomplulink):([0-9]+)([^}"]*)"/';
        }

        if(preg_match_all($regex_link, $text, $matches, PREG_SET_ORDER))
        {
            foreach($matches as $match)
            {
                $type = 'image';
                $opts = self::parseOptions($match[2]);

                    if (isset($opts['type'])) {
                        $type = $opts['type'];

                        if ($type == 'img') $type = 'image';

                        if ($type == 'thumb') $type = 'thumbnail';
                    }

                    if (($opts['view'] ?? '') == 'category') $type = 'category';
                    $output = 'href="'.JoomHelper::getViewRoute($type, $match[1]).'"';
                $text = str_replace($match[0], $output, $text);
            }
        }
        $regex_catlink = '/href="joomgallerycat:([0-9]+)"/';

        if(preg_match_all($regex_catlink, $text, $matches, PREG_SET_ORDER))
        {
            foreach($matches as $match)
            {
            $output = 'href="'.JoomHelper::getViewRoute('category', $match[1]).'"';
                $text = str_replace($match[0], $output, $text);
            }
        }
    }

    function renderTitles(&$text, $accept_legacy_tags)
    {
        $regex_alt  = '/alt="joomgallery:([0-9]+)"/';

        if (preg_match_all($regex_alt, $text, $matches, PREG_SET_ORDER))
        {
            foreach($matches as $match)
            {
                $image = JoomHelper::getRecord('image', $match[1]);

                if(!\is_null($image))
                {
                    $output = 'alt="'.htmlspecialchars((string) $image->title, ENT_QUOTES, 'UTF-8').'"';
                }
                else
                {
                    $output = 'alt="'.Text::_('PLG_JGAL_IMAGE_NOT_DISPLAYABLE').'"';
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

                    try {
                        $image = JoomHelper::getRecord('image', $match[1]);
                    }
                    catch (\Exception $e) {
                        Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');
                    }

                    if($image)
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
                    // TODO: add catlink if requested
                    // NB: joom-image has width:100% which prevents floating; check other classes?
                    $output = "<figure class=\"figure $figclass\">\n";

                    if ($linked) $output .= '<a href="'.JoomHelper::getViewRoute('image', $match[1]).'">';
                    $output .= '<img src="'.$imageurl.'" class="figure-img img-fluid rounded"'.self::sizeStyle($opts).' alt="'.htmlspecialchars((string) $image->title, ENT_QUOTES, 'UTF-8').'">'."\n";

                    if ($linked) $output .= '</a>';

                    if (isset($opts['caption'])) $output .= '<figcaption class="figure-caption '.$caption_align.'">'.htmlspecialchars((string) $image->title, ENT_QUOTES, 'UTF-8')."</figcaption>\n";
                    $output .= "</figure>\n";
                }
                else
                {
                    $output = '<p><b>'.Text::_('PLG_JGAL_IMAGE_NOT_DISPLAYABLE').'</b></p>';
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
            ->where($db->quoteName('c.published') . ' = 1');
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
        $list->setState('list.limit', '0');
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

                if (isset($opts['columns'])) $num_columns = (int) $opts['columns'];

                if (isset($opts['type'])) $image_type = self::normalizeType($opts['type'], $image_type, $this->imageTypes());

                if (!\is_null($catitem = $catModel->item))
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
                    $catimages = $this->fetchImages($catModel, $catids, $opts, $configs);
                    $app->input->set('id', $cache_id);

                    // Without limit the number of images of the JoomGallery settings is shown (all with pagination)
                    if (!isset($opts['limit']) && !$use_pagination) {
                        $opts['limit'] = (string) $configs->get('jg_category_view_numb_images', 12, 'INT');
                    }

                    $catimages = self::selectImages($catimages, $opts);
                    $numb_images = \count($catimages);

                    // Add and initialize the grid script
                    $iniJS  = 'window.joomGrid["1-'.$catitem->id.'"] = {';
                    $iniJS .= '  itemid: "1-' . $catitem->id . '",';
                    $iniJS .= '  pagination: ' . $use_pagination . ',';
                    $iniJS .= '  layout: "' . $category_class . '",';
                    $iniJS .= '  num_columns: ' . $num_columns . ',';
                    $iniJS .= '  numb_images: ' . $numb_images . ',';
                    $iniJS .= '  reloaded_images: ' . $reloaded_images . ',';
                    $iniJS .= '  lightbox: ' . ($lightbox ? 'true' : 'false') . ',';
                    $iniJS .= '  lightbox_params: {container: "lightgallery-1-'.$catitem->id.'", selector: ".lightgallery-item"},';
                    $iniJS .= '  thumbnails: ' . ($lightbox_thumbnails ? 'true' : 'false') . ',';
                    $iniJS .= '  zoom: ' . ($lightbox_zoom ? 'true' : 'false') . ',';
                    $iniJS .= '  justified: {height: '.$justified_height.', gap: '.$justified_gap.'}';
                    $iniJS .= '};';

                    $this->wa->useScript('com_joomgallery.joomgrid');
                    $this->wa->addInlineScript($iniJS, ['position' => 'after'], [], ['com_joomgallery.joomgrid']);

                    $imgsData = ['id' => '1-'.(int) $catitem->id, 'layout' => $category_class, 'items' => $catimages, 'num_columns' => (int) $num_columns,
                      'caption_align' => $caption_align, 'image_class' => $image_class, 'image_type' => $image_type, 'lightbox_type' => $lightbox_image, 'image_link' => $image_link,
                      'image_title' => (bool) $show_title, 'title_link' => $title_link, 'image_desc' => (bool) $show_description, 'image_date' => (bool) $show_imgdate,
                      'image_author' => (bool) $show_imgauthor, 'image_tags' => (bool) $show_tags,
                    ];
                    $output = LayoutHelper::render('joomgallery.grids.images', $imgsData, null, ['component' => 'com_joomgallery']);
                    $output .= "<script>\n".
                        "  // Add event listener to images\n".
                        "  let loadImg = function() {\n".
                        "    this.closest('.jg-image').classList.add('loaded');\n".
                        "  }\n".
                        "  let images = Array.from(document.getElementsByClassName('jg-image-thumb'));\n".
                        "  images.forEach(image => {\n".
                        "    image.addEventListener('load', loadImg);\n".
                        "  });\n".
                        "</script>\n";
                }
                else
                {
                    $output = Text::_('PLG_JGAL_CAT_NOT_FOUND');
                }
                $text = str_replace($match[0], $output, $text);
            }
        }
    }

    public function replaceJGtags(Event $event)
    {
        if (!$this->getApplication()->isClient('site')) {
            return;
        }

        [$context, $article, $params, $page] = array_values($event->getArguments());
        //if ($context !== "com_content.article" && $context !== "com_content.featured") return;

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
            $this->renderTitles($article->text, $legacy_tags);
            $this->renderLinks($article->text, $legacy_tags);
        }
        finally {
            $app->input->set('id', $oldId);
        }
    }
}
?>
