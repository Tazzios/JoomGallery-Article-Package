<?php

/**
 * @package     JoomGallery.Plugin
 * @subpackage  System.JoomMediaFormField
 *
 * @copyright   (C) 2016 - 2026 JoomGallery::ProjectTeam; Tazzios
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

namespace Tazzios\Plugin\System\Joomgallerymediafield\Field;

use Joomla\CMS\Factory;
use Tazzios\Plugin\System\Joomgallerymediafield\Extension\JoomMediaFormField;
use Joomla\CMS\Form\Field\MediaField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Core media field with an extra button to pick an image from JoomGallery.
 *
 * @since  1.0
 */
class JoommediaField extends MediaField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  1.0
     */
    protected $type = 'Joommedia';

    /**
     * Method to get the field input markup.
     *
     * @return  string  The field input markup.
     *
     * @since   1.0
     */
    protected function getInput()
    {
        $html = parent::getInput();

        if ($this->readonly || $this->disabled) {
            return $html;
        }

        $this->loadAssets();

        $button = '<button type="button" class="btn btn-primary joommedia-select">'
            . '<span class="icon-images" aria-hidden="true"></span> '
            . Text::_('PLG_SYSTEM_JOOMMEDIAFORMFIELD_BUTTON')
            . '</button>';

        // Place the button right after the core "Select" button
        $count = 0;
        $html  = preg_replace_callback(
            '~(<button[^>]*class="[^"]*\bbutton-select\b[^"]*"[^>]*>.*?</button>)~s',
            static fn (array $m): string => $m[1] . $button,
            $html,
            1,
            $count
        );

        if (!$count) {
            $html .= '<div class="mt-1">' . $button . '</div>';
        }

        return $html;
    }

    /**
     * Load script and script options once per page.
     *
     * @return  void
     *
     * @since   1.0
     */
    private function loadAssets(): void
    {
        $doc = Factory::getApplication()->getDocument();

        if ($doc->getScriptOptions('plg_system_joommediaformfield')) {
            return;
        }

        Text::script('JCLOSE');
        Text::script('PLG_SYSTEM_JOOMMEDIAFORMFIELD_ERROR_IMAGE_NOT_FOUND');
        Text::script('PLG_SYSTEM_JOOMMEDIAFORMFIELD_FIELD_IMAGETYPE_LABEL');
        Text::script('PLG_SYSTEM_JOOMMEDIAFORMFIELD_IMAGETYPE_THUMBNAIL');
        Text::script('PLG_SYSTEM_JOOMMEDIAFORMFIELD_IMAGETYPE_DETAIL');
        Text::script('PLG_SYSTEM_JOOMMEDIAFORMFIELD_IMAGETYPE_ORIGINAL');

        // With the plugin setting "Let the user choose" the picker shows the image type
        $plugin = PluginHelper::getPlugin('system', 'joommediaformfield');
        $choose = $plugin && !empty($plugin->params)
            && (new Registry($plugin->params))->get('imagetype', 'detail') === 'choose';

        $doc->addScriptOptions('plg_system_joommediaformfield', [
            'chooseType' => $choose,
            'customTypes' => $choose ? JoomMediaFormField::customTypes() : [],
            'modalUrl'   => Uri::base(true)
                . '/index.php?option=com_joomgallery&view=images&layout=modal&tmpl=component&required=1&field=joommedia',
            'ajaxUrl'    => Uri::base(true) . '/index.php?option=com_ajax&group=system&plugin=joommediaformfield&format=json',
            'token'      => Session::getFormToken(),
            'modalTitle' => Text::_('PLG_SYSTEM_JOOMMEDIAFORMFIELD_MODAL_TITLE'),
        ]);

        $doc->getWebAssetManager()->registerAndUseScript(
            'plg_system_joommediaformfield.field',
            'plg_system_joommediaformfield/joommedia.js',
            [],
            ['type' => 'module'],
            ['joomla.dialog', 'webcomponent.field-media']
        );
    }
}
