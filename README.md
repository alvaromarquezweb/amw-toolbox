# AMW Toolbox

A lightweight WordPress toolbox for **cleanup, hardening, performance optimization and client-site management**.

AMW Toolbox brings together a collection of optional WordPress tweaks that would normally require several snippets, plugins or manual configuration.

Every feature is **disabled by default**. The plugin does nothing until an option is explicitly enabled, and the whole settings panel is available to administrators only.

## Features

### Administration

Customize and simplify the WordPress administration area:

* Hide selected admin menu items (the list is detected from the real menu, and items the current user cannot access are left out)
* Hide selected admin bar elements (detected from the live admin bar)
* Hide admin notices from users who cannot manage options
* Hide the admin bar on the front end for non-administrators
* Hide the WordPress welcome panel
* Disable the block-based widgets editor
* Hide the WordPress font library (disables the core font manager: the site editor picker, the Appearance -> Fonts page added in WordPress 7.0, and its REST endpoints; fonts already installed keep working). Handy on Divi sites, where fonts uploaded here do not show in the builder
* Hide the default theme recommendation from Site Health
* Disable the periodic "Is this admin email still correct?" verification screen

### Utilities

Optional extras that add a capability to WordPress or the admin, instead of hiding, cleaning or hardening something:

* Provide a `[amw_firma]` shortcode that prints a centralized footer credit (copyright with the dynamic year plus a "Hecho con ♥ por" author line). Attributes: `cliente` (defaults to the site name), `desde` (start year: `desde="2020"` prints 2020–2026), `align` (`right`/`left`/`center`, applied with an `amw-firma--*` modifier class), `color_corazon` (applied through the `--amw-firma-heart` CSS variable), `tipo` (picks a signature style: `corazon` "Hecho con ♥ por", `web` "Diseño web por", `desarrollo` "Desarrollado por", `creado` "Creado por", or your own, written in the Utilities tab one per line as `name | text` with `{creator}` and `{heart}` placeholders; the default style is chosen from a dropdown in the same tab) and `pastilla` (`simple` for just the name, or `clara`/`oscura`/`personalizada`; defaults to the panel setting) and `texto` (a one-off text with the same placeholders, e.g. `[amw_firma texto="Desarrollado por {creator}"]`). The creator name, link, heart color and pill style (light, dark, or custom with your own background and hover colors) can be set from the Utilities tab (enable "Footer signature" first), and the `amw_firma_args` filter still overrides everything from code. Creator name and link start empty (without a creator the credit line is not printed), and there is no default icon: choose an image from the media library in the Utilities tab, or use the `amw_firma_logo` filter for an inline SVG that follows the text color. Its small stylesheet loads only on pages that use the shortcode.
* Replace the admin footer text ("Thank you for creating with WordPress") with your own
* Block the dashboard for logged-in users without editing permission (subscribers and custom roles such as a bookings manager), redirecting them out of `/wp-admin`; administrators and editors are unaffected, and the redirect target can be changed per role with the `amw_toolbox_dashboard_redirect` filter (see the note below)

### Comments

* Completely disable WordPress comments
* Disable trackbacks and pingbacks
* Remove the Comments menu from the administration
* Prevent access to the comments management screen

### Security & Hardening

Optional security and privacy-related tweaks:

* Hide the WordPress version
* Remove the `X-Powered-By` header
* Add `X-Content-Type-Options: nosniff`
* Add `X-Frame-Options: SAMEORIGIN`
* Add a restrictive `Referrer-Policy`
* Add `Strict-Transport-Security` (HSTS), sent only over HTTPS
* Add a restrictive `Permissions-Policy` (disables camera, microphone and geolocation site-wide)
* Clean unnecessary tags from the `<head>`
* Disable all RSS/Atom feeds (posts, comments, categories, authors), redirecting the feed URLs to the home page
* Disable XML-RPC
* Harden XML-RPC without disabling it, by removing the most-abused methods (pingbacks and `system.multicall`) and the `X-Pingback` header
* Disable the built-in theme/plugin file editor
* Block public user enumeration
* Disable WordPress Application Passwords
* Block the REST API for logged-out visitors (returns 401 for anonymous requests; oEmbed stays allowed and extra routes can be whitelisted with the `amw_toolbox_rest_anon_allowed_routes` filter). Use with care, as it can break front-end features that use the REST API

> These options are intentionally independent. Enable only the protections that are appropriate for your website.

### Performance & Cleanup

Reduce unnecessary WordPress resources and behavior:

* Disable or slow down the Heartbeat API
* Limit or disable post revisions, with a manual tool to delete revisions already stored
* Choose how many days trashed items are kept before being permanently deleted
* Remove Gutenberg/block editor CSS from the front end
* Disable Dashicons for logged-out visitors
* Disable oEmbed
* Disable automatic scaling of very large images
* Prevent selected intermediate image sizes from being generated
* Disable WordPress emojis
* Disable remote block patterns (stops WordPress fetching patterns from the wp.org directory)

### Divi

Specific options for websites using **Elegant Themes Divi** (shown only when Divi is active):

* Replace Divi's viewport configuration with a standard responsive viewport that allows user zooming
* Disable the Divi "Projects" (portfolio) post type and its categories/tags when unused, removing it from the admin and its public URLs

### WooCommerce

When WooCommerce is active, AMW Toolbox provides additional options:

* Disable WooCommerce Analytics
* Disable WooCommerce promotional/admin ads
* Disable marketplace suggestions
* Disable WooCommerce usage tracking
* Hide the WooCommerce Extensions/Marketplace menu
* Load WooCommerce front-end styles only on store-related pages

