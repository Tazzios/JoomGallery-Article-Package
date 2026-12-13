<?php

/**
 * @package     Tazzios.Plugin
 * @subpackage  Content.joomgallery
 *
 * @license     GNU General Public License version 3 or later
 */

namespace Tazzios\Plugin\Content\Joomgallery\Field;

use Joomla\CMS\Form\Field\CheckboxesField;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Checkboxes field that shows every option on its own line (Joomla's default puts them next to each other).
 * Stores the same value as the standard checkboxes field, so saved settings keep working.
 */
class VerticalcheckboxesField extends CheckboxesField
{
    protected $type = 'Verticalcheckboxes';

    protected function getInput()
    {
        return str_replace('form-check form-check-inline', 'form-check', parent::getInput());
    }
}
