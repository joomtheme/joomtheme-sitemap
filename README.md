# JT Sitemap — Legacy 1.x repository

> [!IMPORTANT]
> **JT Sitemap has moved to [JoomTheme-Extensions/JTSitemap](https://github.com/JoomTheme-Extensions/JTSitemap).**
> This repository preserves the 1.x releases and the update feed for existing installations.
> Please use the [new releases page](https://github.com/JoomTheme-Extensions/JTSitemap/releases) for downloads and the [new issue tracker](https://github.com/JoomTheme-Extensions/JTSitemap/issues) for support.

## Upgrading from JT Sitemap 1.x

[JT Sitemap 2.0.0](https://github.com/JoomTheme-Extensions/JTSitemap/releases/tag/v2.0.0) requires **Joomla 6.2.2 or later in the 6.x series**, **PHP 8.3 or later** and **MySQL or MariaDB**. If your site does not meet these requirements, upgrade your environment before installing 2.0.0.

1. Back up your site and database. Keep JT Sitemap installed.
2. In Joomla, open **System → Update → Extensions** and check for updates. If the update does not appear, download the [2.0.0 installation package](https://github.com/JoomTheme-Extensions/JTSitemap/releases/download/v2.0.0/pkg_jtsitemap_2.0.0.zip) and install it over your existing version under **System → Install → Extensions**.
3. Open **Components → JT Sitemap**, review your settings and click **Rebuild Sitemap**. Approve migration of an existing file only if it belongs to your previous JT Sitemap installation.
4. Click **Open sitemap** and check the public URLs.

The 2.0.0 package includes the new update server address. Keep the existing update site enabled until the upgrade is complete.

<details>
<summary>Historical 1.x documentation and release notes</summary>

A lightweight XML sitemap package for Joomla 6.1+ by JoomTheme.

JT Sitemap generates a clean XML sitemap for Joomla websites with a dashboard scanner, physical sitemap.xml writer, dynamic sitemap endpoint, smart SEO priorities, custom URL support and built-in exclusion filters.

## Features

- Joomla 6.1+ compatible package
- Dashboard sitemap scanner
- One-click sitemap rebuild
- Sitemap cache purge action
- Physical sitemap.xml writer
- Dynamic /sitemap.xml endpoint
- Frontend SEF URL support
- Automatic duplicate URL prevention
- Automatic exclusion of administrator, login, register, logout, raw and non-indexable URLs
- Smart SEO priority handling
- Custom URL support
- Exclude pattern support
- Sitemap index support for large websites
- English and Turkish language files
- Joomla update server support
- Automatic system plugin activation after install/update
- Joomla component permissions support
- JED-ready package structure

## Package Contents

The package installs:

- com_jtsitemap — Administrator component
- plg_system_jtsitemap — System plugin

Install the package ZIP, not the individual component or plugin ZIP, unless you know exactly what you are doing.

## Requirements

- Joomla 6.1 or newer
- PHP 8.3 or newer
- MySQL 8.0.13+ or MariaDB 10.4+
- Writable Joomla root folder is recommended for physical sitemap.xml generation

## Installation

1. Download [JT Sitemap 1.0.14](https://github.com/joomtheme/joomtheme-sitemap/releases/download/v1.0.14/pkg_jtsitemap_1.0.14.zip).
2. Go to Joomla Administrator.
3. Open System → Install → Extensions.
4. Upload and install `pkg_jtsitemap_1.0.14.zip`.
5. Go to Components → JT Sitemap.
6. Click Rebuild Sitemap.
7. Open your sitemap URL:

    https://your-domain.com/sitemap.xml

The System - JT Sitemap plugin is enabled automatically after package installation or update.

## Recommended robots.txt Entry

Add this line to your robots.txt file:

    Sitemap: https://your-domain.com/sitemap.xml

## Dashboard

The component dashboard provides:

- Sitemap status
- Sitemap endpoint
- Sitemap URL
- Cached URL count
- Last build date
- Physical file status
- System plugin status
- Rebuild Sitemap button
- Purge Sitemap Cache button
- robots.txt sitemap line
- Support information

## Permissions

JT Sitemap supports Joomla component permissions.

You can manage access from:

System → Global Configuration → JT Sitemap → Permissions

Supported permission actions include:

- Configure ACL
- Configure Options
- Access Administration Interface

## Cache and Generated Files

JT Sitemap stores generated sitemap URLs in a database cache table.

When you click Purge Sitemap Cache, the extension also removes generated physical sitemap files such as sitemap.xml and sitemap chunk files. This is intentional and helps prevent old, broken or outdated sitemap files from staying online.

After purging the cache, click Rebuild Sitemap to generate a fresh sitemap.

## Smart SEO Priorities

JT Sitemap applies smart default priorities:

| Page Type | Priority |
|---|---:|
| Homepage | 1.0 |
| Products / Shop pages | 0.9 |
| Product detail pages | 0.9 |
| Support documentation | 0.7 |
| Contact / About pages | 0.6 |
| Policy pages | 0.3 |

These values help keep important commercial and product pages weighted above utility pages.

## Default SEO Exclusions

The generator automatically excludes non-indexable or unsafe URLs such as:

- /administrator
- /api
- /tmp
- /cache
- Login pages
- Register pages
- Logout pages
- Search popup pages
- Raw output URLs
- JSON output URLs
- tmpl=component
- URLs containing task, token or return parameters
- Raw index.php?option=com_content fallback URLs

## Custom URLs

You can add custom URLs from the component options.

Format:

    URL|YYYY-MM-DD|changefreq|priority

Example:

    https://example.com/custom-page|2026-04-29|weekly|0.8

Only the URL is required.

## Exclude Patterns

You can exclude URLs using one pattern per line.

Examples:

    /search-popup
    */login*
    */register*
    /private-section/

Supported matching types:

- Plain contains matching
- Wildcard matching
- Regex patterns wrapped in /.../

## Update Server

The package includes Joomla update server metadata.

Update Server URL:

    https://raw.githubusercontent.com/joomtheme/joomtheme-sitemap/main/updates/update.xml

Changelog URL:

    https://raw.githubusercontent.com/joomtheme/joomtheme-sitemap/main/updates/changelog.xml

Download URL:

    https://github.com/joomtheme/joomtheme-sitemap/releases/download/v1.0.14/pkg_jtsitemap_1.0.14.zip

## Changelog

### 1.0.14

- Fixed [#3](https://github.com/joomtheme/joomtheme-sitemap/issues/3) in both the dynamic sitemap and administrator rebuild. URL menu items now contribute only absolute HTTP(S) links on the same site. Anchors, relative paths, email and phone links no longer generate nonexistent pages from menu aliases.

After upgrading, click **Rebuild Sitemap** to refresh generated files and cached URLs.

Thanks to [@TLWebdesign](https://github.com/TLWebdesign) for reproducing the issue, identifying the cause in both code paths and suggesting the fix.

### 1.0.13

- Restored missing public articles and categories in the administrator rebuild and dynamic sitemap. ([#1](https://github.com/joomtheme/joomtheme-sitemap/issues/1))
- Used Joomla’s site router for article and category URLs so they respect SEF settings, menu aliases and the canonical home page URL. ([#2](https://github.com/joomtheme/joomtheme-sitemap/issues/2))
- Fixed a 404 on the dynamic sitemap endpoint when no generated sitemap file exists.

Tested on Joomla 6.2.1, PHP 8.3 and MariaDB 11.4, including an upgrade from 1.0.12. After upgrading, click **Rebuild Sitemap** to refresh the generated files and cache.

Thanks to [@TLWebdesign](https://github.com/TLWebdesign) for reporting the SEF URL issue, sharing a patch and testing it on Joomla 6.2.1.

### 1.0.12

#### Added

- Joomla 6 compatible package installer script.
- Automatic activation for the System - JT Sitemap plugin after install or update.
- Component Permissions tab support.
- ACL action descriptions for Configure ACL, Configure Options and Access Administration Interface.
- Package SYS language files for English and Turkish.
- Schema placeholder for version 1.0.12.

#### Changed

- Public extension labels changed to JT Sitemap, JT Sitemap Package and System - JT Sitemap.
- Manifest creationDate values updated to ISO date format.
- English and Turkish language strings updated with JT Sitemap naming.
- Update metadata prepared for the 1.0.12 JED-ready package release.

#### Fixed

- Fixed missing package SYS language file warning for the en-GB language tag.
- Reduced JAMSS false-positive risk by renaming the internal administrator permission check method.
- Corrected English administrator interface text.

### 1.0.8

#### Added

- Joomla update server metadata.
- Changelog metadata.
- Dashboard support box.
- Smart SEO priority handling.
- Default SEO exclusions.
- English and Turkish language updates.

#### Changed

- Package manifest now includes update server and changelog URLs.
- Dashboard layout improved for JED-ready distribution.

#### Fixed

- Prevented administrator URLs from appearing in sitemap output.
- Prevented raw index.php?option=com_content fallback URLs from appearing in sitemap output.
- Improved sitemap cache filtering.

## Development

Clone the repository:

    git clone https://github.com/joomtheme/joomtheme-sitemap.git
    cd joomtheme-sitemap

Build the installable ZIP from the component, plugin and package sources:

    python3 scripts/build-package.py

The script writes the ZIP to `releases/`.

## Repository

https://github.com/joomtheme/joomtheme-sitemap

## Support

Website: https://joomtheme.com

Email: support@joomtheme.com

## Author

JoomTheme  
https://joomtheme.com

## License

GNU General Public License version 2 or later.

See [LICENSE](LICENSE) for details.

</details>
