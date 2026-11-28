<?php
/**
 * @package     JoomTheme.SiteMap
 * @subpackage  Administrator
 *
 * @copyright   (C) 2026 JoomTheme. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\Database\DatabaseInterface;

return new class () {
    public function install(InstallerAdapter $parent): bool
    {
        return $this->ensureTable();
    }

    public function update(InstallerAdapter $parent): bool
    {
        return $this->ensureTable();
    }

    public function postflight(string $type, InstallerAdapter $parent): bool
    {
        return $this->ensureTable();
    }

    private function ensureTable(): bool
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = "CREATE TABLE IF NOT EXISTS " . $db->quoteName('#__jtsitemap_urls') . " (
                " . $db->quoteName('id') . " int unsigned NOT NULL AUTO_INCREMENT,
                " . $db->quoteName('hash') . " char(40) NOT NULL,
                " . $db->quoteName('loc') . " text NOT NULL,
                " . $db->quoteName('lastmod') . " varchar(20) NOT NULL DEFAULT '',
                " . $db->quoteName('changefreq') . " varchar(20) NOT NULL DEFAULT '',
                " . $db->quoteName('priority') . " varchar(5) NOT NULL DEFAULT '',
                " . $db->quoteName('source') . " varchar(50) NOT NULL DEFAULT '',
                " . $db->quoteName('published') . " tinyint(1) NOT NULL DEFAULT 1,
                " . $db->quoteName('created') . " datetime NOT NULL,
                PRIMARY KEY (" . $db->quoteName('id') . "),
                UNIQUE KEY " . $db->quoteName('idx_hash') . " (" . $db->quoteName('hash') . "),
                KEY " . $db->quoteName('idx_published') . " (" . $db->quoteName('published') . ")
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci";
            $db->setQuery($query)->execute();
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'warning');
        }

        return true;
    }
};
