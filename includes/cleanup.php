<?php
/**
 * AMW Toolbox — Cleanup: every tweak, each one gated behind its own option.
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
   1. ADMIN AREA — hide selected items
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

// Desactivar la biblioteca de fuentes del core. En webs gestionadas con Divi (u
// otro gestor de fuentes propio) es redundante y confunde: lo que se sube ahi no
// aparece en el constructor. Se bloquea por completo: el editor de sitio, la
// pagina de administracion que WordPress 7.0 anade (Apariencia -> Fuentes) y los
// endpoints REST por donde se suben las fuentes. Las fuentes ya instaladas
// siguen funcionando.
if ( $amw_toolbox_o['disable_font_library'] ) {
	add_filter( 'block_editor_settings_all', 'amw_toolbox_disable_font_library_setting' );
	add_action( 'admin_menu', 'amw_toolbox_remove_font_library_menu', 999 );
	add_action( 'admin_init', 'amw_toolbox_block_font_library_page' );
	add_filter( 'rest_endpoints', 'amw_toolbox_block_font_library_rest' );
}

// Oculta la biblioteca de fuentes en el editor de sitio y en el editor de bloques.
function amw_toolbox_disable_font_library_setting( $settings ) {
	$settings['fontLibraryEnabled'] = false;
	return $settings;
}

// Quita el enlace Apariencia -> Fuentes (WordPress 7.0+).
function amw_toolbox_remove_font_library_menu() {
	remove_submenu_page( 'themes.php', 'font-library.php' );
}

// Bloquea el acceso directo a la pagina de fuentes por URL.
function amw_toolbox_block_font_library_page() {
	if ( isset( $GLOBALS['pagenow'] ) && 'font-library.php' === $GLOBALS['pagenow'] ) {
		wp_safe_redirect( admin_url() );
		exit;
	}
}

// Elimina los endpoints REST de gestion de fuentes (font-families y sus
// font-faces anidadas), que es por donde se suben de verdad. Es la parte que lo
// bloquea del todo, no solo lo oculta.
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
 * @param string  $url  Default redirect URL.
 * @param WP_User $user The current user.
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

// Bloquear la REST API para visitantes no autenticados.
if ( $amw_toolbox_o['disable_anon_rest'] ) {
	add_filter( 'rest_authentication_errors', 'amw_toolbox_block_anon_rest' );
}

/**
 * Devuelve un error 401 en las peticiones REST de visitantes no logueados.
 *
 * Respeta cualquier error de autenticacion previo y deja pasar a los usuarios
 * con sesion. Algunas rutas quedan siempre permitidas para no romper funciones
 * del front: por defecto las de oEmbed (incrustaciones). Esa lista se puede
 * ampliar con el filtro amw_toolbox_rest_anon_allowed_routes, por ejemplo:
 *
 *     add_filter( 'amw_toolbox_rest_anon_allowed_routes', function ( $rutas ) {
 *         $rutas[] = '/contact-form-7/'; // dejar pasar tu plugin de formularios
 *         return $rutas;
 *     } );
 *
 * @param mixed $result Resultado de autenticacion acumulado (null si aun nada).
 * @return mixed
 */
function amw_toolbox_block_anon_rest( $result ) {
	// Si ya hay un error (u otra respuesta) de autenticacion, no lo pisamos.
	if ( ! empty( $result ) ) {
		return $result;
	}
	if ( is_user_logged_in() ) {
		return $result;
	}

	// Ruta REST actual (por query var, con REQUEST_URI como respaldo).
	$route = '';
	if ( isset( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
		$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
	} elseif ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
		$route = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
	}

	// Rutas siempre permitidas (ampliables por filtro).
	$permitidas = apply_filters( 'amw_toolbox_rest_anon_allowed_routes', array( '/oembed/' ) );
	foreach ( (array) $permitidas as $prefijo ) {
		if ( '' !== $prefijo && false !== strpos( $route, $prefijo ) ) {
			return $result;
		}
	}

	return new WP_Error(
		'amw_rest_forbidden',
		__( 'The REST API is restricted to logged-in users on this site.', 'amw-toolbox' ),
		array( 'status' => 401 )
	);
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
}

