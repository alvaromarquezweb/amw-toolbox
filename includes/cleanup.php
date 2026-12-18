<?php
/**
 * AMW Toolbox - Cleanup: every tweak, each one gated behind its own option.
 *
 * All hook callbacks are named functions (amw_toolbox_*) rather than closures,
 * so they can be located, debugged and removed with remove_action()/remove_filter().
 * Callbacks read the (request-cached) options via amw_toolbox_get_options().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$amw_toolbox_o = amw_toolbox_get_options();


/* ═══════════════════════════════════════════════════════════════════════════
   1. ADMIN AREA: hide selected items
   ═══════════════════════════════════════════════════════════════════════════ */

if ( ! empty( $amw_toolbox_o['hidden_menus'] ) ) {
	add_action( 'admin_menu', 'amw_toolbox_hide_admin_menus', 9999 );
}

if ( ! empty( $amw_toolbox_o['hidden_adminbar'] ) ) {
	add_action( 'wp_before_admin_bar_render', 'amw_toolbox_hide_admin_bar' );
}

if ( $amw_toolbox_o['hide_notices_for_clients'] ) {
	add_action( 'admin_head', 'amw_toolbox_hide_admin_notices', 1 );
}

if ( $amw_toolbox_o['hide_admin_bar_front'] ) {
	add_filter( 'show_admin_bar', 'amw_toolbox_admin_bar_front' );
}

if ( $amw_toolbox_o['hide_welcome_panel'] ) {
	add_action( 'admin_init', 'amw_toolbox_hide_welcome_panel' );
}

if ( $amw_toolbox_o['disable_block_widgets'] ) {
	add_filter( 'use_widgets_block_editor', '__return_false' );
	add_filter( 'gutenberg_use_widgets_block_editor', '__return_false' );
}

// Disable the core font library. On sites managed with Divi (or another font
// manager of its own) it is redundant and confusing: whatever is uploaded there
// does not show up in the builder. It is blocked completely: the site editor
// setting, the admin page WordPress 7.0 adds (Appearance -> Fonts) and the REST
// endpoints used to upload fonts. Fonts that are already installed keep working.
if ( $amw_toolbox_o['disable_font_library'] ) {
	add_filter( 'block_editor_settings_all', 'amw_toolbox_disable_font_library_setting' );
	add_action( 'admin_menu', 'amw_toolbox_remove_font_library_menu', 999 );
	add_action( 'admin_init', 'amw_toolbox_block_font_library_page' );
	add_filter( 'rest_endpoints', 'amw_toolbox_block_font_library_rest' );
}

// Hide the font library in the site editor and the block editor.
function amw_toolbox_disable_font_library_setting( $settings ) {
	$settings['fontLibraryEnabled'] = false;
	return $settings;
}

// Remove the Appearance -> Fonts link (WordPress 7.0+).
function amw_toolbox_remove_font_library_menu() {
	remove_submenu_page( 'themes.php', 'font-library.php' );
}

// Block direct access to the fonts page by URL.
function amw_toolbox_block_font_library_page() {
	if ( isset( $GLOBALS['pagenow'] ) && 'font-library.php' === $GLOBALS['pagenow'] ) {
		wp_safe_redirect( admin_url() );
		exit;
	}
}

