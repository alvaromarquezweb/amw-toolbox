# Changelog
All notable changes to AMW Toolbox are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/).

## [1.5.0] - 2026-12-04
A redesign of the settings page, a much more flexible `[amw_firma]` signature, and some options removed. Read **Before you update** first.

### Before you update
* `[amw_year]` and `[year]` no longer exist. Replace them with `[amw_firma]` (it prints the year too, and `desde="2020"` gives a range) or register the shortcode from your theme.
* The options "Strip the ?ver query string", "Remove jQuery Migrate", the "Dashboard widgets" hide list and "Keep settings when the plugin is uninstalled" were removed. Sites that had them on go back to WordPress's default behavior.
* Deleting the plugin now always removes its settings. Export your configuration first if you want to keep it.
* `[amw_firma]` no longer ships the author's name, link or logo: set your own in Settings, Utilities. Sites that already saved a creator keep it.

### Added
* New settings page: vertical side tabs, a search box that filters the options of every tab (Escape clears it), a counter on each tab, cards for each group of options, and a save bar pinned to the bottom of the screen.
* Every option's explanation now sits behind a "?" icon (hover, focus or tap). Warnings about risky options keep a highlighted icon, and overlap notes with Yoast, Shield or Wordfence appear behind a "!" icon next to it.
* `[amw_firma]` signature styles: a "Signature style" dropdown (Hecho con ♥ por, Diseño web por, Desarrollado por, Creado por, plus your own written in "Custom signatures" as `name | text` with `{creator}` and `{heart}`). Choose another in one place with `tipo="web"`, or write the text inline with `texto="Desarrollado por {creator}"`.
* `[amw_firma]` pill: a "Simple" style (just the name, no pill) and an icon chosen from the media library. Use `pastilla="simple"` to change the pill in one place. The `amw_firma_logo` filter still overrides the icon with an inline SVG that follows the text color.
* `[amw_firma]` accepts `desde="2020"` to print a range of years (2020–2026).
* The "Footer signature" help lists how to use the shortcode and its attributes.
* Maintenance tab: export, import, reset and expired transients are four cards with icon buttons (reset in red) and a drop zone for the import file.

### Changed
* One look for every control: inputs, selects, buttons and color pickers share height, radius and spacing, and spacing follows one rhythm in all tabs. Post revisions and trash settings sit on a single line each, and the signature fields are ordered in two columns (the custom pill colors only show for the "Custom" pill style). The "Shortcodes" group is now "Signature".
* The "Head & Security" tab is now two tabs: "Head" (X-Powered-By, head cleanup, RSS feeds) and "Security" (WordPress version, XML-RPC, file editor, user enumeration, Application Passwords, anonymous REST API and the security headers). Only the layout changed; saved settings are untouched.
* Without a creator set, the signature prints only the copyright line. With a name but no link, the name is shown without a link.
* Export and import no longer carry the signature icon: it is a media-library ID that only exists on its own site, so an import keeps the icon already chosen there.

### Removed
* The "Current year" option and its `[amw_year]` / `[year]` shortcodes (see above).
* The "Keep settings when the plugin is uninstalled" option and the Plugin options section that held it.
* The "Dashboard widgets" hide list (Admin Area). WordPress already lets each user hide dashboard widgets from Screen Options, and the stored list of widgets learned from the Dashboard is no longer collected.
* The "Strip the ?ver query string" and "Remove jQuery Migrate" options (Performance). The first gave little security benefit and broke browser cache busting after updates; the second could silently break older themes and plugins.

## [1.4.7] - 2026-12-04
### Added
* Wordfence overlap notes: when Wordfence is active, the three options it also covers (hiding the WordPress version, blocking user enumeration and disabling Application Passwords) show a note suggesting you manage them in Wordfence and leave them off here, and Wordfence appears in the detected-frameworks row. Nothing is removed, and when more than one detected plugin covers the same option (for example Shield and Wordfence), their notes are combined.

### Removed
* The "Duplicate content" option (the "Duplicate" row action for posts, pages and custom post types). Sites that had it enabled lose the row action on update; use a dedicated duplication plugin if you need it.

## [1.4.6] - 2026-11-20
### Added
* Admin Area: optional "Hide the WordPress font library" option. It disables the core font manager end to end: the site editor font picker (`fontLibraryEnabled`), the Appearance -> Fonts admin page added in WordPress 7.0 (menu hidden and direct access redirected), and the `font-families`/`font-faces` REST endpoints used to upload fonts. Fonts already installed keep working. Off by default. Useful on Divi sites, where fonts uploaded through the core library do not appear in the builder anyway, so you manage fonts in Divi and avoid the confusion.

## [1.4.5] - 2026-11-15
### Added
* Signature "Pill style" option (Utilities): choose a light pill (for dark footers), a dark pill (for light footers), or a custom pill with your own background and hover colors (native WordPress color picker).

### Changed
* The signature name pill no longer tries to adapt its background to the footer color automatically; the previous `color-mix` detection did not fit every footer. You now pick the pill style explicitly, and sites updating from 1.4.4 fall back to the light pill.

