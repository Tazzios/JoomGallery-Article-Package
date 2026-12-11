<?php
/**
 * JoomGallery Editor Button Plugin 'JoomBu'
 *
 * @copyright  2011 - 2026 JoomGallery::ProjectTeam; Tazzios
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') || die;

use Tazzios\Plugin\EditorsXtd\Joomgallery\Extension\Joombu;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

return new class () implements ServiceProviderInterface {
  public function register(Container $container): void
  {
    $container->set(
      PluginInterface::class,
      function (Container $container) {
        $plugin = new Joombu(
          $container->get(DispatcherInterface::class),
          (array) PluginHelper::getPlugin('editors-xtd', 'joombu')
        );
        $plugin->setApplication(Factory::getApplication());

        return $plugin;
      }
    );
  }
};