> Framework options (Divi, WooCommerce) are only displayed when the matching framework is installed and active. The settings header shows which frameworks were detected and how many optimizations are currently enabled.

### Maintenance

* Export the current configuration as a JSON file
* Import a configuration from a JSON file (validated against the known options before saving)
* Reset all settings to their defaults
* Delete expired transients left in the options table

### Overlap notes

When an option is also handled natively by a detected page builder (for example disabling emojis in Divi), AMW Toolbox shows a short note recommending where to manage it, so the same thing is not toggled in two places.

The same applies to Yoast SEO: when Yoast is active, the options it also covers under SEO -> Advanced -> Crawl optimization (hiding the WordPress version, removing X-Powered-By, head cleanup, disabling RSS feeds and disabling emojis) show a note suggesting you keep them in Yoast and leave them off here. The options are not removed, so sites without Yoast keep them as usual.

Similarly, when Shield Security (wp-simple-firewall) is active, the options it also covers (both XML-RPC options, user enumeration, the file editor, Application Passwords, and the X-Content-Type-Options, X-Frame-Options and Referrer-Policy headers) show a note suggesting you manage them in Shield, and Shield appears in the detected-frameworks row.

The same happens with Wordfence, which overlaps on fewer options: hiding the WordPress version, blocking user enumeration and disabling Application Passwords. When Wordfence is active those three show a note, and Wordfence appears in the detected-frameworks row. A note can name more than one plugin when several that cover the same option are active at once.

## Philosophy

AMW Toolbox follows a simple principle:

> **Do not change anything unless the administrator explicitly enables it.**

The plugin ships with all options disabled, and it avoids duplicating what a page builder or theme already does well, pointing you to the better place instead.

This makes it suitable for development environments, client websites and custom WordPress installations where unnecessary functionality needs to be removed without adding a large collection of plugins.

## Installation

### From GitHub

1. Download or clone the repository.
2. Upload the `amw-toolbox` folder to:

```text
/wp-content/plugins/
```

3. Activate **AMW Toolbox** from **Plugins → Installed Plugins**.
4. Go to:

```text
Settings → AMW Toolbox
```

5. Enable the features you need.

### Using Git

```bash
git clone https://github.com/alvaromarquezweb/amw-toolbox.git
```

Then place the plugin directory inside:

```text
wp-content/plugins/
```

## Configuration

After activation, the plugin adds its configuration panel under:

**Settings → AMW Toolbox**

Options are organized into tabs (with a search box, a counter per tab and a "?" help icon next to each option) so individual features can be enabled or disabled independently. The panel and all of its actions are restricted to administrators.

The plugin stores its configuration in the WordPress option:

```text
amw_toolbox_options
```

## Important considerations

Some options can affect website functionality and should be tested before enabling them on a production website.

### Heartbeat

Disabling the Heartbeat API also disables functionality such as:

* Autosave
* Post locking
* Other features that depend on Heartbeat requests

### Block editor CSS

Removing WordPress block CSS can affect pages or content that use Gutenberg/core blocks.

### WooCommerce styles

Conditional WooCommerce styles should be tested carefully on custom pages, especially when WooCommerce components are used outside standard shop, product, cart, checkout or account pages.

### Application Passwords

Disabling Application Passwords can affect integrations and external applications that use the WordPress REST API with this authentication method.

### Post revisions and trash

Revision and trash settings affect how WordPress behaves from that point forward. Existing revisions are not deleted automatically by the revision setting; use the manual tool for that.

### HSTS

Enable `Strict-Transport-Security` only on sites served fully over HTTPS. A wrong setup can make the site unreachable in browsers for a while. The header is only sent on HTTPS requests.

### Divi Projects

Disabling the Divi Projects post type removes it and its public URLs. Enable it only on sites that do not use the Divi portfolio.

### Dashboard access

Blocking the dashboard redirects every logged-in user who cannot edit content away from `/wp-admin`, the profile screen (`profile.php`) included, so affected users cannot change their own password — an administrator has to reset it for them. AJAX (`admin-ajax.php`), `admin-post.php` form handlers and WP-Cron are deliberately never blocked, so front-end plugins that talk to the admin (for example AMW Reservas renewing its booking-panel nonce) keep working. Other plugins can send a specific role to a custom location with the `amw_toolbox_dashboard_redirect` filter, which receives the default URL and the current `WP_User`.

## Uninstallation

AMW Toolbox includes an uninstall routine.

When the plugin is permanently deleted from WordPress, its stored configuration is removed from the database.

On multisite installations, the uninstall routine removes the plugin options from all sites in the network.

## Automatic Updates

AMW Toolbox uses the **Plugin Update Checker** library to check for updates from this GitHub repository.

The plugin tracks the `main` branch for updates.

## Requirements

* WordPress
* PHP version compatible with the installed WordPress version
* WooCommerce and Divi are both optional

## Compatibility

AMW Toolbox is designed to work as a collection of independent WordPress tweaks.

Because some options modify WordPress core behavior, front-end assets or third-party plugin functionality, compatibility depends on the configuration enabled for each website.

Always test configuration changes before applying them to a production site.

## License

AMW Toolbox is licensed under the **GNU General Public License v2.0 or later**.

See [`LICENSE`](LICENSE) for the complete license text.

## Author

**Álvaro Márquez Díaz**

* Website: https://alvaromarquezweb.com
* GitHub: https://github.com/alvaromarquezweb

---

### Disclaimer

AMW Toolbox is intended for administrators and developers who understand the effects of the options they enable.

The plugin provides configuration switches for potentially disruptive WordPress changes. The administrator is responsible for testing and validating the selected configuration on each website.
