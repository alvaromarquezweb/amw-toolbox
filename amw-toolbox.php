<?php
/**
 * Plugin Name: AMW Toolbox
 * Plugin URI:  https://alvaromarquezweb.com
 * Description: Cleanup and hardening toolbox for WordPress: hides the WP fingerprint, disables comments, trims the &lt;head&gt;, adds light login protections, tunes performance and offers a footer signature shortcode. Everything is toggleable from AMW &rarr; AMW Toolbox.
 * Version:     1.0.0
 * Update URI:  https://github.com/alvaromarquezweb/amw-toolbox
 * Author:      Álvaro Márquez Díaz
 * Author URI:  https://alvaromarquezweb.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: amw-toolbox
 * Domain Path: /languages
 * Requires Plugins: amw-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


// ── CONSTANTS ───────────────────────────────────────────────────────
// Single source of truth: read the version from the plugin header above, so the
// constant can never drift from it. To release, bump ONLY the header line.
define( 'AMW_TOOLBOX_VERSION',  get_file_data( __FILE__, [ 'Version' => 'Version' ] )['Version'] ?: '0.0.0' );
define( 'AMW_TOOLBOX_DIR',      plugin_dir_path( __FILE__ ) );
define( 'AMW_TOOLBOX_URL',      plugin_dir_url( __FILE__ ) );
define( 'AMW_TOOLBOX_BASENAME', plugin_basename( __FILE__ ) );


// ── TEXT DOMAIN ─────────────────────────────────────────────────────
add_action( 'init', 'amw_toolbox_load_textdomain' );

function amw_toolbox_load_textdomain() {
	load_plugin_textdomain(
		'amw-toolbox',
		false,
		dirname( AMW_TOOLBOX_BASENAME ) . '/languages'
	);
}


// ── AMW CORE GUARD ──────────────────────────────────────────────────
// The plugin does not run without AMW Core. WordPress 6.5+ already blocks the
// activation through the "Requires Plugins" header; this guard covers older
// versions and a Core removed by FTP. Everything below runs on plugins_loaded,
// once every plugin file (the Core included) has been loaded.
register_activation_hook( __FILE__, 'amw_toolbox_activate' );
add_action( 'plugins_loaded', 'amw_toolbox_boot' );

/**
 * Whether AMW Core is running at the minimum version this plugin needs.
 *
 * @return bool
 */
function amw_toolbox_has_core() {
	return function_exists( 'amw_core_is_active' ) && amw_core_is_active( '1.0.0' );
}

/**
 * Message shown when AMW Core is missing.
 *
 * @return string
 */
function amw_toolbox_missing_core_message() {
	/* translators: %s: minimum AMW Core version */
	return sprintf( __( 'AMW Toolbox needs AMW Core %s or later, installed and active.', 'amw-toolbox' ), '1.0.0' );
}

/**
 * Refuse to activate without AMW Core.
 */
function amw_toolbox_activate() {
	if ( ! amw_toolbox_has_core() ) {
		wp_die( esc_html( amw_toolbox_missing_core_message() ), '', array( 'back_link' => true ) );
	}
}

/**
 * Load the modules, or explain what is missing.
 */
function amw_toolbox_boot() {
	if ( ! amw_toolbox_has_core() ) {
		add_action( 'admin_notices', 'amw_toolbox_missing_core_notice' );
		return;
	}

	// ── MODULES ─────────────────────────────────────────────────────
	require_once AMW_TOOLBOX_DIR . 'includes/options.php'; // Defaults, storage, sanitising.
	require_once AMW_TOOLBOX_DIR . 'includes/cleanup.php'; // The tweaks, each gated by its option.

	if ( is_admin() ) {
		require_once AMW_TOOLBOX_DIR . 'includes/settings-page.php'; // AMW > AMW Toolbox.
	}
}

/**
 * Admin notice shown while AMW Core is missing.
 */
function amw_toolbox_missing_core_notice() {
	if ( current_user_can( 'activate_plugins' ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html( amw_toolbox_missing_core_message() ) . '</p></div>';
	}
}
