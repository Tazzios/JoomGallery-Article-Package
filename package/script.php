<?php

/**
 * @package    JoomGallery Article Package
 * @copyright  Copyright (C) 2026 Tazzios
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

return new class () implements InstallerScriptInterface {
    private const MINIMUM_PHP = '8.1.0';

    private const MINIMUM_JOOMLA = '5.0.0';

    private const MINIMUM_JOOMGALLERY = '4.0.0';

    /**
     * The plugins of the package: [folder (group), element].
     */
    private const PLUGINS = [
        ['system', 'joommediaformfield'],
        ['content', 'joomgallery'],
        ['editors-xtd', 'joomgallery'],
        ['task', 'joomgallerytasks'],
    ];

    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        $app = Factory::getApplication();

        if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<')) {
            $app->enqueueMessage(Text::sprintf('JLIB_INSTALLER_MINIMUM_PHP', self::MINIMUM_PHP), 'error');

            return false;
        }

        if (version_compare(JVERSION, self::MINIMUM_JOOMLA, '<')) {
            $app->enqueueMessage(Text::sprintf('JLIB_INSTALLER_MINIMUM_JOOMLA', self::MINIMUM_JOOMLA), 'error');

            return false;
        }

        $version = $this->joomGalleryVersion();

        if ($version === null || version_compare($version, self::MINIMUM_JOOMGALLERY, '<')) {
            $app->enqueueMessage(Text::_('PKG_JOOMGARTICLE_NEEDS_JOOMGALLERY'), 'error');

            return false;
        }

        return true;
    }

    /**
     * Enables the plugins after a new install. An update leaves them as they
     * are, so a plugin the administrator switched off stays off.
     */
    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type !== 'install') {
            return true;
        }

        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $enabled = [];

        foreach (self::PLUGINS as [$folder, $element]) {
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
                ->where($db->quoteName('element') . ' = ' . $db->quote($element));
            $db->setQuery($query)->execute();

            if ($db->getAffectedRows() > 0) {
                $enabled[] = $folder . '/' . $element;
            }
        }

        if ($enabled) {
            Factory::getApplication()->enqueueMessage(Text::sprintf('PKG_JOOMGARTICLE_ENABLED', implode(', ', $enabled)), 'message');
        }

        return true;
    }

    /**
     * The installed JoomGallery version, null when JoomGallery is not installed.
     */
    private function joomGalleryVersion(): ?string
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_joomgallery'));
        $cache = $db->setQuery($query)->loadResult();

        if (!$cache) {
            return null;
        }

        $data = json_decode((string) $cache, true);

        return \is_array($data) && !empty($data['version']) ? (string) $data['version'] : null;
    }
};
