<?php
/**
 * @package     JoomTheme.SiteMap
 * @subpackage  Administrator
 *
 * @copyright   (C) 2026 JoomTheme. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace JoomTheme\Component\JtSitemap\Administrator\Controller;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use JoomTheme\Component\JtSitemap\Administrator\Helper\SitemapBuilder;

\defined('_JEXEC') or die;

class SitemapController extends BaseController
{
    public function rebuild(): void
    {
        $this->checkTokenOrClose();
        $this->checkManageAccess();

        try {
            $result = (new SitemapBuilder())->rebuild();
            $message = Text::sprintf('COM_JTSITEMAP_MSG_REBUILD_OK', (int) $result['count']);

            if (empty($result['written'])) {
                $message .= ' ' . Text::sprintf('COM_JTSITEMAP_MSG_FILE_WRITE_FAILED', (string) $result['message']);
                Factory::getApplication()->enqueueMessage($message, 'warning');
            } else {
                Factory::getApplication()->enqueueMessage($message . ' ' . Text::_('COM_JTSITEMAP_MSG_FILE_WRITE_OK'));
            }
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage(Text::sprintf('COM_JTSITEMAP_MSG_REBUILD_FAILED', $e->getMessage()), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_jtsitemap', false));
    }

    public function purge(): void
    {
        $this->checkTokenOrClose();
        $this->checkManageAccess();

        try {
            (new SitemapBuilder())->purge();
            Factory::getApplication()->enqueueMessage(Text::_('COM_JTSITEMAP_MSG_PURGE_OK'));
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage(Text::sprintf('COM_JTSITEMAP_MSG_PURGE_FAILED', $e->getMessage()), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_jtsitemap', false));
    }

    private function checkTokenOrClose(): void
    {
        if (!Session::checkToken('post')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'));
        }
    }

    private function checkManageAccess(): void
    {
        $user = Factory::getApplication()->getIdentity();

        if (!$user || !$user->authorise('core.manage', 'com_jtsitemap')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'));
        }
    }
}
