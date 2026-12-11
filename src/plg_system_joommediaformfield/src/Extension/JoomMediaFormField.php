<?php

/**
 * @package     JoomGallery.Plugin
 * @subpackage  System.JoomMediaFormField
 *
 * @copyright   (C) 2016 - 2026 JoomGallery::ProjectTeam; Tazzios
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

namespace Tazzios\Plugin\System\Joomgallerymediafield\Extension;

use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Adds a "Choose from JoomGallery" button to the article image fields.
 *
 * The core media field stays in place; the field type of the intro and full
 * article image is switched to a subclass of the core MediaField that renders
 * one extra button. That button opens the image picker of JoomGallery and
 * writes the path of the chosen image into the field.
 *
 * @since  1.0
 */
final class JoomMediaFormField extends CMSPlugin implements SubscriberInterface
{
    /**
     * Load the language file on instantiation.
     *
     * @var    boolean
     * @since  1.0
     */
    protected $autoloadLanguage = true;

    /**
     * Forms and the media fields (inside the "images" group) that get the button.
     *
     * @var    array
     * @since  1.0
     */
    private const FORMS = [
        'com_content.article' => ['image_intro', 'image_fulltext'],
        'com_content.form'    => ['image_intro', 'image_fulltext'],
    ];

    /**
     * Allowed JoomGallery image types.
     *
     * @var    array
     * @since  1.0
     */
    private const IMAGETYPES = ['detail', 'original', 'thumbnail'];

    /**
     * Returns the events this plugin listens to.
     *
     * @return  array
     *
     * @since   1.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepareForm'      => 'onContentPrepareForm',
            'onAjaxJoommediaformfield'  => 'onAjax',
        ];
    }

    /**
     * Switch the article image fields to our field type.
     *
     * @param   PrepareFormEvent  $event  The event
     *
     * @return  void
     *
     * @since   1.0
     */
    public function onContentPrepareForm(PrepareFormEvent $event): void
    {
        $form = $event->getForm();
        $name = $form->getName();

        if (!isset(self::FORMS[$name]) || !ComponentHelper::isEnabled('com_joomgallery')) {
            return;
        }

        FormHelper::addFieldPrefix('Tazzios\\Plugin\\System\\Joomgallerymediafield\\Field');

        foreach (self::FORMS[$name] as $fieldName) {
            if ($form->getField($fieldName, 'images') !== false) {
                $form->setFieldAttribute($fieldName, 'type', 'joommedia', 'images');
            }
        }
    }

    /**
     * Returns the media field value for a JoomGallery image.
     *
     * Called via index.php?option=com_ajax&group=system&plugin=joommediaformfield&format=json&id=<image id>&<token>=1
     *
     * @param   AjaxEvent  $event  The event
     *
     * @return  void
     *
     * @since   1.0
     */
    public function onAjax(AjaxEvent $event): void
    {
        $app   = $this->getApplication();
        $input = $app->getInput();

        if (!Session::checkToken('get')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $user = $app->getIdentity();

        if (!$user || $user->guest) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $id = $input->getInt('id', 0);

        if ($id < 1 || !ComponentHelper::isEnabled('com_joomgallery')) {
            throw new \InvalidArgumentException(Text::_('PLG_SYSTEM_JOOMMEDIAFORMFIELD_ERROR_IMAGE_NOT_FOUND'), 404);
        }

        $type = $this->params->get('imagetype', 'detail');

        if (!\in_array($type, self::IMAGETYPES, true)) {
            $type = 'detail';
        }

        $app->bootComponent('com_joomgallery');

        $image = JoomHelper::getRecord('image', $id);

        if (!$image || empty($image->id)) {
            throw new \InvalidArgumentException(Text::_('PLG_SYSTEM_JOOMMEDIAFORMFIELD_ERROR_IMAGE_NOT_FOUND'), 404);
        }

        // Relative system path, e.g. /images/joomgallery/details/<category path>/<filename>
        $path = JoomHelper::getImg($image, $type, false, false);
        $path = ltrim(str_replace('\\', '/', (string) $path), '/');
        $file = JPATH_ROOT . '/' . $path;

        if ($path === '' || !is_file($file)) {
            throw new \InvalidArgumentException(Text::_('PLG_SYSTEM_JOOMMEDIAFORMFIELD_ERROR_IMAGE_NOT_FOUND'), 404);
        }

        $value = $path;

        // Same format the core media manager stores: path#joomlaImage://local-<root folder>/<rest>?width=..&height=..
        $parts = explode('/', $path, 2);
        $size  = @getimagesize($file);

        if (\count($parts) === 2 && $size !== false) {
            $value .= '#joomlaImage://local-' . $parts[0] . '/' . $parts[1]
                . '?width=' . (int) $size[0] . '&height=' . (int) $size[1];
        }

        $event->addResult([
            'id'    => (int) $image->id,
            'title' => (string) $image->title,
            'path'  => $path,
            'value' => $value,
        ]);
    }
}
