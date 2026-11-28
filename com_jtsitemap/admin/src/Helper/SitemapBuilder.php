<?php
/**
 * @package     JoomTheme.SiteMap
 * @subpackage  Administrator
 *
 * @copyright   (C) 2026 JoomTheme. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace JoomTheme\Component\JtSitemap\Administrator\Helper;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper as ContentRouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

final class SitemapBuilder
{
    private const COMPONENT = 'com_jtsitemap';
    private const TABLE = '#__jtsitemap_urls';
    private const MAX_SITEMAP_URLS = 50000;

    /** @var list<string> */
    private array $diagnostics = [];

    public function rebuild(): array
    {
        $params = ComponentHelper::getParams(self::COMPONENT);
        $this->ensureTable();
        $urls = $this->collectUrls($params);
        $this->saveUrls($urls);
        $write = $this->writeSitemapFiles($urls, $params);

        $status = [
            'count' => count($urls),
            'written' => $write['written'],
            'message' => $write['message'],
            'files' => $write['files'],
            'diagnostics' => $this->diagnostics,
        ];

        $this->saveStatus($status);

        return $status;
    }

    public function purge(): void
    {
        $this->ensureTable();
        $db = $this->db();
        $db->setQuery('TRUNCATE TABLE ' . $db->quoteName(self::TABLE))->execute();

        $params = ComponentHelper::getParams(self::COMPONENT);
        $endpoint = $this->normaliseEndpoint((string) $params->get('endpoint', 'sitemap.xml'));
        $this->removeGeneratedFiles($endpoint);

        $this->saveStatus([
            'count' => 0,
            'written' => false,
            'message' => 'Purged',
            'files' => [],
            'diagnostics' => [],
        ]);
    }

    public function ensureTable(): void
    {
        $db = $this->db();
        $query = "CREATE TABLE IF NOT EXISTS " . $db->quoteName(self::TABLE) . " (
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
    }

    /**
     * @return array<string,array{loc:string,lastmod:string,changefreq:string,priority:string,source:string}>
     */
    public function collectUrls(Registry $params): array
    {
        $this->diagnostics = [];
        $urls = [];

        if ((int) $params->get('include_home', 1) === 1) {
            $this->addUrl($urls, $this->siteRoot(), null, (string) $params->get('default_changefreq', 'weekly'), (string) $params->get('priority_home', '1.0'), $params, 'home');
        }

        if ((int) $params->get('include_menu', 1) === 1) {
            $this->safeCollect('menu', function () use (&$urls, $params): void {
                $this->collectMenuItems($urls, $params);
            });
        }

        if ((int) $params->get('include_articles', 1) === 1 && ComponentHelper::isEnabled('com_content')) {
            $this->safeCollect('articles', function () use (&$urls, $params): void {
                $this->collectArticles($urls, $params);
            });
        }

        if ((int) $params->get('include_categories', 1) === 1 && ComponentHelper::isEnabled('com_content')) {
            $this->safeCollect('categories', function () use (&$urls, $params): void {
                $this->collectCategories($urls, $params);
            });
        }

        if ((int) $params->get('include_tags', 0) === 1 && ComponentHelper::isEnabled('com_tags')) {
            $this->safeCollect('tags', function () use (&$urls, $params): void {
                $this->collectTags($urls, $params);
            });
        }

        $this->safeCollect('custom_urls', function () use (&$urls, $params): void {
            $this->collectCustomUrls($urls, $params);
        });

        if ($urls === []) {
            $this->diagnostics[] = 'No URLs were collected; homepage fallback was added.';
            $this->addUrl($urls, $this->siteRoot(), null, (string) $params->get('default_changefreq', 'weekly'), (string) $params->get('priority_home', '1.0'), $params, 'fallback');
        }

        return $urls;
    }

    private function safeCollect(string $source, callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            $this->diagnostics[] = $source . ': ' . $e->getMessage();
        }
    }

    private function collectMenuItems(array &$urls, Registry $params): void
    {
        $db = $this->db();
        $levels = $this->getPublicViewLevels();
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('id'),
                $db->quoteName('home'),
                $db->quoteName('link'),
                $db->quoteName('path'),
                $db->quoteName('type'),
                $db->quoteName('language'),
            ])
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('type') . ' NOT IN (' . implode(',', array_map([$db, 'quote'], ['separator', 'heading', 'alias'])) . ')')
            ->where($this->accessCondition($db->quoteName('access'), $levels))
            ->order($db->quoteName('home') . ' DESC, ' . $db->quoteName('lft') . ' ASC');

        $this->applyLanguageFilter($query, $db->quoteName('language'), $params);
        $db->setQuery($query);

        foreach ($db->loadObjectList() ?: [] as $item) {
            $route = ((int) $item->home === 1) ? '/' : (string) ($item->path ?? '');

            if ($item->type === 'url' && is_string($item->link) && preg_match('#^https?://#i', $item->link)) {
                $route = $item->link;
            } elseif ($route === '') {
                $route = 'index.php?Itemid=' . (int) $item->id;
            }

            $this->addUrl($urls, $this->absoluteUrl($route), null, (string) $params->get('default_changefreq', 'weekly'), (string) ((int) $item->home === 1 ? $params->get('priority_home', '1.0') : $params->get('priority_menu', '0.8')), $params, 'menu');
        }
    }

    private function collectArticles(array &$urls, Registry $params): void
    {
        if (!class_exists(ContentRouteHelper::class)) {
            $this->diagnostics[] = 'Joomla content route helper was not found.';
            return;
        }

        $db = $this->db();
        $now = Factory::getDate()->toSql();
        $nullDate = $db->getNullDate();
        $levels = $this->getPublicViewLevels();
        $query = $db->getQuery(true)
            ->select([
                'c.' . $db->quoteName('id'),
                'c.' . $db->quoteName('alias'),
                'c.' . $db->quoteName('catid'),
                'c.' . $db->quoteName('language'),
                'c.' . $db->quoteName('modified'),
                'c.' . $db->quoteName('created'),
                'cat.' . $db->quoteName('path') . ' AS ' . $db->quoteName('category_path'),
            ])
            ->from($db->quoteName('#__content', 'c'))
            ->join('INNER', $db->quoteName('#__categories', 'cat') . ' ON cat.id = c.catid')
            ->where('c.' . $db->quoteName('state') . ' = 1')
            ->where('cat.' . $db->quoteName('published') . ' = 1')
            ->where('(c.' . $db->quoteName('publish_up') . ' IS NULL OR c.' . $db->quoteName('publish_up') . ' = ' . $db->quote($nullDate) . ' OR c.' . $db->quoteName('publish_up') . ' <= ' . $db->quote($now) . ')')
            ->where('(c.' . $db->quoteName('publish_down') . ' IS NULL OR c.' . $db->quoteName('publish_down') . ' = ' . $db->quote($nullDate) . ' OR c.' . $db->quoteName('publish_down') . ' >= ' . $db->quote($now) . ')')
            ->where($this->accessCondition('c.' . $db->quoteName('access'), $levels))
            ->where($this->accessCondition('cat.' . $db->quoteName('access'), $levels))
            ->order('c.' . $db->quoteName('modified') . ' DESC, c.' . $db->quoteName('created') . ' DESC');

        $this->applyLanguageFilter($query, 'c.' . $db->quoteName('language'), $params);
        $db->setQuery($query);

        // Load the rows first: getContentMenuPathMap() sets its own query on the same database driver.
        $articles = $db->loadObjectList() ?: [];
        $articleMenuMap = $this->getContentMenuPathMap('article');

        foreach ($articles as $article) {
            $route = $articleMenuMap[(int) $article->id] ?? $this->contentArticlePath($article);
            $lastmod = $this->usableDate($article->modified) ?: $this->usableDate($article->created);
            $this->addUrl($urls, $this->absoluteUrl($route), $lastmod, (string) $params->get('default_changefreq', 'weekly'), (string) $params->get('priority_article', '0.7'), $params, 'article');
        }
    }

    private function collectCategories(array &$urls, Registry $params): void
    {
        if (!class_exists(ContentRouteHelper::class)) {
            $this->diagnostics[] = 'Joomla content route helper was not found.';
            return;
        }

        $db = $this->db();
        $levels = $this->getPublicViewLevels();
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('id'),
                $db->quoteName('alias'),
                $db->quoteName('path'),
                $db->quoteName('language'),
                $db->quoteName('modified_time'),
                $db->quoteName('created_time'),
            ])
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_content'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('level') . ' > 0')
            ->where($this->accessCondition($db->quoteName('access'), $levels))
            ->order($db->quoteName('lft') . ' ASC');

        $this->applyLanguageFilter($query, $db->quoteName('language'), $params);
        $db->setQuery($query);

        // Load the rows first: getContentMenuPathMap() sets its own query on the same database driver.
        $categories = $db->loadObjectList() ?: [];
        $categoryMenuMap = $this->getContentMenuPathMap('category');

        foreach ($categories as $category) {
            $route = $categoryMenuMap[(int) $category->id] ?? $this->contentCategoryPath($category);
            $lastmod = $this->usableDate($category->modified_time) ?: $this->usableDate($category->created_time);
            $this->addUrl($urls, $this->absoluteUrl($route), $lastmod, (string) $params->get('default_changefreq', 'weekly'), (string) $params->get('priority_category', '0.6'), $params, 'category');
        }
    }

    private function collectTags(array &$urls, Registry $params): void
    {
        $db = $this->db();
        $levels = $this->getPublicViewLevels();
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('id'),
                $db->quoteName('alias'),
                $db->quoteName('path'),
                $db->quoteName('language'),
                $db->quoteName('modified_time'),
                $db->quoteName('created_time'),
            ])
            ->from($db->quoteName('#__tags'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('parent_id') . ' > 0')
            ->where($this->accessCondition($db->quoteName('access'), $levels))
            ->order($db->quoteName('lft') . ' ASC');

        $this->applyLanguageFilter($query, $db->quoteName('language'), $params);
        $db->setQuery($query);

        foreach ($db->loadObjectList() ?: [] as $tag) {
            $route = $this->contentTagPath($tag);
            $lastmod = $this->usableDate($tag->modified_time) ?: $this->usableDate($tag->created_time);
            $this->addUrl($urls, $this->absoluteUrl($route), $lastmod, (string) $params->get('default_changefreq', 'weekly'), (string) $params->get('priority_tag', '0.5'), $params, 'tag');
        }
    }

    private function collectCustomUrls(array &$urls, Registry $params): void
    {
        $raw = (string) $params->get('custom_urls', '');

        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $parts = array_map('trim', explode('|', $line));
            $loc = $parts[0] ?? '';
            $lastmod = $parts[1] ?? null;
            $changefreq = $parts[2] ?? (string) $params->get('default_changefreq', 'weekly');
            $priority = $parts[3] ?? '0.5';
            $this->addUrl($urls, $this->absoluteUrl($loc), $lastmod, $changefreq, $priority, $params, 'custom');
        }
    }

    private function addUrl(array &$urls, string $loc, ?string $lastmod, string $changefreq, string $priority, Registry $params, string $source): void
    {
        $loc = $this->normaliseUrl($loc);

        if ($loc === '' || !$this->isSameSite($loc) || $this->isBuiltInExcluded($loc, $params) || $this->isExcluded($loc, $params)) {
            return;
        }

        $key = sha1($loc);
        $formattedLastmod = $this->formatLastmod($lastmod);

        if (isset($urls[$key])) {
            if (($urls[$key]['lastmod'] ?? '') === '' && $formattedLastmod !== '') {
                $urls[$key]['lastmod'] = $formattedLastmod;
            }

            return;
        }

        $urls[$key] = [
            'loc' => $loc,
            'lastmod' => $formattedLastmod,
            'changefreq' => $this->normaliseChangefreq($changefreq),
            'priority' => $this->normalisePriority($this->smartPriority($loc, $source, $priority, $params)),
            'source' => $source,
        ];
    }

    private function saveUrls(array $urls): void
    {
        $db = $this->db();
        $db->setQuery('TRUNCATE TABLE ' . $db->quoteName(self::TABLE))->execute();
        $created = Factory::getDate()->toSql();

        foreach ($urls as $hash => $url) {
            $row = (object) [
                'hash' => (string) $hash,
                'loc' => (string) $url['loc'],
                'lastmod' => (string) $url['lastmod'],
                'changefreq' => (string) $url['changefreq'],
                'priority' => (string) $url['priority'],
                'source' => (string) $url['source'],
                'published' => 1,
                'created' => $created,
            ];

            $db->insertObject(self::TABLE, $row);
        }
    }

    private function writeSitemapFiles(array $urls, Registry $params): array
    {
        $endpoint = $this->normaliseEndpoint((string) $params->get('endpoint', 'sitemap.xml'));
        $limit = max(1, min((int) $params->get('max_urls_per_file', self::MAX_SITEMAP_URLS), self::MAX_SITEMAP_URLS));
        $files = [];

        try {
            $this->removeGeneratedFiles($endpoint);

            if (count($urls) > $limit) {
                $pages = (int) ceil(count($urls) / $limit);

                for ($page = 1; $page <= $pages; $page++) {
                    $chunkUrls = array_slice(array_values($urls), ($page - 1) * $limit, $limit);
                    $chunkEndpoint = $this->chunkEndpoint($endpoint, $page);
                    $this->writeFile($chunkEndpoint, $this->renderUrlSet($chunkUrls));
                    $files[] = $chunkEndpoint;
                }

                $this->writeFile($endpoint, $this->renderSitemapIndex(count($urls), $limit, $endpoint));
                array_unshift($files, $endpoint);
            } else {
                $this->writeFile($endpoint, $this->renderUrlSet(array_values($urls)));
                $files[] = $endpoint;
            }

            return ['written' => true, 'message' => 'Sitemap file written successfully.', 'files' => $files];
        } catch (\Throwable $e) {
            $this->diagnostics[] = 'write: ' . $e->getMessage();

            return ['written' => false, 'message' => $e->getMessage(), 'files' => $files];
        }
    }

    private function writeFile(string $relativePath, string $contents): void
    {
        $relativePath = $this->safeRelativePath($relativePath);
        $target = JPATH_ROOT . '/' . $relativePath;
        $dir = dirname($target);

        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create directory: ' . $dir);
        }

        if (file_put_contents($target, $contents, LOCK_EX) === false) {
            throw new \RuntimeException('Could not write file: ' . $target);
        }
    }

    private function removeGeneratedFiles(string $endpoint): void
    {
        $endpoint = $this->safeRelativePath($endpoint);
        $base = $this->endpointWithoutExtension($endpoint);
        $extension = $this->endpointExtension($endpoint);
        $patterns = [JPATH_ROOT . '/' . $endpoint];

        if ($extension !== '') {
            $patterns[] = JPATH_ROOT . '/' . $base . '-*' . $extension;
        }

        foreach ($patterns as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    private function saveStatus(array $status): void
    {
        try {
            $db = $this->db();
            $params = ComponentHelper::getParams(self::COMPONENT);
            $params->set('last_build_at', Factory::getDate()->toSql());
            $params->set('last_build_count', (int) ($status['count'] ?? 0));
            $params->set('last_write_status', !empty($status['written']) ? 'ok' : 'failed');
            $params->set('last_write_message', (string) ($status['message'] ?? ''));

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote((string) $params))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote(self::COMPONENT));
            $db->setQuery($query)->execute();
        } catch (\Throwable $e) {
            $this->diagnostics[] = 'status: ' . $e->getMessage();
        }
    }

    public function renderUrlSet(array $urls): string
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

        foreach ($urls as $url) {
            $xml .= "  <url>\n";
            $xml .= "    <loc>" . $this->xml((string) $url['loc']) . "</loc>\n";

            if (!empty($url['lastmod'])) {
                $xml .= "    <lastmod>" . $this->xml((string) $url['lastmod']) . "</lastmod>\n";
            }

            if (!empty($url['changefreq'])) {
                $xml .= "    <changefreq>" . $this->xml((string) $url['changefreq']) . "</changefreq>\n";
            }

            if (!empty($url['priority'])) {
                $xml .= "    <priority>" . $this->xml((string) $url['priority']) . "</priority>\n";
            }

            $xml .= "  </url>\n";
        }

        $xml .= "</urlset>\n";

        return $xml;
    }

    private function renderSitemapIndex(int $total, int $limit, string $endpoint): string
    {
        $pages = (int) ceil($total / $limit);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<sitemapindex xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

        for ($i = 1; $i <= $pages; $i++) {
            $xml .= "  <sitemap>\n";
            $xml .= "    <loc>" . $this->xml($this->absoluteUrl($this->chunkEndpoint($endpoint, $i))) . "</loc>\n";
            $xml .= "    <lastmod>" . Factory::getDate()->format('Y-m-d') . "</lastmod>\n";
            $xml .= "  </sitemap>\n";
        }

        $xml .= "</sitemapindex>\n";

        return $xml;
    }

    private function safeRelativePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = trim($path, '/');

        if ($path === '' || str_contains($path, '..')) {
            throw new \InvalidArgumentException('Invalid sitemap endpoint path.');
        }

        return $path;
    }

    private function normaliseEndpoint(string $endpoint): string
    {
        $endpoint = str_replace('\\', '/', trim($endpoint));
        $endpoint = trim($endpoint, '/');

        return $endpoint !== '' ? $endpoint : 'sitemap.xml';
    }

    private function absoluteUrl(string $route): string
    {
        $route = trim($route);

        if ($route === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $route)) {
            return $route;
        }

        if (str_starts_with($route, '//')) {
            return Uri::getInstance()->getScheme() . ':' . $route;
        }

        if ($route === '/') {
            return $this->siteRoot();
        }

        if (str_starts_with($route, '/')) {
            return rtrim(Uri::root(), '/') . '/' . ltrim($route, '/');
        }

        if (str_starts_with($route, 'index.php')) {
            return $this->frontendIndexUrl($route);
        }

        return rtrim(Uri::root(), '/') . '/' . ltrim($route, '/');
    }

    private function contentArticlePath(object $article): string
    {
        $slug = (int) $article->id . ($article->alias ? '-' . trim((string) $article->alias, '-') : '');
        $categoryPath = trim((string) ($article->category_path ?? ''), '/');

        if ((int) ($article->catid ?? 0) > 0 && $categoryPath !== '' && $categoryPath !== 'root') {
            return $categoryPath . '/' . $slug;
        }

        // Do not emit raw com_content fallback URLs in a public sitemap.
        // If Joomla cannot resolve a friendly frontend path, the URL is skipped.
        return '';
    }

    private function contentCategoryPath(object $category): string
    {
        $path = trim((string) ($category->path ?? ''), '/');

        if ($path !== '' && $path !== 'root') {
            return $path;
        }

        // Do not emit raw com_content category fallback URLs in a public sitemap.
        return '';
    }
    private function contentTagPath(object $tag): string
    {
        $slug = (int) $tag->id . ($tag->alias ? '-' . trim((string) $tag->alias, '-') : '');

        return 'tag/' . $slug;
    }

    /**
     * @return array<int,string>
     */
    private function getContentMenuPathMap(string $view): array
    {
        $db = $this->db();
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('id'),
                $db->quoteName('link'),
                $db->quoteName('path'),
            ])
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('link') . ' LIKE ' . $db->quote('index.php?option=com_content&view=' . $view . '%'))
            ->order($db->quoteName('lft') . ' ASC');
        $db->setQuery($query);

        $map = [];

        foreach ($db->loadObjectList() ?: [] as $item) {
            $id = $this->queryIdFromLink((string) $item->link);
            $path = trim((string) $item->path, '/');

            if ($id > 0 && $path !== '') {
                $map[$id] = $path;
            }
        }

        return $map;
    }

    private function queryIdFromLink(string $link): int
    {
        $query = parse_url($link, PHP_URL_QUERY) ?: '';
        parse_str($query, $parts);

        if (isset($parts['id'])) {
            if (is_array($parts['id'])) {
                return (int) reset($parts['id']);
            }

            return (int) $parts['id'];
        }

        return 0;
    }

    private function frontendIndexUrl(string $route): string
    {
        $route = ltrim($route, '/');

        return rtrim(Uri::root(), '/') . '/' . $route;
    }

    private function normaliseUrl(string $url): string
    {
        $url = trim(htmlspecialchars_decode($url, ENT_QUOTES));

        if ($url === '') {
            return '';
        }

        $url = preg_replace('/#.*$/', '', $url) ?: $url;
        $url = preg_replace('/[[:cntrl:]]/', '', $url) ?: $url;

        return rtrim($url, '/');
    }

    private function formatLastmod(?string $date): string
    {
        $date = $this->usableDate($date);

        if ($date === null) {
            return '';
        }

        try {
            return (new Date($date))->format('Y-m-d');
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function usableDate(?string $date): ?string
    {
        $date = trim((string) $date);

        if ($date === '' || $date === '0000-00-00 00:00:00') {
            return null;
        }

        return $date;
    }

    private function smartPriority(string $loc, string $source, string $priority, Registry $params): string
    {
        if ((int) $params->get('smart_priority', 1) !== 1) {
            return $priority;
        }

        $path = strtolower(trim((string) (parse_url($loc, PHP_URL_PATH) ?: ''), '/'));

        if ($path === '') {
            return '1.0';
        }

        if (in_array($path, ['products', 'joomla-shop', 'joomla-templates'], true)) {
            return '0.9';
        }

        if (str_starts_with($path, 'products/') || str_starts_with($path, 'joomla-shop/')) {
            return '0.9';
        }

        if ($path === 'support' || str_starts_with($path, 'support/')) {
            return '0.7';
        }

        if (in_array($path, ['contact', 'about', 'contact-support'], true)) {
            return '0.6';
        }

        if (preg_match('#(^|/)(privacy-policy|terms-conditions|license-policy|cookie-policy)$#', $path) === 1) {
            return '0.3';
        }

        return match ($source) {
            'home' => '1.0',
            'category' => '0.6',
            'article' => '0.7',
            'tag' => '0.5',
            default => $priority,
        };
    }

    private function normaliseChangefreq(string $value): string
    {
        $allowed = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];
        $value = strtolower(trim($value));

        return in_array($value, $allowed, true) ? $value : 'weekly';
    }

    private function normalisePriority(string $value): string
    {
        $float = max(0.0, min(1.0, (float) $value));

        return number_format($float, 1, '.', '');
    }

    private function isBuiltInExcluded(string $url, Registry $params): bool
    {
        if ((int) $params->get('default_exclusions', 1) !== 1) {
            return false;
        }

        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?: ''));
        $cleanPath = trim($path, '/');
        $query = strtolower((string) (parse_url($url, PHP_URL_QUERY) ?: ''));

        if ($path !== '' && preg_match('#/(administrator|api|cache|cli|installation|logs|tmp)(/|$)#', $path)) {
            return true;
        }

        if (str_contains($path, '/component/users') || str_contains($path, '/login') || str_contains($path, '/logout') || str_contains($path, '/register')) {
            return true;
        }

        if (in_array($cleanPath, ['search', 'search-popup'], true) || str_contains($path, '/search-popup')) {
            return true;
        }

        if ($query !== '' && preg_match('#(^|&)(task|return|token|[a-f0-9]{32})=#', $query)) {
            return true;
        }

        if (str_contains($query, 'option=com_jtsitemap') || str_contains($query, 'option=com_config') || str_contains($query, 'option=com_login') || str_contains($query, 'option=com_users')) {
            return true;
        }

        if ($query !== '') {
            parse_str($query, $parts);
            $option = strtolower((string) ($parts['option'] ?? ''));
            $view = strtolower((string) ($parts['view'] ?? ''));

            if ($option === 'com_content' && in_array($view, ['article', 'category'], true) && empty($parts['Itemid'])) {
                return true;
            }
        }

        if (preg_match('#(^|&)(format=raw|format=json|tmpl=component)#', $query)) {
            return true;
        }

        return false;
    }

    private function isExcluded(string $url, Registry $params): bool
    {
        $raw = (string) $params->get('exclude_patterns', '');

        foreach (preg_split('/\R/', $raw) ?: [] as $pattern) {
            $pattern = trim($pattern);

            if ($pattern === '' || str_starts_with($pattern, '#')) {
                continue;
            }

            if ($pattern[0] === '/' && str_ends_with($pattern, '/')) {
                if (@preg_match($pattern, $url) === 1) {
                    return true;
                }

                continue;
            }

            if (fnmatch($pattern, $url) || str_contains($url, $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function applyLanguageFilter($query, string $column, Registry $params): void
    {
        if ((string) $params->get('language_mode', 'all') !== 'current') {
            return;
        }

        $db = $this->db();
        $language = Factory::getLanguage()->getTag();
        $query->where($column . ' IN (' . $db->quote('*') . ', ' . $db->quote($language) . ')');
    }

    /** @return list<int> */
    private function getPublicViewLevels(): array
    {
        return [1];
    }

    private function accessCondition(string $column, array $levels): string
    {
        $levels = array_values(array_unique(array_filter(array_map('intval', $levels))));

        if ($levels === []) {
            return '1 = 1';
        }

        return $column . ' IN (' . implode(',', $levels) . ')';
    }

    private function isSameSite(string $url): bool
    {
        $siteHost = parse_url($this->siteRoot(), PHP_URL_HOST);
        $urlHost = parse_url($url, PHP_URL_HOST);

        if (!$siteHost || !$urlHost) {
            return true;
        }

        return strtolower($siteHost) === strtolower($urlHost);
    }

    private function chunkEndpoint(string $endpoint, int $page): string
    {
        return $this->endpointWithoutExtension($endpoint) . '-' . $page . $this->endpointExtension($endpoint);
    }

    private function endpointWithoutExtension(string $endpoint): string
    {
        return preg_replace('#\.xml$#i', '', $endpoint) ?: $endpoint;
    }

    private function endpointExtension(string $endpoint): string
    {
        return str_ends_with(strtolower($endpoint), '.xml') ? '.xml' : '';
    }

    private function siteRoot(): string
    {
        return rtrim(Uri::root(), '/');
    }

    private function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