function amw_toolbox_disable_oembed() {
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	add_filter( 'embed_oembed_discover', '__return_false' );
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
	if ( ! amw_toolbox_is_divi_active() ) {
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
	if ( ! amw_toolbox_is_divi_active() ) {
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
   8. YEAR OF THE SIGNATURE (used by [amw_firma]; there is no separate shortcode)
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
   9. SHORTCODE DE FIRMA  ([amw_firma], credito centralizado del pie de pagina)
   ═══════════════════════════════════════════════════════════════════════════ */

// Registramos el shortcode y dejamos el estilo preparado. El CSS no se encola
// aqui: solo se encolara cuando una pagina pinte de verdad [amw_firma], para no
// cargarlo en todo el sitio.
if ( $amw_toolbox_o['enable_firma_shortcode'] ) {
	add_action( 'init', 'amw_toolbox_register_firma_shortcode', 99 );
	add_action( 'wp_enqueue_scripts', 'amw_toolbox_register_firma_style' );
}

function amw_toolbox_register_firma_shortcode() {
	add_shortcode( 'amw_firma', 'amw_toolbox_firma_shortcode' );
}

// Dejamos la hoja de estilos registrada (que no encolada), lista para encolarla
// bajo demanda desde el propio shortcode.
function amw_toolbox_register_firma_style() {
	wp_register_style(
		'amw-firma',
		AMW_TOOLBOX_URL . 'assets/css/firma.css',
		array(),
		AMW_TOOLBOX_VERSION
	);
}

/**
 * Valores por defecto del credito, centralizados en un unico punto.
 *
 * Se pasan por el filtro amw_firma_args para poder cambiar el autor, la URL, el
 * color del corazon o los textos desde un solo sitio (por ejemplo en el
 * functions.php del tema hijo) sin tocar el plugin.
 *
 * @return array
 */
function amw_toolbox_firma_args() {
	$o = amw_toolbox_get_options();

	// El autor y la URL salen del panel y por defecto estan vacios (sin autor no
	// se pinta la linea de credito). El color cae al rojo por defecto si esta
	// vacio. El filtro amw_firma_args queda por encima para poder sobrescribirlo
	// todo desde codigo.
	$autor   = trim( (string) $o['firma_autor'] );
	$url     = trim( (string) $o['firma_url'] );
	$corazon = ( '' !== trim( (string) $o['firma_corazon'] ) ) ? $o['firma_corazon'] : '#b33a2b';

	$defaults = array(
		'autor'    => $autor,                         // Nombre del enlace (panel).
		'url'      => $url,                           // Destino del enlace (panel).
		'corazon'  => $corazon,                       // Color del corazon (panel).
		'hecho'    => 'Hecho con',                    // Texto antes del corazon.
		'por'      => 'por',                          // Texto entre el corazon y el enlace.
		'derechos' => 'Todos los derechos reservados.', // Cierre de la primera linea.
	);

	return apply_filters( 'amw_firma_args', $defaults );
}

/**
 * Tipos de firma disponibles: cuatro de serie (corazon, web, desarrollo, creado)
 * mas los que el usuario escribe en el panel, una por linea, "slug | texto". El
 * texto admite {heart} (el corazon) y {creator} (la pastilla con el autor). Una
 * linea propia con el mismo slug sustituye a la de serie.
 *
 * @param array $args Valores por defecto (amw_toolbox_firma_args()).
 * @return array slug => plantilla. Nunca vacio.
 */
function amw_toolbox_firma_types( $args ) {
	$tipos = array(
		'corazon'    => trim( $args['hecho'] . ' {heart} ' . $args['por'] . ' {creator}' ),
		'web'        => 'Diseño web por {creator}',
		'desarrollo' => 'Desarrollado por {creator}',
		'creado'     => 'Creado por {creator}',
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
 * Slug del tipo de firma por defecto (el elegido en el panel). Si ya no existe,
 * vuelve a "corazon".
 *
 * @param array $tipos Resultado de amw_toolbox_firma_types().
 * @return string
 */
function amw_toolbox_firma_default_type( $tipos ) {
	$o     = amw_toolbox_get_options();
	$slug  = sanitize_key( $o['firma_estilo'] );
	return isset( $tipos[ $slug ] ) ? $slug : 'corazon';
}

/**
 * Pinta la firma del pie de pagina.
 *
 * Ejemplos de uso:
 *   [amw_firma]
 *   [amw_firma cliente="El Pizzaloriano" align="center"]
 *   [amw_firma color_corazon="#0a7"]
 *   [amw_firma pastilla="simple"]
 *   [amw_firma desde="2020"]
 *   [amw_firma tipo="web"]
 *   [amw_firma texto="Desarrollado por {creator}"]
 *
 * @param array $atts Atributos del shortcode.
 * @return string HTML de la firma.
 */
function amw_toolbox_firma_shortcode( $atts ) {
	$args = amw_toolbox_firma_args();

	$atts = shortcode_atts(
		array(
			'cliente'       => get_bloginfo( 'name' ), // Por defecto, el nombre del sitio.
			'align'         => 'right',                 // right, left o center.
			'color_corazon' => $args['corazon'],
			'pastilla'      => '',                      // simple, clara, oscura o personalizada (por defecto, la del panel).
			'desde'         => '',                      // Anio de inicio: desde="2020" -> 2020–2026.
			'tipo'          => '',                      // Slug de un tipo definido en el panel.
			'texto'         => '',                      // Texto propio, con {heart} y {creator}.
		),
		$atts,
		'amw_firma'
	);

	// Ahora sabemos que la pagina usa la firma: encolamos el CSS (si se registro
	// en wp_enqueue_scripts, WordPress lo imprime en el pie).
	if ( ! wp_style_is( 'amw-firma', 'registered' ) ) {
		amw_toolbox_register_firma_style();
	}
	wp_enqueue_style( 'amw-firma' );

	// Alineacion: solo admitimos left, center o right; cualquier otra cae a right.
	$align = in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ? $atts['align'] : 'right';

	// El anio es dinamico (zona horaria del sitio) y, con desde="2020", sale como
	// rango 2020–2026. La funcion ya devuelve el valor escapado con esc_html.
	$anio = amw_toolbox_current_year( $atts['desde'] );

	// Cliente saneado como texto plano.
	$cliente = sanitize_text_field( $atts['cliente'] );

	// Color del corazon: admitimos con o sin '#', y si no es un hex valido
	// volvemos al color por defecto.
	$corazon = (string) $atts['color_corazon'];
	if ( '' !== $corazon && '#' !== substr( $corazon, 0, 1 ) ) {
		$corazon = '#' . $corazon;
	}
	$corazon = sanitize_hex_color( $corazon );
	if ( empty( $corazon ) ) {
		$corazon = $args['corazon'];
	}

	// Primera linea: (c) anio cliente. Todos los derechos reservados.
	$linea_copyright = sprintf(
		'© %1$s %2$s. %3$s',
		$anio, // Ya escapado por amw_toolbox_current_year().
		esc_html( $cliente ),
		esc_html( $args['derechos'] )
	);

	// Estilo de la pastilla: 'clara' u 'oscura' usan un fondo fijo del CSS;
	// 'personalizada' usa los colores elegidos en el panel, inyectados como
	// variables CSS en el propio elemento.
	$opciones    = amw_toolbox_get_options();
	$estilo      = sanitize_key( $atts['pastilla'] );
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
		// Firma simple: sin pastilla, solo el nombre (con enlace si hay URL).
		$badge_clase = 'amw-firma__link';
	} else {
		$badge_clase .= ' amw-firma__badge--clara';
	}

	// Credito: Hecho con (corazon) por + pastilla con el logo y el nombre del
	// autor. Solo se pinta si hay un autor configurado. Con URL, la pastilla es
	// un enlace; sin URL, es un elemento sin enlace.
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
		// Plantilla: el atributo texto manda, luego el tipo elegido, luego la
		// firma elegida por defecto en el panel. Se escapa todo el texto y despues se sustituyen
		// {heart} y {creator}, que son los unicos fragmentos con HTML.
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

	// Clases: base + modificador de alineacion solo cuando NO es la de por defecto
	// (right), para que la firma por defecto salga como <p class="amw-firma">.
	$clases = 'amw-firma';
	if ( 'right' !== $align ) {
		$clases .= ' amw-firma--' . $align;
	}

	// Color: solo escribimos la variable CSS si difiere del color por defecto
	// (#b33a2b), que el CSS ya aplica con su valor de reserva.
	$style = '';
	if ( 0 !== strcasecmp( $corazon, '#b33a2b' ) ) {
		$style = ' style="--amw-firma-heart:' . esc_attr( $corazon ) . '"';
	}

	// La firma es un contenedor flexible: con sitio va en una linea y, si no cabe,
	// se parte sola en dos. Por eso no hay <br>.
	return sprintf(
		'<p class="%1$s"%2$s><span class="amw-firma__copy">%3$s</span>%4$s</p>',
		esc_attr( $clases ),
		$style,
		$linea_copyright,
		$credito
	);
}

/**
 * Logo de la firma. Por defecto no hay ninguno: se elige una imagen en el panel
 * (biblioteca de medios) o se pasa por el filtro
 * amw_firma_logo para poner un logo propio (un SVG inline monocromo que herede
 * el color del texto con fill=currentColor encaja en footers claros y oscuros).
 * Por ejemplo, desde el functions.php del tema hijo:
 *
 *     add_filter( 'amw_firma_logo', function () {
 *         return '<svg class="amw-firma__logo" fill="currentColor" viewBox="...">...</svg>';
 *     } );
 *
 * Idealmente el SVG lleva class="amw-firma__logo" y fill="currentColor" para que
 * herede el color y el tamano. El valor es markup de confianza (lo define quien
 * tiene acceso al codigo), por eso se imprime tal cual.
 *
 * @return string
 */
function amw_toolbox_firma_logo() {
	// Icono elegido en el panel (biblioteca de medios). Se pinta como <img>, asi que
	// no hereda el color del texto; para un SVG que lo herede, usa el filtro.
	$logo = '';
	$o    = amw_toolbox_get_options();
	$id   = absint( $o['firma_logo'] );
	if ( $id ) {
		$url = wp_get_attachment_image_url( $id, 'medium' );
		if ( $url ) {
			$logo = '<img class="amw-firma__logo" src="' . esc_url( $url ) . '" alt="" decoding="async">';
		}
	}

	return apply_filters( 'amw_firma_logo', $logo );
}
