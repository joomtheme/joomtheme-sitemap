<?php
/**
 * @package     JoomTheme.SiteMap
 * @subpackage  Site
 *
 * @copyright   (C) 2026 JoomTheme. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
?>
<div class="com-jtsitemap">
    <h1><?php echo Text::_('COM_JTSITEMAP_SITE_TITLE'); ?></h1>
    <p><?php echo Text::_('COM_JTSITEMAP_SITE_INTRO'); ?></p>
    <p><a href="<?php echo rtrim(Uri::root(), '/'); ?>/sitemap.xml"><?php echo rtrim(Uri::root(), '/'); ?>/sitemap.xml</a></p>
</div>
