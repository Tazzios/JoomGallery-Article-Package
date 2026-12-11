<?php

/**
 * @package     JoomGallery.Plugin
 * @subpackage  System.JoomMediaFormField
 *
 * @copyright   (C) 2016 - 2026 JoomGallery::ProjectTeam; Tazzios
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Tazzios\Plugin\System\Joomgallerymediafield\Extension\JoomMediaFormField;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $plugin = new JoomMediaFormField(
                    (array) PluginHelper::getPlugin('system', 'joommediaformfield')
                );
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
