<?php
/**
 * @package     JoomTheme.SiteMap
 * @subpackage  Administrator
 *
 * @copyright   (C) 2026 JoomTheme. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \JoomTheme\Component\JtSitemap\Administrator\View\Dashboard\HtmlView $this */
HTMLHelper::_('stylesheet', 'com_jtsitemap/admin.css', ['version' => 'auto', 'relative' => true]);
?>
<div class="com-jtsitemap">
    <div class="row">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h2 class="h4 mb-0"><?php echo Text::_('COM_JTSITEMAP_CARD_STATUS_TITLE'); ?></h2>
                    <?php if ($this->urlCount > 0) : ?>
                        <span class="badge bg-success"><?php echo Text::sprintf('COM_JTSITEMAP_BADGE_URL_COUNT', $this->urlCount); ?></span>
                    <?php else : ?>
                        <span class="badge bg-warning text-dark"><?php echo Text::_('COM_JTSITEMAP_BADGE_EMPTY'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <p><?php echo Text::_('COM_JTSITEMAP_CARD_STATUS_DESC'); ?></p>
                    <dl class="row mb-0">
                        <dt class="col-sm-3"><?php echo Text::_('COM_JTSITEMAP_LABEL_ENDPOINT'); ?></dt>
                        <dd class="col-sm-9"><code><?php echo htmlspecialchars($this->endpoint, ENT_QUOTES, 'UTF-8'); ?></code></dd>

                        <dt class="col-sm-3"><?php echo Text::_('COM_JTSITEMAP_LABEL_SITEMAP_URL'); ?></dt>
                        <dd class="col-sm-9"><a href="<?php echo htmlspecialchars($this->sitemapUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($this->sitemapUrl, ENT_QUOTES, 'UTF-8'); ?></a></dd>

                        <dt class="col-sm-3"><?php echo Text::_('COM_JTSITEMAP_LABEL_CACHED_URLS'); ?></dt>
                        <dd class="col-sm-9"><?php echo (int) $this->urlCount; ?></dd>

                        <dt class="col-sm-3"><?php echo Text::_('COM_JTSITEMAP_LABEL_LAST_BUILD'); ?></dt>
                        <dd class="col-sm-9"><?php echo $this->lastBuildAt !== '' ? htmlspecialchars($this->lastBuildAt, ENT_QUOTES, 'UTF-8') : Text::_('COM_JTSITEMAP_NEVER'); ?></dd>

                        <dt class="col-sm-3"><?php echo Text::_('COM_JTSITEMAP_LABEL_FILE_STATUS'); ?></dt>
                        <dd class="col-sm-9"><?php echo htmlspecialchars($this->physicalFileStatus, ENT_QUOTES, 'UTF-8'); ?></dd>

                        <dt class="col-sm-3"><?php echo Text::_('COM_JTSITEMAP_LABEL_PLUGIN'); ?></dt>
                        <dd class="col-sm-9">
                            <?php if ($this->pluginEnabled) : ?>
                                <span class="badge bg-success"><?php echo Text::_('COM_JTSITEMAP_STATUS_ENABLED'); ?></span>
                            <?php else : ?>
                                <span class="badge bg-danger"><?php echo Text::_('COM_JTSITEMAP_STATUS_DISABLED'); ?></span>
                            <?php endif; ?>
                        </dd>
                    </dl>

                    <?php if ($this->lastWriteStatus === 'failed' && $this->lastWriteMessage !== '') : ?>
                        <div class="alert alert-warning mt-3 mb-0">
                            <?php echo Text::sprintf('COM_JTSITEMAP_FILE_WRITE_WARNING', htmlspecialchars($this->lastWriteMessage, ENT_QUOTES, 'UTF-8')); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h2 class="h4 mb-0"><?php echo Text::_('COM_JTSITEMAP_CARD_SCANNER_TITLE'); ?></h2>
                </div>
                <div class="card-body">
                    <p><?php echo Text::_('COM_JTSITEMAP_CARD_SCANNER_DESC'); ?></p>
                    <form action="<?php echo Route::_('index.php?option=com_jtsitemap'); ?>" method="post" class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary">
                            <span class="icon-refresh" aria-hidden="true"></span>
                            <?php echo Text::_('COM_JTSITEMAP_ACTION_REBUILD'); ?>
                        </button>
                        <input type="hidden" name="task" value="sitemap.rebuild">
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                    <form action="<?php echo Route::_('index.php?option=com_jtsitemap'); ?>" method="post" class="mt-2">
                        <button type="submit" class="btn btn-outline-danger" onclick="return confirm('<?php echo Text::_('COM_JTSITEMAP_CONFIRM_PURGE'); ?>');">
                            <?php echo Text::_('COM_JTSITEMAP_ACTION_PURGE'); ?>
                        </button>
                        <input type="hidden" name="task" value="sitemap.purge">
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2 class="h4 mb-0"><?php echo Text::_('COM_JTSITEMAP_CARD_ROBOTS_TITLE'); ?></h2>
                </div>
                <div class="card-body">
                    <p><?php echo Text::_('COM_JTSITEMAP_CARD_ROBOTS_DESC'); ?></p>
                    <pre class="bg-light border rounded p-3"><code><?php echo htmlspecialchars($this->robotsLine, ENT_QUOTES, 'UTF-8'); ?></code></pre>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header">
                    <h2 class="h4 mb-0"><?php echo Text::_('COM_JTSITEMAP_CARD_ACTIONS_TITLE'); ?></h2>
                </div>
                <div class="card-body d-grid gap-2">
                    <a class="btn btn-primary" href="<?php echo htmlspecialchars($this->sitemapUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_JTSITEMAP_ACTION_OPEN_SITEMAP'); ?></a>
                    <a class="btn btn-secondary" href="<?php echo Route::_('index.php?option=com_config&view=component&component=com_jtsitemap'); ?>"><?php echo Text::_('COM_JTSITEMAP_ACTION_OPTIONS'); ?></a>
                    <a class="btn btn-outline-secondary" href="index.php?option=com_plugins&filter[folder]=system&filter[element]=jtsitemap"><?php echo Text::_('COM_JTSITEMAP_ACTION_PLUGIN'); ?></a>
                </div>
            </div>

            <div class="alert alert-info">
                <h3 class="h5"><?php echo Text::_('COM_JTSITEMAP_CARD_FEATURES_TITLE'); ?></h3>
                <ul class="mb-0">
                    <li><?php echo Text::_('COM_JTSITEMAP_FEATURE_SCANNER'); ?></li>
                    <li><?php echo Text::_('COM_JTSITEMAP_FEATURE_PHYSICAL'); ?></li>
                    <li><?php echo Text::_('COM_JTSITEMAP_FEATURE_DYNAMIC'); ?></li>
                    <li><?php echo Text::_('COM_JTSITEMAP_FEATURE_INDEX'); ?></li>
                    <li><?php echo Text::_('COM_JTSITEMAP_FEATURE_FILTERS'); ?></li>
                    <li><?php echo Text::_('COM_JTSITEMAP_FEATURE_SMART_PRIORITY'); ?></li>
                    <li><?php echo Text::_('COM_JTSITEMAP_FEATURE_DEFAULT_EXCLUSIONS'); ?></li>
                    <li><?php echo Text::_('COM_JTSITEMAP_FEATURE_LANGUAGES'); ?></li>
                </ul>
            </div>

            <div class="alert alert-success">
                <h3 class="h5"><?php echo Text::_('COM_JTSITEMAP_CARD_SUPPORT_TITLE'); ?></h3>
                <p class="mb-2"><?php echo Text::_('COM_JTSITEMAP_CARD_SUPPORT_DESC'); ?></p>
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?php echo Text::_('COM_JTSITEMAP_LABEL_WEBSITE'); ?></dt>
                    <dd class="col-sm-8"><a href="https://joomtheme.com" target="_blank" rel="noopener noreferrer">JoomTheme</a></dd>

                    <dt class="col-sm-4"><?php echo Text::_('COM_JTSITEMAP_LABEL_EMAIL'); ?></dt>
                    <dd class="col-sm-8"><a href="mailto:support@joomtheme.com">support@joomtheme.com</a></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
