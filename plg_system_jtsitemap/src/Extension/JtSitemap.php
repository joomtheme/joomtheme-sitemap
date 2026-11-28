<?php
/**
 * @package     JoomTheme.SiteMap
 * @subpackage  Plugin.System
 *
 * @copyright   (C) 2026 JoomTheme. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace JoomTheme\Plugin\System\JtSitemap\Extension;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper as ContentRouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class JtSitemap extends CMSPlugin implements SubscriberInterface
{
    private const COMPONENT = 'com_jtsitemap';
    private const MAX_SITEMAP_URLS = 50000;

    protected $autoloadLanguage = true;

    /**
     * Non-fatal collection messages. Only rendered when debug is enabled.
     *
     * @var list<string>
     */
    private array $diagnostics = [];

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterRoute' => 'onAfterRoute',
        ];
    }

    public function onAfterRoute(Event $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $params = ComponentHelper::getParams(self::COMPONENT);
        $endpoint = $this->normaliseEndpoint((string) $params->get('endpoint', 'sitemap.xml'));
        $requestPath = $this->getRequestPath();
        $chunkNumber = $this->getRequestedChunkNumber($requestPath, $endpoint);

        if ($requestPath !== $endpoint && $chunkNumber === null) {
            return;
        }

        try {
            $urls = $this->loadCachedUrls();
            if ($urls === []) {
                $urls = $this->collectUrls($params);
            }
            $limit = max(1, min((int) $params->get('max_urls_per_file', self::MAX_SITEMAP_URLS), self::MAX_SITEMAP_URLS));
            $debug = (int) $params->get('debug_comments', 0) === 1;

            if ($requestPath === $endpoint && count($urls) > $limit) {
                $xml = $this->renderSitemapIndex(count($urls), $limit, $endpoint, $debug);
            } else {
                if ($chunkNumber !== null) {
                    $offset = ($chunkNumber - 1) * $limit;
                    $urls = array_slice($urls, $offset, $limit);
                }

                $xml = $this->renderUrlSet($urls, $debug);
            }

            $app->setHeader('Content-Type', 'application/xml; charset=utf-8', true);
            $app->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate', true);
            $app->setHeader('X-JT-Sitemap-Urls', (string) count($urls), true);
            echo $xml;
            $app->close();
        } catch (\Throwable $e) {
            $app->setHeader('Content-Type', 'application/xml; charset=utf-8', true);
            $app->setHeader('Status', '500 Internal Server Error', true);
            echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
            echo "<!-- JT Sitemap fatal error: " . $this->xml($e->getMessage()) . " -->\n";
            echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" />\n";
            $app->close();
        }
    }

        private function loadCachedUrls(): array
    {
        try {
            $db = $this->db();
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('loc'),
                    $db->quoteName('lastmod'),
                    $db->quoteName('changefreq'),
                    $db->quoteName('priority'),
                ])
                ->from($db->quoteName('#__jtsitemap_urls'))
                ->where($db->quoteName('published') . ' = 1')
                ->order($db->quoteName('id') . ' ASC');
            $db->setQuery($query);

            $rows = $db->loadAssocList() ?: [];
            $urls = [];

            foreach ($rows as $row) {
                $loc = (string) ($row['loc'] ?? '');

                if ($loc === '' || $this->isBuiltInExcluded($loc)) {
                    continue;
                }

                $urls[sha1($loc)] = [
                    'loc' => $loc,
                    'lastmod' => (string) ($row['lastmod'] ?? ''),
                    'changefreq' => (string) ($row['changefreq'] ?? ''),
                    'priority' => (string) ($row['priority'] ?? ''),
                ];
            }

            return array_values($urls);
        } catch (\Throwable $e) {
            $this->diagnostics[] = 'cache: ' . $e->getMessage();

            return [];
        }
    }

    private function collectUrls(Registry $params): array
    {
        $this->diagnostics = [];
        $urls = [];

        if ((int) $params->get('include_home', 1) === 1) {
            $this->addUrl(
                $urls,
                $this->siteRoot(),
                null,
                (string) $params->get('default_changefreq', 'weekly'),
                (string) $params->get('priority_home', '1.0'),
                $params
            );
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
            $this->addUrl(
                $urls,
                $this->siteRoot(),
                null,
                (string) $params->get('default_changefreq', 'weekly'),
                (string) $params->get('priority_home', '1.0'),
                $params
            );
        }

        return array_values($urls);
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
        $viewLevels = $this->getViewLevels();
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
            ->where($this->accessCondition($db->quoteName('access'), $viewLevels))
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

            $this->addUrl(
                $urls,
                $this->absoluteUrl($route),
                null,
                (string) $params->get('default_changefreq', 'weekly'),
                (string) ((int) $item->home === 1 ? $params->get('priority_home', '1.0') : $params->get('priority_menu', '0.8')),
                $params
            );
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
        $viewLevels = $this->getViewLevels();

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
            ->where($this->accessCondition('c.' . $db->quoteName('access'), $viewLevels))
            ->where($this->accessCondition('cat.' . $db->quoteName('access'), $viewLevels))
            ->order('c.' . $db->quoteName('modified') . ' DESC, c.' . $db->quoteName('created') . ' DESC');

        $this->applyLanguageFilter($query, 'c.' . $db->quoteName('language'), $params);

        $db->setQuery($query);

        // Load the rows first: getContentMenuPathMap() sets its own query on the same database driver.
        $articles = $db->loadObjectList() ?: [];
        $articleMenuMap = $this->getContentMenuPathMap('article');

        foreach ($articles as $article) {
            $route = $articleMenuMap[(int) $article->id] ?? $this->contentArticlePath($article);
            $lastmod = $this->usableDate($article->modified) ?: $this->usableDate($article->created);

            $this->addUrl(
                $urls,
                $this->absoluteUrl($route),
                $lastmod,
                (string) $params->get('default_changefreq', 'weekly'),
                (string) $params->get('priority_article', '0.7'),
                $params
            );
        }
    }

    private function collectCategories(array &$urls, Registry $params): void
    {
        if (!class_exists(ContentRouteHelper::class)) {
            return;
        }

        $db = $this->db();
        $viewLevels = $this->getViewLevels();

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
            ->where($this->accessCondition($db->quoteName('access'), $viewLevels))
            ->order($db->quoteName('lft') . ' ASC');

        $this->applyLanguageFilter($query, $db->quoteName('language'), $params);

        $db->setQuery($query);

        // Load the rows first: getContentMenuPathMap() sets its own query on the same database driver.
        $categories = $db->loadObjectList() ?: [];
        $categoryMenuMap = $this->getContentMenuPathMap('category');

        foreach ($categories as $category) {
            $route = $categoryMenuMap[(int) $category->id] ?? $this->contentCategoryPath($category);
            $lastmod = $this->usableDate($category->modified_time) ?: $this->usableDate($category->created_time);

            $this->addUrl(
                $urls,
                $this->absoluteUrl($route),
                $lastmod,
                (string) $params->get('default_changefreq', 'weekly'),
                (string) $params->get('priority_category', '0.6'),
                $params
            );
        }
    }

    private function collectTags(array &$urls, Registry $params): void
    {
        $db = $this->db();
        $viewLevels = $this->getViewLevels();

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
            ->where($this->accessCondition($db->quoteName('access'), $viewLevels))
            ->order($db->quoteName('lft') . ' ASC');

        $this->applyLanguageFilter($query, $db->quoteName('language'), $params);

        $db->setQuery($query);

        foreach ($db->loadObjectList() ?: [] as $tag) {
            $route = $this->contentTagPath($tag);
            $lastmod = $this->usableDate($tag->modified_time) ?: $this->usableDate($tag->created_time);

            $this->addUrl(
                $urls,
                $this->absoluteUrl($route),
                $lastmod,
                (string) $params->get('default_changefreq', 'weekly'),
                (string) $params->get('priority_tag', '0.5'),
                $params
            );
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

            $this->addUrl($urls, $this->absoluteUrl($loc), $lastmod, $changefreq, $priority, $params);
        }
    }

    private function addUrl(array &$urls, string $loc, ?string $lastmod, string $changefreq, string $priority, Registry $params): void
    {
        $loc = $this->normaliseUrl($loc);

        if ($loc === '' || !$this->isSameSite($loc) || $this->isBuiltInExcluded($loc) || $this->isExcluded($loc, $params)) {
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
            'priority' => $this->normalisePriority($priority),
        ];
    }

    private function renderUrlSet(array $urls, bool $debug = false): string
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";

        if ($debug) {
            $xml .= '<!-- JT Sitemap URL count: ' . count($urls) . " -->\n";
            foreach ($this->diagnostics as $message) {
                $xml .= '<!-- ' . $this->xml($message) . " -->\n";
            }
        }

        $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

        foreach ($urls as $url) {
            $xml .= "  <url>\n";
            $xml .= "    <loc>" . $this->xml($url['loc']) . "</loc>\n";

            if (!empty($url['lastmod'])) {
                $xml .= "    <lastmod>" . $this->xml($url['lastmod']) . "</lastmod>\n";
            }

            if (!empty($url['changefreq'])) {
                $xml .= "    <changefreq>" . $this->xml($url['changefreq']) . "</changefreq>\n";
            }

            if (!empty($url['priority'])) {
                $xml .= "    <priority>" . $this->xml($url['priority']) . "</priority>\n";
            }

            $xml .= "  </url>\n";
        }

        $xml .= "</urlset>\n";

        return $xml;
    }

    private function renderSitemapIndex(int $total, int $limit, string $endpoint, bool $debug = false): string
    {
        $pages = (int) ceil($total / $limit);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";

        if ($debug) {
            $xml .= '<!-- JT Sitemap index count: ' . $pages . ' files for ' . $total . " URLs -->\n";
            foreach ($this->diagnostics as $message) {
                $xml .= '<!-- ' . $this->xml($message) . " -->\n";
            }
        }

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

    private function getRequestedChunkNumber(string $requestPath, string $endpoint): ?int
    {
        $quoted = preg_quote($this->endpointWithoutExtension($endpoint), '#');
        $suffix = preg_quote($this->endpointExtension($endpoint), '#');
        $pattern = '#^' . $quoted . '-([1-9][0-9]*)' . $suffix . '$#';

        if (preg_match($pattern, $requestPath, $matches)) {
            return (int) $matches[1];
        }

        return null;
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

    private function getRequestPath(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        $path = rawurldecode($path);

        return trim($path, '/');
    }

    private function normaliseEndpoint(string $endpoint): string
    {
        $endpoint = trim(trim($endpoint), '/');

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

    private function isBuiltInExcluded(string $url): bool
    {
        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?: ''));
        $query = strtolower((string) (parse_url($url, PHP_URL_QUERY) ?: ''));

        if ($path !== '' && preg_match('#/(administrator|api|cache|cli|installation|logs|tmp)(/|$)#', $path)) {
            return true;
        }

        if (str_contains($path, '/component/users') || str_contains($path, '/login') || str_contains($path, '/logout') || str_contains($path, '/register')) {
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

    /**
     * @return list<int>
     */
    private function getViewLevels(): array
    {
        try {
            $levels = Access::getAuthorisedViewLevels($this->getUserId());
        } catch (\Throwable $e) {
            $levels = [];
        }

        $levels = array_values(array_unique(array_filter(array_map('intval', (array) $levels))));

        return $levels !== [] ? $levels : [1];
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

    private function siteRoot(): string
    {
        return rtrim(Uri::root(), '/');
    }

    private function getUserId(): int
    {
        try {
            return (int) $this->getApplication()->getIdentity()->id;
        } catch (\Throwable $e) {
            return 0;
        }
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
