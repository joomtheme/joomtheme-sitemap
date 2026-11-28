CREATE TABLE IF NOT EXISTS `#__jtsitemap_urls` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `hash` char(40) NOT NULL,
  `loc` text NOT NULL,
  `lastmod` varchar(20) NOT NULL DEFAULT '',
  `changefreq` varchar(20) NOT NULL DEFAULT '',
  `priority` varchar(5) NOT NULL DEFAULT '',
  `source` varchar(50) NOT NULL DEFAULT '',
  `published` tinyint(1) NOT NULL DEFAULT 1,
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_hash` (`hash`),
  KEY `idx_published` (`published`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