// Remove the REST endpoints that manage fonts (font-families and their nested
// font-faces), which is where uploads really happen. This is the part that
// blocks the feature completely instead of just hiding it.
function amw_toolbox_block_font_library_rest( $endpoints ) {
	foreach ( array_keys( $endpoints ) as $route ) {
		if ( false !== strpos( $route, '/wp/v2/font-families' ) || false !== strpos( $route, '/wp/v2/font-faces' ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
}

if ( $amw_toolbox_o['hide_default_theme_notice'] ) {
	add_filter( 'site_status_tests', 'amw_toolbox_hide_default_theme_notice' );
}

function amw_toolbox_hide_admin_menus() {
	foreach ( amw_toolbox_get_options()['hidden_menus'] as $slug ) {
		// The AMW menu holds this panel, so it can never be hidden.
		if ( 'amw-core' === $slug ) {
			continue;
		}
		remove_menu_page( $slug );
	}
}

function amw_toolbox_hide_admin_bar() {
	global $wp_admin_bar;
	foreach ( amw_toolbox_get_options()['hidden_adminbar'] as $node ) {
		$wp_admin_bar->remove_node( $node );
	}
}

// Hide every admin notice for users who cannot manage options (i.e. clients).
function amw_toolbox_hide_admin_notices() {
	if ( current_user_can( 'manage_options' ) ) {
		return;
	}
	remove_all_actions( 'admin_notices' );
	remove_all_actions( 'all_admin_notices' );
}

// Hide the front-end admin bar for everyone except administrators.
function amw_toolbox_admin_bar_front( $show ) {
	return current_user_can( 'manage_options' ) ? $show : false;
}

// Remove the "Welcome to WordPress" panel from the dashboard.
function amw_toolbox_hide_welcome_panel() {
	remove_action( 'welcome_panel', 'wp_welcome_panel' );
}

// Remove the Site Health "have a default theme available" recommendation by
// dropping the core theme_version test (Tools -> Site Health).
function amw_toolbox_hide_default_theme_notice( $tests ) {
	unset( $tests['direct']['theme_version'] );
	return $tests;
}


/* ═══════════════════════════════════════════════════════════════════════════
   2. DISABLE COMMENTS
   ═══════════════════════════════════════════════════════════════════════════ */

if ( $amw_toolbox_o['disable_comments'] ) {
	add_action( 'admin_init', 'amw_toolbox_disable_comments_admin' );
	add_action( 'admin_menu', 'amw_toolbox_remove_comments_menu' );
	add_filter( 'comments_open',  '__return_false',       20 );
	add_filter( 'pings_open',     '__return_false',       20 );
	add_filter( 'comments_array', '__return_empty_array', 10 );
	add_action( 'wp_before_admin_bar_render', 'amw_toolbox_remove_comments_admin_bar' );
	add_action( 'wp_dashboard_setup', 'amw_toolbox_remove_comments_dashboard_widget' );
	add_filter( 'rest_endpoints', 'amw_toolbox_remove_comments_rest' );
}

function amw_toolbox_disable_comments_admin() {
	global $pagenow;

	// Redirect any attempt to open the comments screen.
	if ( 'edit-comments.php' === $pagenow ) {
		wp_safe_redirect( admin_url() );
		exit;
	}

	// Remove comment and ping support from every post type.
	foreach ( get_post_types() as $type ) {
		if ( post_type_supports( $type, 'comments' ) ) {
			remove_post_type_support( $type, 'comments' );
			remove_post_type_support( $type, 'trackbacks' );
		}
	}
}

function amw_toolbox_remove_comments_menu() {
	remove_menu_page( 'edit-comments.php' );
}

// Drop the comments bubble from the admin bar (back end and front end).
function amw_toolbox_remove_comments_admin_bar() {
	global $wp_admin_bar;
	if ( is_object( $wp_admin_bar ) ) {
		$wp_admin_bar->remove_node( 'comments' );
	}
}

// Drop the "Recent Comments" widget from the dashboard.
function amw_toolbox_remove_comments_dashboard_widget() {
	remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
}

// Remove the comments REST routes (/wp/v2/comments and its sub-routes).
function amw_toolbox_remove_comments_rest( $endpoints ) {
	foreach ( array_keys( $endpoints ) as $route ) {
		if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
}


/* ═══════════════════════════════════════════════════════════════════════════
   3. HEAD, HTTP HEADERS & HARDENING
   ═══════════════════════════════════════════════════════════════════════════ */

// Hide the WordPress version from the <head>, RSS feeds and HTTP headers.
if ( $amw_toolbox_o['hide_wp_version'] ) {
	add_filter( 'the_generator', '__return_empty_string' );
	remove_action( 'wp_head', 'wp_generator' );
}

// A single send_headers callback handles the X-Powered-By removal and the
// optional security headers, so send_headers is only hooked once.
if ( $amw_toolbox_o['remove_powered_by'] || $amw_toolbox_o['header_nosniff'] || $amw_toolbox_o['header_frame'] || $amw_toolbox_o['header_referrer'] || $amw_toolbox_o['header_hsts'] || $amw_toolbox_o['header_permissions_policy'] ) {
	add_action( 'send_headers', 'amw_toolbox_http_headers' );
}

function amw_toolbox_http_headers() {
	if ( headers_sent() ) {
		return;
	}

	$o = amw_toolbox_get_options();

	if ( $o['remove_powered_by'] ) {
		header_remove( 'X-Powered-By' );
	}
	if ( $o['header_nosniff'] ) {
		header( 'X-Content-Type-Options: nosniff' );
	}
	if ( $o['header_frame'] ) {
		header( 'X-Frame-Options: SAMEORIGIN' );
	}
	if ( $o['header_referrer'] ) {
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	}
	if ( $o['header_hsts'] && is_ssl() ) {
		header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' );
	}
	if ( $o['header_permissions_policy'] ) {
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
	}
}

// Stop the periodic "Is this admin email still correct?" verification screen.
if ( $amw_toolbox_o['disable_admin_email_check'] ) {
	add_filter( 'admin_email_check_interval', '__return_zero' );
}

// Replace the admin footer text ("Thank you for creating with WordPress").
if ( $amw_toolbox_o['custom_admin_footer'] ) {
	add_filter( 'admin_footer_text', 'amw_toolbox_custom_admin_footer' );
}

// Block the dashboard for logged-in users without editing permission.
if ( $amw_toolbox_o['block_dashboard_non_editors'] ) {
	add_action( 'admin_init', 'amw_toolbox_block_dashboard_non_editors' );
}

function amw_toolbox_custom_admin_footer() {
	$o = amw_toolbox_get_options();
	return $o['admin_footer_text'];
}

/**
 * Redirect logged-in users who cannot edit content away from /wp-admin.
 *
 * Runs on admin_init. Anyone without the `edit_posts` capability (subscribers
 * and custom roles such as a bookings manager) is sent out of the dashboard,
 * including the profile screen (profile.php), so an administrator must reset
 * those users' passwords for them. Administrators and editors are untouched,
 * and logged-out visitors are left alone (WordPress already sends them to the
 * login screen).
 *
 * Deliberate exceptions, never redirected:
 * - admin-ajax.php (wp_doing_ajax): front-end plugins talk to the admin over
 *   admin-ajax. AMW Reservas, for example, renews its booking-panel nonce there;
 *   blocking it would surface a false "session expired".
 * - admin-post.php: front-end form handlers post here.
 * - WP-Cron (wp_doing_cron): scheduled tasks run in an admin context.
 *
 * The redirect target passes through the `amw_toolbox_dashboard_redirect`
 * filter, so another plugin can send a particular role somewhere specific
 * (e.g. AMW Reservas routing its bookings manager to its own panel):
 *
 *     add_filter( 'amw_toolbox_dashboard_redirect', function ( $url, $user ) {
 *         return in_array( 'amw_reservas_manager', (array) $user->roles, true )
 *             ? admin_url( 'admin.php?page=amw-reservas' ) // or a front-end URL
 *             : $url;
 *     }, 10, 2 );
 *
 * Filter arguments: string $url (default redirect URL), WP_User $user (current user).
 */
function amw_toolbox_block_dashboard_non_editors() {
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	global $pagenow;
	if ( 'admin-post.php' === $pagenow ) {
		return;
	}

	if ( ! is_user_logged_in() || current_user_can( 'edit_posts' ) ) {
		return;
	}

	$redirect = apply_filters( 'amw_toolbox_dashboard_redirect', home_url( '/' ), wp_get_current_user() );
	wp_safe_redirect( $redirect );
	exit;
}

// Remove unnecessary tags WordPress adds to the <head> by default.
if ( $amw_toolbox_o['clean_head_tags'] ) {
	remove_action( 'wp_head', 'rsd_link' );                            // RSD
	remove_action( 'wp_head', 'wlwmanifest_link' );                    // Windows Live Writer
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );                // Shortlink
	remove_action( 'wp_head', 'feed_links', 2 );                       // Feeds (posts)
	remove_action( 'wp_head', 'feed_links_extra', 3 );                 // Feeds (extra)
	remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 ); // Prev/Next
}

// Disable all RSS/Atom feeds: redirect every feed endpoint to the home page
// and drop the feed discovery links from the head (independent of head cleanup).
if ( $amw_toolbox_o['disable_feeds'] ) {
	add_action( 'init', 'amw_toolbox_disable_feeds_init' );
}

function amw_toolbox_disable_feeds_init() {
	remove_action( 'wp_head', 'feed_links', 2 );
	remove_action( 'wp_head', 'feed_links_extra', 3 );

	foreach ( array( 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom', 'do_feed_rss2_comments', 'do_feed_atom_comments' ) as $feed_hook ) {
		add_action( $feed_hook, 'amw_toolbox_redirect_feed', 1 );
	}
}

function amw_toolbox_redirect_feed() {
	wp_safe_redirect( home_url( '/' ), 301 );
	exit;
}

// Disable XML-RPC.
if ( $amw_toolbox_o['disable_xmlrpc'] ) {
	add_filter( 'xmlrpc_enabled', '__return_false' );
}

// Harden XML-RPC without turning it off: drop the most-abused methods (pingbacks
// and system.multicall) and the X-Pingback header, leaving the rest working.
if ( $amw_toolbox_o['xmlrpc_harden'] ) {
	add_filter( 'xmlrpc_methods', 'amw_toolbox_harden_xmlrpc_methods' );
	add_filter( 'wp_headers', 'amw_toolbox_remove_xpingback_header' );
}

function amw_toolbox_harden_xmlrpc_methods( $methods ) {
	unset( $methods['pingback.ping'] );
	unset( $methods['pingback.extensions.getPingbacks'] );
	unset( $methods['system.multicall'] );
	return $methods;
}

function amw_toolbox_remove_xpingback_header( $headers ) {
	unset( $headers['X-Pingback'] );
	return $headers;
}

// Prevent editing themes/plugins from the admin. wp-config.php is the canonical
// place for this constant; it is defined here only as a convenience and only if
// it is not already defined, so a wp-config setting always wins.
if ( $amw_toolbox_o['disallow_file_edit'] && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

// Block user enumeration: ?author=N scans and the public REST users endpoints.
if ( $amw_toolbox_o['block_user_enumeration'] ) {
	add_action( 'init', 'amw_toolbox_block_author_scan' );
	add_filter( 'rest_endpoints', 'amw_toolbox_block_rest_user_enum' );
}

function amw_toolbox_block_author_scan() {
	if ( is_admin() || ! isset( $_GET['author'] ) ) {
		return;
	}
	$author = sanitize_text_field( wp_unslash( $_GET['author'] ) );
	if ( '' !== $author && ctype_digit( $author ) ) {
		wp_safe_redirect( home_url(), 301 );
		exit;
	}
}

function amw_toolbox_block_rest_user_enum( $endpoints ) {
	if ( is_user_logged_in() ) {
		return $endpoints;
	}
	unset( $endpoints['/wp/v2/users'] );
	unset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
	return $endpoints;
}

// Disable Application Passwords.
if ( $amw_toolbox_o['disable_app_passwords'] ) {
	add_filter( 'wp_is_application_passwords_available', '__return_false' );
}

// Block the REST API for logged-out visitors.
if ( $amw_toolbox_o['disable_anon_rest'] ) {
	add_filter( 'rest_authentication_errors', 'amw_toolbox_block_anon_rest' );
}

/**
 * Return a 401 error for REST requests from logged-out visitors.
 *
 * Any earlier authentication error is respected and logged-in users pass
 * through. Some routes are always allowed so front-end features keep working:
 * by default the oEmbed ones (embeds). The list can be extended with the
 * amw_toolbox_rest_anon_allowed_routes filter, for example:
 *
 *     add_filter( 'amw_toolbox_rest_anon_allowed_routes', function ( $routes ) {
 *         $routes[] = '/contact-form-7/'; // let your forms plugin through
 *         return $routes;
 *     } );
 *
 * @param mixed $result Accumulated authentication result (null if none yet).
 * @return mixed
 */
function amw_toolbox_block_anon_rest( $result ) {
	// If there is already an authentication error (or other response), keep it.
	if ( ! empty( $result ) ) {
		return $result;
	}
	if ( is_user_logged_in() ) {
		return $result;
	}

	// Current REST route (from the query var, with REQUEST_URI as a fallback).
	$route = '';
	if ( isset( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
		$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
	} elseif ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
		$route = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
	}

	// Routes that are always allowed (extendable through the filter).
	$allowed = apply_filters( 'amw_toolbox_rest_anon_allowed_routes', array( '/oembed/' ) );
	foreach ( (array) $allowed as $prefix ) {
		if ( '' !== $prefix && false !== strpos( $route, $prefix ) ) {
			return $result;
		}
	}

	return new WP_Error(
		'amw_rest_forbidden',
		__( 'The REST API is restricted to logged-in users on this site.', 'amw-toolbox' ),
		array( 'status' => 401 )
	);
}


// Login: two light protections, both ON by default.
//
// Honeypot: the hooks are always registered and the decision is taken inside the
// callbacks, so the amw_login_honeypot_enabled filter can force the feature on or
// off from code whatever the panel says. The filter receives the panel value:
//
//     add_filter( 'amw_login_honeypot_enabled', '__return_false' ); // turn it off
//
// Generic error: only registered when the option is on.
add_action( 'login_form', 'amw_toolbox_login_honeypot_field' );
add_filter( 'authenticate', 'amw_toolbox_login_honeypot_check', 30, 3 );

if ( $amw_toolbox_o['login_generic_error'] ) {
	add_filter( 'wp_login_errors', 'amw_toolbox_login_generic_errors' );
}

/**
 * Is the login honeypot active? The panel value goes through the
 * amw_login_honeypot_enabled filter.
 *
 * @return bool
 */
function amw_toolbox_login_honeypot_enabled() {
	return (bool) apply_filters( 'amw_login_honeypot_enabled', amw_toolbox_is_on( 'login_honeypot' ) );
}

/**
 * Print the decoy field inside the login form (action login_form). It is moved
 * off screen and hidden from assistive technology, so people never meet it.
 */
function amw_toolbox_login_honeypot_field() {
	if ( ! amw_toolbox_login_honeypot_enabled() ) {
		return;
	}
	?>
	<div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;">
		<label><?php esc_html_e( 'Website', 'amw-toolbox' ); ?>
			<input type="text" name="amw_website" value="" tabindex="-1" autocomplete="off">
		</label>
	</div>
	<?php
}

/**
 * Reject the login when the decoy field arrives filled.
 *
 * If the field is not in the request at all (XML-RPC, REST, application
 * passwords, other login forms) nothing happens, so those flows are untouched.
 * The message is the same one the generic-error option shows, so a bot learns
 * nothing from it.
 *
 * @param WP_User|WP_Error|null $user     Result of the earlier authenticate callbacks.
 * @param string                $username Username or email.
 * @param string                $password Password.
 * @return WP_User|WP_Error|null
 */
function amw_toolbox_login_honeypot_check( $user, $username = '', $password = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the login form has no nonce.
	if ( ! isset( $_POST['amw_website'] ) ) {
		return $user;
	}
	if ( ! amw_toolbox_login_honeypot_enabled() ) {
		return $user;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only checked for emptiness.
	$value  = wp_unslash( $_POST['amw_website'] );
	$filled = is_array( $value ) ? ! empty( $value ) : '' !== (string) $value;

	if ( $filled ) {
		return new WP_Error( 'amw_honeypot', __( 'The credentials you entered are not correct.', 'amw-toolbox' ) );
	}

	return $user;
}

/**
 * Replace the messages that reveal whether an account exists with one generic
 * message. Works on the WP_Error of the login screen (wp_login_errors), so any
 * other error in it (blocked cookies, two-factor, security plugin notices) is
 * kept as it is.
 *
 * @param WP_Error $errors Errors shown on the login screen.
 * @return WP_Error
 */
function amw_toolbox_login_generic_errors( $errors ) {
	if ( ! ( $errors instanceof WP_Error ) ) {
		return $errors;
	}

	$codes = array( 'invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo', 'empty_username', 'empty_password' );
	$found = array_intersect( $codes, $errors->get_error_codes() );

	if ( ! $found ) {
		return $errors;
	}

	foreach ( $found as $code ) {
		$errors->remove( $code );
	}
	$errors->add( 'amw_login_generic', __( 'The credentials you entered are not correct.', 'amw-toolbox' ) );

	return $errors;
}


/* ═══════════════════════════════════════════════════════════════════════════
   4. PERFORMANCE
   ═══════════════════════════════════════════════════════════════════════════ */

// Heartbeat API: disable completely or slow down to ~60s.
// Disabling also turns off autosave and post locking while editing.
if ( 'off' === $amw_toolbox_o['heartbeat_mode'] ) {
	add_action( 'init', 'amw_toolbox_deregister_heartbeat', 1 );
} elseif ( 'slow' === $amw_toolbox_o['heartbeat_mode'] ) {
	add_filter( 'heartbeat_settings', 'amw_toolbox_slow_heartbeat' );
}

function amw_toolbox_deregister_heartbeat() {
	wp_deregister_script( 'heartbeat' );
}

function amw_toolbox_slow_heartbeat( $settings ) {
	$settings['interval'] = 60;
	return $settings;
}

// Post revisions: cap or disable how many WordPress keeps from now on.
// wp-config.php is the canonical place; defined here only if not already set.
if ( ! defined( 'WP_POST_REVISIONS' ) ) {
	if ( 'disable' === $amw_toolbox_o['revisions_mode'] ) {
		define( 'WP_POST_REVISIONS', false );
	} elseif ( 'limit' === $amw_toolbox_o['revisions_mode'] ) {
		define( 'WP_POST_REVISIONS', max( 0, (int) $amw_toolbox_o['revisions_limit'] ) );
	}
}

// Trash auto-empty interval (days). wp-config.php wins if already defined.
if ( ! defined( 'EMPTY_TRASH_DAYS' ) && 'days' === $amw_toolbox_o['empty_trash_mode'] ) {
	define( 'EMPTY_TRASH_DAYS', max( 0, (int) $amw_toolbox_o['empty_trash_days'] ) );
}

// Stop WordPress fetching block patterns from the wp.org pattern directory.
if ( $amw_toolbox_o['disable_remote_block_patterns'] ) {
	add_filter( 'should_load_remote_block_patterns', '__return_false' );
}

// Remove the front-end block editor (Gutenberg) CSS.
if ( $amw_toolbox_o['remove_block_css'] ) {
	add_action( 'wp_enqueue_scripts', 'amw_toolbox_dequeue_block_css', 100 );
}

function amw_toolbox_dequeue_block_css() {
	wp_dequeue_style( 'wp-block-library' );
	wp_dequeue_style( 'wp-block-library-theme' );
	wp_dequeue_style( 'global-styles' );
	wp_dequeue_style( 'classic-theme-styles' );
}

// Disable Dashicons on the front for logged-out visitors (kept for the admin bar
// when logged in).
if ( $amw_toolbox_o['disable_dashicons'] ) {
	add_action( 'wp_enqueue_scripts', 'amw_toolbox_dequeue_dashicons', 100 );
}

function amw_toolbox_dequeue_dashicons() {
	if ( is_user_logged_in() ) {
		return;
	}
	wp_dequeue_style( 'dashicons' );
	wp_deregister_style( 'dashicons' );
}

// Disable oEmbed: drop the discovery links, stop auto-discovery and remove the
// front-end wp-embed.js.
if ( $amw_toolbox_o['disable_oembed'] ) {
	add_action( 'init', 'amw_toolbox_disable_oembed', 9999 );
	add_action( 'wp_footer', 'amw_toolbox_dequeue_wp_embed' );
	add_filter( 'rest_endpoints', 'amw_toolbox_remove_oembed_rest' );
}

function amw_toolbox_disable_oembed() {
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	add_filter( 'embed_oembed_discover', '__return_false' );
	// Stop WordPress from resolving embeds of this site's own URLs.
	remove_filter( 'pre_oembed_result', 'wp_filter_pre_oembed_result', 10 );
}

// Remove the oEmbed REST routes (/oembed/1.0/...), so other sites cannot embed
// this one through them.
function amw_toolbox_remove_oembed_rest( $endpoints ) {
	foreach ( array_keys( $endpoints ) as $route ) {
		if ( 0 === strpos( $route, '/oembed/1.0' ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
}

function amw_toolbox_dequeue_wp_embed() {
	wp_deregister_script( 'wp-embed' );
}

// Disable WordPress's automatic scaling of very large image uploads (the
// "-scaled" versions created above big_image_size_threshold).
if ( $amw_toolbox_o['disable_big_image_scaling'] ) {
	add_filter( 'big_image_size_threshold', '__return_false' );
}

// Skip generating the chosen intermediate image sizes on upload (existing
// images are not affected).
if ( ! empty( $amw_toolbox_o['disabled_image_sizes'] ) ) {
	add_filter( 'intermediate_image_sizes_advanced', 'amw_toolbox_disable_image_sizes' );
}

function amw_toolbox_disable_image_sizes( $sizes ) {
	foreach ( amw_toolbox_get_options()['disabled_image_sizes'] as $name ) {
		unset( $sizes[ $name ] );
	}
	return $sizes;
}

// Disable emojis everywhere: front + admin scripts/styles, the TinyMCE plugin,
// the feed/email filters, the SVG URL and the s.w.org dns-prefetch.
if ( $amw_toolbox_o['disable_emojis'] ) {
	add_action( 'init', 'amw_toolbox_disable_emojis' );
}

function amw_toolbox_disable_emojis() {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	add_filter( 'tiny_mce_plugins', 'amw_toolbox_disable_emojis_tinymce' );
	add_filter( 'wp_resource_hints', 'amw_toolbox_disable_emojis_dns_prefetch', 10, 2 );
	add_filter( 'emoji_svg_url', '__return_false' );
}

function amw_toolbox_disable_emojis_tinymce( $plugins ) {
	return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
}

function amw_toolbox_disable_emojis_dns_prefetch( $urls, $relation_type ) {
	if ( 'dns-prefetch' === $relation_type ) {
		foreach ( $urls as $key => $url ) {
			if ( is_string( $url ) && false !== strpos( $url, 's.w.org/images/core/emoji/' ) ) {
				unset( $urls[ $key ] );
			}
		}
	}
	return $urls;
}


/* ═══════════════════════════════════════════════════════════════════════════
   5. DIVI
   ═══════════════════════════════════════════════════════════════════════════ */

// Replace Divi's viewport tag with one that allows zooming.
if ( $amw_toolbox_o['fix_divi_viewport'] ) {
	add_action( 'wp_head', 'amw_toolbox_fix_divi_viewport', 1 );
}

function amw_toolbox_fix_divi_viewport() {
	// Guarded here (not at plugin-load) because the theme loads after plugins;
	// on wp_head this is reliable, and it avoids emitting a stray viewport tag
	// on non-Divi sites.
	if ( ! amw_core_detect( 'divi' ) ) {
		return;
	}
	remove_action( 'wp_head', 'et_add_viewport_meta' );
	echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n";
}

// Disable Divi's "Projects" (portfolio) post type and its taxonomies when they
// are not used, removing them from the admin and their public URLs. Runs after
// Divi has registered them (priority 99 on init).
if ( $amw_toolbox_o['disable_divi_projects'] ) {
	add_action( 'init', 'amw_toolbox_disable_divi_projects', 99 );
}

function amw_toolbox_disable_divi_projects() {
	if ( ! amw_core_detect( 'divi' ) ) {
		return;
	}
	if ( post_type_exists( 'project' ) ) {
		unregister_post_type( 'project' );
	}
	foreach ( array( 'project_category', 'project_tag' ) as $tax ) {
		if ( taxonomy_exists( $tax ) ) {
			unregister_taxonomy( $tax );
		}
	}
}


/* ═══════════════════════════════════════════════════════════════════════════
   6. WOOCOMMERCE  (filters no-op when WooCommerce is inactive; callbacks that
      call Woo functions guard with function_exists)
   ═══════════════════════════════════════════════════════════════════════════ */

// Disable WooCommerce Analytics only (leaves the rest of WC Admin intact).
if ( $amw_toolbox_o['wc_disable_analytics'] ) {
	add_filter( 'woocommerce_admin_features', 'amw_toolbox_wc_disable_analytics' );
}

// Remove WooCommerce's promotional ads: admin inbox notes, payment and extension
// suggestions.
if ( $amw_toolbox_o['wc_disable_ads'] ) {
	add_filter( 'woocommerce_admin_features', 'amw_toolbox_wc_disable_ads' );
}

// Hide the in-admin Marketplace suggestions / product ads.
if ( $amw_toolbox_o['wc_disable_marketplace_suggestions'] ) {
	add_filter( 'woocommerce_allow_marketplace_suggestions', '__return_false' );
}

// Force WooCommerce usage tracking off.
if ( $amw_toolbox_o['wc_disable_tracker'] ) {
	add_filter( 'pre_option_woocommerce_allow_tracking', 'amw_toolbox_wc_disable_tracking' );
}

// Remove the WooCommerce → Extensions (Marketplace) submenu.
if ( $amw_toolbox_o['wc_hide_marketplace_menu'] ) {
	add_action( 'admin_menu', 'amw_toolbox_wc_hide_marketplace_menu', 999 );
}

// Dequeue the WooCommerce front-end styles on non-store pages.
if ( $amw_toolbox_o['wc_conditional_styles'] ) {
	add_action( 'wp_enqueue_scripts', 'amw_toolbox_wc_conditional_styles', 99 );
}

function amw_toolbox_wc_disable_tracking() {
	return 'no';
}

function amw_toolbox_wc_disable_analytics( $features ) {
	return array_values( array_diff( (array) $features, array( 'analytics' ) ) );
}

function amw_toolbox_wc_disable_ads( $features ) {
	$remove = array( 'remote-inbox-notifications', 'payment-gateway-suggestions', 'remote-free-extensions' );
	return array_values( array_diff( (array) $features, $remove ) );
}

function amw_toolbox_wc_hide_marketplace_menu() {
	remove_submenu_page( 'woocommerce', 'wc-addons' );
}

function amw_toolbox_wc_conditional_styles() {
	if ( ! function_exists( 'is_woocommerce' ) ) {
		return;
	}
	// Keep the styles on the actual store pages.
	if ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) {
		return;
	}
	wp_dequeue_style( 'woocommerce-layout' );
	wp_dequeue_style( 'woocommerce-smallscreen' );
	wp_dequeue_style( 'woocommerce-general' );
	wp_dequeue_style( 'wc-blocks-style' );
}

/* ═══════════════════════════════════════════════════════════════════════════
   7. YEAR OF THE SIGNATURE (used by [amw_firma]; there is no separate shortcode)
   ═══════════════════════════════════════════════════════════════════════════ */

/**
 * Current year (site timezone), already escaped. With a start year in the past
 * it returns a range, e.g. "2020" -> "2020–2026".
 *
 * @param string $start Optional start year.
 * @return string
 */
function amw_toolbox_current_year( $start = '' ) {
	$current = wp_date( 'Y' );
	$start   = preg_replace( '/[^0-9]/', '', (string) $start );

	if ( '' !== $start && (int) $start > 0 && (int) $start < (int) $current ) {
		return esc_html( $start . '–' . $current );
	}

	return esc_html( $current );
}


/* ═══════════════════════════════════════════════════════════════════════════
   8. SIGNATURE SHORTCODE  ([amw_firma], centralised footer credit)
   ═══════════════════════════════════════════════════════════════════════════ */

// Register the shortcode and get the stylesheet ready. The CSS is not enqueued
// here: it is only enqueued when a page really prints [amw_firma], so it is not
// loaded across the whole site.
if ( $amw_toolbox_o['enable_firma_shortcode'] ) {
	add_action( 'init', 'amw_toolbox_register_firma_shortcode', 99 );
	add_action( 'wp_enqueue_scripts', 'amw_toolbox_register_firma_style' );
}

function amw_toolbox_register_firma_shortcode() {
	add_shortcode( 'amw_firma', 'amw_toolbox_firma_shortcode' );
}

// Leave the stylesheet registered (not enqueued), ready to be enqueued on demand
// from the shortcode itself.
function amw_toolbox_register_firma_style() {
	wp_register_style(
		'amw-firma',
		AMW_TOOLBOX_URL . 'assets/css/firma.css',
		array(),
		AMW_TOOLBOX_VERSION
	);
}

/**
 * Default values of the credit, centralised in a single place.
 *
 * They go through the amw_firma_args filter so the author, the URL, the heart
 * color or the texts can be changed from one spot (for example in the child
 * theme's functions.php) without touching the plugin.
 *
 * @return array
 */
function amw_toolbox_firma_args() {
	$o = amw_toolbox_get_options();

	// The author and the URL come from the panel and are empty by default (with
	// no author the credit line is not printed). The color falls back to the
	// default red when empty. The amw_firma_args filter has the last word, so
	// everything can be overridden from code.
	$autor   = trim( (string) $o['firma_autor'] );
	$url     = trim( (string) $o['firma_url'] );
	$corazon = ( '' !== trim( (string) $o['firma_corazon'] ) ) ? $o['firma_corazon'] : '#b33a2b';

	$defaults = array(
		'autor'    => $autor,   // Link name (panel).
		'url'      => $url,     // Link destination (panel).
		'corazon'  => $corazon, // Heart color (panel).
		// Translatable texts (es_ES: "Hecho con", "por", "Todos los derechos reservados.").
		'hecho'    => __( 'Made with', 'amw-toolbox' ),          // Text before the heart.
		'por'      => __( 'by', 'amw-toolbox' ),                 // Text between the heart and the link.
		'derechos' => __( 'All rights reserved.', 'amw-toolbox' ), // End of the first line.
	);

	return apply_filters( 'amw_firma_args', $defaults );
}

/**
 * Available signature types: four built-in ones (corazon, web, desarrollo,
 * creado) plus the ones the user writes in the panel, one per line,
 * "slug | text". The text accepts {heart} (the heart) and {creator} (the badge
 * with the author). A custom line with the same slug replaces the built-in one.
 *
 * @param array $args Defaults (amw_toolbox_firma_args()).
 * @return array slug => template. Never empty.
 */
function amw_toolbox_firma_types( $args ) {
	$tipos = array(
		'corazon'    => trim( $args['hecho'] . ' {heart} ' . $args['por'] . ' {creator}' ),
		'web'        => __( 'Web design by {creator}', 'amw-toolbox' ),
		'desarrollo' => __( 'Developed by {creator}', 'amw-toolbox' ),
		'creado'     => __( 'Created by {creator}', 'amw-toolbox' ),
	);

	$o = amw_toolbox_get_options();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $o['firma_tipos'] ) as $linea ) {
		if ( false === strpos( $linea, '|' ) ) {
			continue;
		}
		list( $slug, $texto ) = array_map( 'trim', explode( '|', $linea, 2 ) );
		$slug = sanitize_key( $slug );
		if ( '' !== $slug && '' !== $texto ) {
			$tipos[ $slug ] = $texto;
		}
	}

	return $tipos;
}

/**
 * Slug of the default signature type (the one chosen in the panel). If it no
 * longer exists, falls back to "corazon".
 *
 * @param array $tipos Result of amw_toolbox_firma_types().
 * @return string
 */
function amw_toolbox_firma_default_type( $tipos ) {
	$o    = amw_toolbox_get_options();
	$slug = sanitize_key( $o['firma_estilo'] );
	return isset( $tipos[ $slug ] ) ? $slug : 'corazon';
}

/**
 * Print the footer signature.
 *
 * Usage examples:
 *   [amw_firma]
 *   [amw_firma cliente="El Pizzaloriano" align="center"]
 *   [amw_firma color_corazon="#0a7"]
 *   [amw_firma pastilla="simple"]
 *   [amw_firma desde="2020"]
 *   [amw_firma tipo="web"]
 *   [amw_firma texto="Desarrollado por {creator}"]
 *
 * @param array $atts Shortcode attributes.
 * @return string Signature HTML.
 */
function amw_toolbox_firma_shortcode( $atts ) {
	$args = amw_toolbox_firma_args();

	$atts = shortcode_atts(
		array(
			'cliente'       => get_bloginfo( 'name' ), // Defaults to the site name.
			'align'         => 'right',                 // right, left or center.
			'color_corazon' => $args['corazon'],
			'pastilla'      => '',                      // simple, clara, oscura or personalizada (default: the panel's).
			'desde'         => '',                      // Start year: desde="2020" -> 2020–2026.
			'tipo'          => '',                      // Slug of a type defined in the panel.
			'texto'         => '',                      // Custom text, with {heart} and {creator}.
		),
		$atts,
		'amw_firma'
	);

	// The page does use the signature, so enqueue the CSS (if it was registered
	// on wp_enqueue_scripts, WordPress prints it in the footer).
	if ( ! wp_style_is( 'amw-firma', 'registered' ) ) {
		amw_toolbox_register_firma_style();
	}
	wp_enqueue_style( 'amw-firma' );

	// Alignment: only left, center or right are accepted; anything else becomes right.
	$align = in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ? $atts['align'] : 'right';

	// The year is dynamic (site timezone) and, with desde="2020", comes out as a
	// 2020–2026 range. The function already returns the value escaped.
	$anio = amw_toolbox_current_year( $atts['desde'] );

	// Client name sanitised as plain text.
	$cliente = sanitize_text_field( $atts['cliente'] );

	// Heart color: accepted with or without '#'; an invalid hex falls back to the
	// default color.
	$corazon = (string) $atts['color_corazon'];
	if ( '' !== $corazon && '#' !== substr( $corazon, 0, 1 ) ) {
		$corazon = '#' . $corazon;
	}
	$corazon = sanitize_hex_color( $corazon );
	if ( empty( $corazon ) ) {
		$corazon = $args['corazon'];
	}

	// First line: (c) year client. All rights reserved.
	$linea_copyright = sprintf(
		'© %1$s %2$s. %3$s',
		$anio, // Already escaped by amw_toolbox_current_year().
		esc_html( $cliente ),
		esc_html( $args['derechos'] )
	);

	// Badge style: 'clara' and 'oscura' use a fixed background from the CSS;
	// 'personalizada' uses the colors chosen in the panel, injected as CSS
	// variables on the element itself.
	$opciones = amw_toolbox_get_options();
	$estilo   = sanitize_key( $atts['pastilla'] );
	if ( ! in_array( $estilo, array( 'simple', 'clara', 'oscura', 'personalizada' ), true ) ) {
		$estilo = $opciones['firma_pastilla'];
	}
	$badge_clase = 'amw-firma__badge';
	$badge_style = '';
	if ( 'oscura' === $estilo ) {
		$badge_clase .= ' amw-firma__badge--oscura';
	} elseif ( 'personalizada' === $estilo ) {
		$badge_clase .= ' amw-firma__badge--personalizada';
		$vars = array();
		if ( ! empty( $opciones['firma_pastilla_bg'] ) ) {
			$vars[] = '--amw-firma-badge-bg:' . $opciones['firma_pastilla_bg'];
		}
		if ( ! empty( $opciones['firma_pastilla_bg_hover'] ) ) {
			$vars[] = '--amw-firma-badge-bg-hover:' . $opciones['firma_pastilla_bg_hover'];
		}
		if ( ! empty( $vars ) ) {
			$badge_style = ' style="' . esc_attr( implode( ';', $vars ) ) . '"';
		}
	} elseif ( 'simple' === $estilo ) {
		// Simple signature: no badge, just the name (linked when there is a URL).
		$badge_clase = 'amw-firma__link';
	} else {
		$badge_clase .= ' amw-firma__badge--clara';
	}

	// Credit: "Made with (heart) by" + a badge with the logo and the author name.
	// Only printed when an author is set. With a URL the badge is a link;
	// without one it is a plain element.
	$credito = '';
	if ( '' !== trim( (string) $args['autor'] ) ) {
		$pastilla_contenido = amw_toolbox_firma_logo() . '<span class="amw-firma__name">' . esc_html( $args['autor'] ) . '</span>';
		if ( '' !== trim( (string) $args['url'] ) ) {
			$pastilla = sprintf(
				'<a class="%1$s"%2$s href="%3$s" target="_blank" rel="noopener">%4$s</a>',
				esc_attr( $badge_clase ),
				$badge_style,
				esc_url( $args['url'] ),
				$pastilla_contenido
			);
		} else {
			$pastilla = sprintf(
				'<span class="%1$s"%2$s>%3$s</span>',
				esc_attr( $badge_clase ),
				$badge_style,
				$pastilla_contenido
			);
		}
		// Template: the texto attribute wins, then the chosen type, then the
		// default signature from the panel. All the text is escaped first and
		// then {heart} and {creator}, the only fragments with HTML, are swapped in.
		$tipos = amw_toolbox_firma_types( $args );
		if ( '' !== trim( (string) $atts['texto'] ) ) {
			$plantilla = sanitize_text_field( $atts['texto'] );
		} else {
			$slug      = sanitize_key( $atts['tipo'] );
			$plantilla = isset( $tipos[ $slug ] ) ? $tipos[ $slug ] : $tipos[ amw_toolbox_firma_default_type( $tipos ) ];
		}
		$credito = '<span class="amw-firma__credito">' . str_replace(
			array( '{heart}', '{creator}' ),
			array( '<span class="amw-firma__heart" aria-hidden="true">♥</span>', $pastilla ),
			esc_html( $plantilla )
		) . '</span>';
	}

	// Classes: base + an alignment modifier only when it is NOT the default
	// (right), so the default signature comes out as <p class="amw-firma">.
	$clases = 'amw-firma';
	if ( 'right' !== $align ) {
		$clases .= ' amw-firma--' . $align;
	}

	// Color: only write the CSS variable when it differs from the default color
	// (#b33a2b), which the CSS already applies as its fallback value.
	$style = '';
	if ( 0 !== strcasecmp( $corazon, '#b33a2b' ) ) {
		$style = ' style="--amw-firma-heart:' . esc_attr( $corazon ) . '"';
	}

	// The signature is a flexible container: it stays on one line when there is
	// room and wraps into two on its own. That is why there is no <br>.
	return sprintf(
		'<p class="%1$s"%2$s><span class="amw-firma__copy">%3$s</span>%4$s</p>',
		esc_attr( $clases ),
		$style,
		$linea_copyright,
		$credito
	);
}

/**
 * Signature logo. There is none by default: pick an image in the panel (media
 * library) or pass one through the amw_firma_logo filter (a monochrome inline
 * SVG that inherits the text color with fill=currentColor suits both light and
 * dark footers). For example, from the child theme's functions.php:
 *
 *     add_filter( 'amw_firma_logo', function () {
 *         return '<svg class="amw-firma__logo" fill="currentColor" viewBox="...">...</svg>';
 *     } );
 *
 * Ideally the SVG carries class="amw-firma__logo" and fill="currentColor" so it
 * inherits color and size. The value is trusted markup (defined by whoever has
 * access to the code), so it is printed as is.
 *
 * @return string
 */
function amw_toolbox_firma_logo() {
	// Icon chosen in the panel (media library). It is printed as an <img>, so it
	// does not inherit the text color; for an SVG that does, use the filter.
	$logo = '';
	$o    = amw_toolbox_get_options();
	$id   = absint( $o['firma_logo'] );
	if ( $id ) {
		$img = wp_get_attachment_image_src( $id, 'medium' );
		if ( $img && ! empty( $img[0] ) ) {
			// Fixed size: the icon is always drawn at the height of the text (see
			// firma.css). The width and height attributes give the same shape as
			// a safe fallback, so a large file never shows at its natural size,
			// even if a theme rule overrides the stylesheet.
			$size = '';
			if ( ! empty( $img[1] ) && ! empty( $img[2] ) ) {
				$size = ' width="' . max( 1, (int) round( 20 * $img[1] / $img[2] ) ) . '" height="20"';
			}
			// Same box as in firma.css, inline so no theme rule can override it.
			$style = 'height:var(--amw-firma-logo-size,1.2em)!important;max-height:var(--amw-firma-logo-size,1.2em)!important;width:auto!important;max-width:calc(var(--amw-firma-logo-size,1.2em)*4)!important';
			$logo  = '<img class="amw-firma__logo" src="' . esc_url( $img[0] ) . '" alt="" decoding="async"' . $size . ' style="' . esc_attr( $style ) . '">';
		}
	}

	return apply_filters( 'amw_firma_logo', $logo );
}
