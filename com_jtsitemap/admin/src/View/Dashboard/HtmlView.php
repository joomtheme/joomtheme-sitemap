<?php
/**
 * @package     JoomTheme.SiteMap
 * @subpackage  Administrator
 *
 * @copyright   (C) 2026 JoomTheme. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace JoomTheme\Component\JtSitemap\Administrator\View\Dashboard;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use JoomTheme\Component\JtSitemap\Administrator\Helper\SitemapBuilder;

\defined('_JEXEC') or die;

class HtmlView extends BaseHtmlView
{
    public string $endpoint = 'sitemap.xml';
    public string $sitemapUrl = '';
    public string $robotsLine = '';
    public bool $pluginEnabled = false;
    public int $urlCount = 0;
    public string $lastBuildAt = '';
    public string $lastWriteStatus = '';
    public string $lastWriteMessage = '';
    public bool $tableReady = false;
    public string $physicalFileStatus = '';

    public function display($tpl = null): void
    {
        try {
            (new SitemapBuilder())->ensureTable();
            $this->tableReady = true;
        } catch (\Throwable $e) {
            $this->tableReady = false;
        }

        $params = ComponentHelper::getParams('com_jtsitemap');
        $this->endpoint = trim(trim((string) $params->get('endpoint', 'sitemap.xml')), '/') ?: 'sitemap.xml';
        $this->sitemapUrl = rtrim(Uri::root(), '/') . '/' . $this->endpoint;
        $this->robotsLine = 'Sitemap: ' . $this->sitemapUrl;
        $this->pluginEnabled = $this->isSystemPluginEnabled();
        $this->urlCount = $this->countCachedUrls();
        $this->lastBuildAt = (string) $params->get('last_build_at', '');
        $this->lastWriteStatus = (string) $params->get('last_write_status', '');
        $this->lastWriteMessage = (string) $params->get('last_write_message', '');
        $this->physicalFileStatus = $this->getPhysicalFileStatus();

        $this->addToolbar();

        parent::display($tpl);
    }

    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_JTSITEMAP_TITLE_DASHBOARD'), 'sitemap');
        ToolbarHelper::preferences('com_jtsitemap');
        ToolbarHelper::help('JT Sitemap', false, 'https://joomtheme.com');
    }

    private function countCachedUrls(): int
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__jtsitemap_urls'))
                ->where($db->quoteName('published') . ' = 1');
            $db->setQuery($query);

            return (int) $db->loadResult();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function getPhysicalFileStatus(): string
    {
        $file = JPATH_ROOT . '/' . str_replace('\\', '/', trim($this->endpoint, '/'));

        if (!is_file($file)) {
            return Text::_('COM_JTSITEMAP_FILE_STATUS_MISSING');
        }

        $size = filesize($file);

        return Text::sprintf('COM_JTSITEMAP_FILE_STATUS_EXISTS', $size === false ? 0 : $size);
    }

    private function isSystemPluginEnabled(): bool
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName('enabled'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('jtsitemap'));
            $db->setQuery($query);

            return (bool) $db->loadResult();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
