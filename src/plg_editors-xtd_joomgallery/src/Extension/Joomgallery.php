<?php
/**
 * JoomGallery Editor Button Plugin 'JoomGallery'
 *
 * @copyright  2011 - 2026 JoomGallery::ProjectTeam; Tazzios
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Tazzios\Plugin\EditorsXtd\Joomgallery\Extension;

\defined('_JEXEC') || die;

use Joomla\CMS\Editor\Button\Button;
use Joomla\CMS\Event\Editor\EditorButtonsSetupEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;

/**
 * Editor button to insert JoomGallery images into content.
 */
final class Joomgallery extends CMSPlugin implements SubscriberInterface
{
  protected $autoloadLanguage = true;

  public static function getSubscribedEvents(): array
  {
    return [
        'onEditorButtonsSetup' => 'onEditorButtonsSetup',
    ];
  }

  /**
   * Registers the button.
   */
  public function onEditorButtonsSetup(EditorButtonsSetupEvent $event): void
  {
    if (\in_array($this->_name, $event->getDisabledButtons())) {
      return;
    }

    $app = $this->getApplication();

    if (!$app->getIdentity()->id) {
      return;
    }

    // Uploading and creating categories needs the right to create in JoomGallery (front-end and back-end).
    $admin     = $app->isClient('administrator');
    $canCreate = $app->getIdentity()->authorise('core.create', 'com_joomgallery');

    $wa = $app->getDocument()->getWebAssetManager();

    $wa->registerAndUseScript('plg_editors-xtd_joomgallery', 'plg_editors-xtd_joomgallery/joomgallery.js', ['version' => 'auto'], ['type' => 'module'], ['core', 'joomla.dialog', 'editor-api']);

    $app->getDocument()->addScriptOptions('plg_editors-xtd_joomgallery', [
        'modal' => 'index.php?option=com_joomgallery&view=images&layout=modal&tmpl=component&required=1&list[fullordering]=a.id+DESC&list[limit]=20&filter[published]=1',
        'title' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_LABEL'),
        'types' => $this->getImageTypes(),
        'type'  => $this->params->get('imagetype', 'detail'),
        'mode'  => $this->params->get('insertmode', 'url'),
        'align' => $this->params->get('align', 'none'),
        'width' => trim((string) $this->params->get('width', '')),
        'height' => trim((string) $this->params->get('height', '')),
        'linked' => (bool) $this->params->get('linked', 1),
        'caption' => (bool) $this->params->get('caption', 0),
        'catdefaults' => [
            'subcats' => (bool) $this->params->get('cat_subcats', 0),
            'sort'    => (string) $this->params->get('cat_sort', ''),
            'dir'     => (string) $this->params->get('cat_dir', 'asc'),
            'top'     => (int) $this->params->get('cat_top', 0),
            'shuffle' => (bool) $this->params->get('cat_shuffle', 0),
            'type'    => (string) $this->params->get('cat_type', ''),
            'limit'   => (int) $this->params->get('cat_limit', 0),
            'columns' => (int) $this->params->get('cat_columns', 0),
        ],
        'remember' => (bool) $this->params->get('rememberfilter', 1),
        'categories' => 'index.php?option=com_joomgallery&view=categories&layout=modal&tmpl=component',
        'upload'   => $canCreate ? ($admin ? 'index.php?option=com_joomgallery&view=image&layout=upload&tmpl=component' : 'index.php?option=com_joomgallery&view=userupload&tmpl=component') : '',
        'category' => $canCreate ? ($admin ? 'index.php?option=com_joomgallery&task=category.add&tmpl=component' : 'index.php?option=com_joomgallery&view=usercategory&layout=editcat&id=0&tmpl=component') : '',
        'text'     => [
            'images'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_IMAGES'),
            'categories' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_CATEGORIES'),
            'columns'  => Text::_('PLG_EDITORSXTD_JOOMGALLERY_COLUMNS'),
            'limit'    => Text::_('PLG_EDITORSXTD_JOOMGALLERY_LIMIT'),
            'warn_limit' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_WARN_LIMIT'),
            'subcats'  => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SUBCATS'),
            'group_selection' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_GROUP_SELECTION'),
            'group_display'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_GROUP_DISPLAY'),
            'insert_link' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_INSERT_LINK'),
            'insert_link_desc' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_INSERT_LINK_DESC'),
            'link'     => Text::_('PLG_EDITORSXTD_JOOMGALLERY_LINK'),
            'caption'  => Text::_('PLG_EDITORSXTD_JOOMGALLERY_CAPTION'),
            'size_hint' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SIZE_HINT'),
            'width'    => Text::_('PLG_EDITORSXTD_JOOMGALLERY_WIDTH'),
            'height'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_HEIGHT'),
            'type_default' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_TYPE_DEFAULT'),
            'top'      => Text::_('PLG_EDITORSXTD_JOOMGALLERY_TOP'),
            'shuffle'  => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SHUFFLE'),
            'sort'     => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT'),
            'sort_default'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_DEFAULT'),
            'sort_ordering'  => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_ORDERING'),
            'sort_title'     => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_TITLE'),
            'sort_date'      => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_DATE'),
            'sort_created'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_CREATED'),
            'sort_id'        => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_ID'),
            'sort_hits'      => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_HITS'),
            'sort_downloads' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_DOWNLOADS'),
            'sort_random'    => Text::_('PLG_EDITORSXTD_JOOMGALLERY_SORT_RANDOM'),
            'dir'      => Text::_('PLG_EDITORSXTD_JOOMGALLERY_DIR'),
            'dir_asc'  => Text::_('PLG_EDITORSXTD_JOOMGALLERY_DIR_ASC'),
            'dir_desc' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_DIR_DESC'),
            'upload'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_UPLOAD'),
            'category' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_NEW_CATEGORY'),
            'size'     => Text::_('PLG_EDITORSXTD_JOOMGALLERY_FIELD_IMAGETYPE'),
            'thumbnail' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_TYPE_THUMBNAIL'),
            'detail'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_TYPE_DETAIL'),
            'original' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_TYPE_ORIGINAL'),
            'insert'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_INSERT'),
            'align'    => Text::_('PLG_EDITORSXTD_JOOMGALLERY_FIELD_ALIGN'),
            'align_none'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_ALIGN_NONE'),
            'align_left'   => Text::_('PLG_EDITORSXTD_JOOMGALLERY_ALIGN_LEFT'),
            'align_right'  => Text::_('PLG_EDITORSXTD_JOOMGALLERY_ALIGN_RIGHT'),
            'align_center' => Text::_('PLG_EDITORSXTD_JOOMGALLERY_ALIGN_CENTER'),
        ],
    ]);

    $button = new Button(
      $this->_name,
      [
          'action'  => 'joomgallery',
          'text'    => Text::_('PLG_EDITORSXTD_JOOMGALLERY_LABEL'),
          'icon'    => 'pictures',
          'name'    => $this->_type . '_' . $this->_name,
      ]
    );

    $event->getButtonsRegistry()->add($button);
  }

  /**
   * Image types of JoomGallery, administrators can add their own.
   *
   * @return  string[]
   */
  private function getImageTypes(): array
  {
    try {
      $db    = Factory::getContainer()->get(DatabaseInterface::class);
      $query = $db->getQuery(true)
        ->select($db->quoteName('typename'))
        ->from($db->quoteName('#__joomgallery_img_types'))
        ->order($db->quoteName('ordering'));
      $types = $db->setQuery($query)->loadColumn();
    }
    catch (\Throwable $e) {
      $types = [];
    }

    return $types ?: ['thumbnail', 'detail', 'original'];
  }
}