## [1.4.4] - 2026-11-15
### Added
* `[amw_firma]` shortcode: a centralized footer credit for client sites, so the signature lives in one place and updates on its own. By default it outputs a clean `<p class="amw-firma">` with the dynamic year (reusing `[amw_year]`), the site or client name, a rights line and a "Hecho con ♥ por" credit that links to the author, with the AMW logo (inline SVG that inherits the footer color) and the name shown together in a subtle pill.
* Enable and personalize the signature from Settings -> AMW Toolbox -> Utilities: a "Footer signature" toggle (off by default, like `[amw_year]`) plus fields for the creator name, the link URL and the heart color (native WordPress color picker). The `amw_firma_args` filter still overrides everything from code, and the `amw_firma_logo` filter swaps the logo (its default is the author's AMW logo; return an empty string to hide it), so anyone using the plugin from GitHub can use their own.
* Signature attributes: `cliente` (defaults to the site name), `align` (`right` default, `left` or `center`; a modifier class is only added when it is not the default) and `color_corazon` (through the `--amw-firma-heart` CSS variable, only written when it differs from the default). The small stylesheet is enqueued only on pages that use the shortcode and flows onto one or two lines depending on the available width.
* Head & Security: optional "Block the REST API for logged-out visitors" option (off by default). It returns a 401 for anonymous REST requests, keeps oEmbed allowed, and exposes the `amw_toolbox_rest_anon_allowed_routes` filter to allow more routes. Use with care: it can break front-end features that rely on the REST API.
* Overlap notes for Yoast SEO and Shield Security: when either is active, the options it also covers show a note suggesting you manage them there and leave them off here. Yoast covers hiding the WordPress version, removing X-Powered-By, head cleanup, disabling RSS feeds and disabling emojis (its Crawl optimization settings); Shield covers both XML-RPC options, user enumeration, the file editor, Application Passwords, and the X-Content-Type-Options, X-Frame-Options and Referrer-Policy headers. Nothing is removed, and each note only shows when the matching plugin is active.

### Changed
* The settings header shows a plain-text list of the frameworks it detects (Divi, WooCommerce, Yoast SEO, Shield Security) and hides the line when none are present, instead of a coloured pill for every framework.
* Internal: de-duplicated the settings sanitiser with a shared slug-list helper, removed dead code, hardened the config import (size cap) and normalised a couple of fallbacks. No change in behaviour.

### Removed
* The "Allow SVG uploads" option. It permitted SVG uploads but did not sanitise the files, which is a security risk; if you need SVG uploads, use a dedicated plugin that sanitises them. Removing the option changes nothing on sites that had it off (the default).

## [1.4.3] - 2026-10-26
### Added
* Utilities: optional "Duplicate" row action for posts, pages and custom post types. The copy is created as a draft with the original title, content, taxonomies and custom fields, and only users who can create that post type see the link. Content and meta are slashed before saving, so Divi (and other builders that store shortcodes or JSON in the content and post meta) duplicate intact instead of breaking, which plain duplicate snippets get wrong. Off by default.
* Utilities: optional `[amw_year]` shortcode that prints the current year (site timezone) and updates on its own, ideal for a footer copyright. A `start` attribute prints a range, e.g. `[amw_year start="2020"]` → `2020–2026`. It also registers the shorter `[year]` shortcode when no other plugin already uses that name. Off by default.
* Head & Security: optional "Disable all RSS feeds" option. It redirects every feed endpoint (posts, comments, categories, authors, Atom) to the home page and removes the feed discovery links from the head. For client sites without a blog. Off by default.

### Changed
* New "Utilities" tab grouping the optional extras that add a capability (rather than hide, clean or harden): SVG uploads, the custom admin footer text, and blocking the dashboard for users without editing permission. These moved out of the Admin Area tab. No option keys, defaults or behavior changed, so saved settings are preserved.
* Renamed the "Tools" tab to "Maintenance" to make it clearer, and distinct from the new Utilities tab. Its contents (plugin options, import/export/reset, transients cleanup) are unchanged.

### Removed
* Elementor integration (the Elementor tab and its usage-tracking, default-styles and Google-Fonts options) and the WPBakery tab. They did not earn their place. The `?ver` stripping option still detects the Elementor and WPBakery editors so it does not interfere with them.

## [1.4.2] - 2026-10-25
### Added
* Admin experience: option to block the dashboard for logged-in users without editing permission. When enabled, users who cannot `edit_posts` (subscribers and custom roles such as a bookings manager) are redirected out of `/wp-admin` to the front page, including the profile screen. Administrators and editors are unaffected. AJAX (`admin-ajax.php`), `admin-post.php` form handlers and WP-Cron are never blocked, and logged-out visitors still reach the login screen. Off by default. The redirect target can be changed per role with the `amw_toolbox_dashboard_redirect` filter.

## [1.4.1] - 2026-10-13
### Added
* Divi: option to disable the Divi "Projects" (portfolio) post type and its categories/tags when unused, removing it from the admin and its public URLs. Off by default; enable only on sites that do not use the Divi portfolio.
* Overlap notes: options that a detected builder also handles (Divi emojis and jQuery Migrate; Elementor usage tracking and default styles) now show a short note recommending where to manage each, so the same thing is not toggled in two places.

## [1.4.0] - 2026-10-11
### Added
* WPBakery detection: the WPBakery tab now appears when WPBakery Page Builder is active (no options of its own yet; it is ready for future WPBakery-specific features). WPBakery is also shown in the detected-frameworks badge.

### Changed
* The "Plugin" and "Tools" tabs are now a single "Tools" tab, grouping the plugin's own options and the import/export/reset/transients actions in one place.

### Removed
* Divi: the "Fix Divi's deprecated Maps API call" option has been removed.

## [1.3.5] - 2026-10-10
### Fixed
* "Remove the ?ver query string" no longer breaks front-end page builders. It is now skipped while the Divi Visual Builder (and Elementor or WPBakery) is editing or previewing, so the builder keeps loading normally.

## [1.3.4] - 2026-10-03
### Added
* The admin bar and dashboard widget lists are now detected dynamically, like the admin menu list, so they show the items that actually exist on each site (including those added by other plugins). Dashboard widgets are learned the first time you open the Dashboard.

## [1.3.3] - 2026-10-03
### Added
* SVG uploads: optional, administrators-only SVG support in the media library (enables the file type without sanitizing), with a clear security warning on the setting.

## [1.3.2] - 2026-09-28
### Added
* Elementor: option to disable Google Fonts, so Elementor stops loading fonts from Google on the front end.
* New "Plugin" tab grouping AMW Toolbox's own options.

### Changed
* "Keep settings on uninstall" moved from the Admin tab to the new Plugin tab.
* The "Import settings" button now appears only once a file has been selected.

### Fixed
* The admin menu list no longer includes items the current user cannot access, removing ghost entries (such as Links) that were never actually shown.

## [1.3.1] - 2026-08-26
### Added
* Divi: optional fix for the deprecated google.maps.event.addDomListener used by Divi's Map modules, so maps keep working without the deprecation error. Off by default, in the Divi tab.

## [1.3.0] - 2026-08-26
### Added
* XML-RPC hardening: keep XML-RPC on but remove its most-abused methods (pingbacks and system.multicall) and the X-Pingback header. A finer alternative to disabling XML-RPC entirely.
* Permissions-Policy header: optionally send a restrictive policy that disables camera, microphone and geolocation across the whole site.
* Custom admin footer: replace the "Thank you for creating with WordPress" text with your own (basic HTML and links allowed), or leave it blank.

### Removed
* Generic login error message option, now handled by AMW Simple Login.

## [1.2.0] - 2026-08-21
### Added
* Generic login errors: optionally replace the login failure message with a neutral one, so it no longer reveals whether the username or the password was wrong.
* HSTS header: optionally send Strict-Transport-Security (one year, including subdomains). Only sent over HTTPS; enable only on sites fully served over HTTPS.
* Option to disable the periodic admin email verification screen.
* Option to disable remote block patterns, so WordPress stops fetching patterns from the wp.org directory.
* Auto-empty trash: choose how many days trashed items are kept before being permanently deleted (uses EMPTY_TRASH_DAYS; 0 disables the trash).
* Delete expired transients: a one-click tool to clear expired transient rows from the options table.
* All new options are disabled by default.

## [1.1.0] - 2026-08-17
### Added
* Import and export settings as a JSON file, with imported values validated against the known options.
* Reset all settings to their defaults in one click.
* Option to keep settings on uninstall, for a future reinstall.
* Elementor tab (shown only when Elementor is active) with options to disable its usage tracking and its default colors and fonts.
* Detected-frameworks badge and an active-optimizations counter in the settings header.

### Changed
* The Divi tab now appears only when Divi is active, matching the WooCommerce tab. Framework toggles are preserved when their tab is hidden.

## [1.0.0] - 2026-08-10
### Added
* WordPress administration cleanup and customization options.
* Comment, trackback and pingback management.
* WordPress security and hardening options.
* WordPress performance and frontend cleanup options.
* Divi-specific optimization options.
* WooCommerce cleanup and optimization options.
* Centralized settings page under **Settings → AMW Toolbox**.
* Spanish translation support.
* GitHub-based automatic update support.
* Complete uninstall routine.
* Multisite uninstall support.
* All features disabled by default to prevent unexpected changes to existing installations.

[1.5.0]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.5.0
[1.4.7]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.4.7
[1.4.6]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.4.6
[1.4.5]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.4.5
[1.4.4]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.4.4
[1.4.3]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.4.3
[1.4.2]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.4.2
[1.4.1]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.4.1
[1.4.0]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.4.0
[1.3.5]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.3.5
[1.3.4]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.3.4
[1.3.3]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.3.3
[1.3.2]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.3.2
[1.3.1]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.3.1
[1.3.0]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.3.0
[1.2.0]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.2.0
[1.1.0]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.1.0
[1.0.0]: https://github.com/alvaromarquezweb/amw-toolbox/releases/tag/v1.0.0
