<?php
/**
 * @package     JoomTheme.SiteMap
 * @subpackage  Package
 *
 * @copyright   (C) 2026 JoomTheme. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

return new class () implements InstallerScriptInterface {
    public function preflight(string $type, InstallerAdapter $parent): bool
    {
        return true;
    }

    public function install(InstallerAdapter $parent): bool
    {
        return true;
    }

    public function update(InstallerAdapter $parent): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $parent): bool
    {
        return true;
    }

    /**
     * Enable the system plugin after package install/update so the dynamic endpoint is available immediately.
     */
    public function postflight(string $type, InstallerAdapter $parent): bool
    {
        if (!in_array($type, ['install', 'update'], true)) {
            return true;
        }

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('jtsitemap'));
            $db->setQuery($query)->execute();

            Factory::getApplication()->enqueueMessage(Text::_('PKG_JTSITEMAP_PLUGIN_ENABLED'));
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage(Text::_('PKG_JTSITEMAP_PLUGIN_ENABLE_FAILED'), 'warning');
        }

        return true;
    }
};
