<?php
/**
 * AMW Toolbox — Settings page (Settings → AMW Toolbox).
 * Native wp-admin form controls, brand header, and the tab show/hide.
 * All hook callbacks are named functions (amw_toolbox_*).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'amw_toolbox_register_settings_page' );
add_action( 'admin_init', 'amw_toolbox_register_setting' );
add_action( 'admin_enqueue_scripts', 'amw_toolbox_enqueue_assets' );
add_action( 'admin_menu', 'amw_toolbox_snapshot_admin_menu', 9998 );
add_action( 'wp_before_admin_bar_render', 'amw_toolbox_snapshot_admin_bar', 0 );
add_action( 'wp_ajax_amw_toolbox_purge_revisions', 'amw_toolbox_ajax_purge_revisions' );
add_filter( 'plugin_action_links_' . AMW_TOOLBOX_BASENAME, 'amw_toolbox_settings_link' );
add_action( 'admin_post_amw_toolbox_export', 'amw_toolbox_handle_export' );
add_action( 'admin_post_amw_toolbox_import', 'amw_toolbox_handle_import' );
add_action( 'admin_post_amw_toolbox_reset', 'amw_toolbox_handle_reset' );
add_action( 'admin_post_amw_toolbox_purge_transients', 'amw_toolbox_handle_purge_transients' );
add_action( 'admin_notices', 'amw_toolbox_tools_notices' );

/**
 * Add a "Settings" link to the plugin's row on the Plugins screen.
 */
function amw_toolbox_settings_link( $links ) {
	$url  = admin_url( 'options-general.php?page=amw-toolbox' );
	$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'amw-toolbox' ) . '</a>';
	array_unshift( $links, $link );
	return $links;
}

/**
 * Export the current settings as a downloadable JSON file.
 */
function amw_toolbox_handle_export() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'amw-toolbox' ) );
	}
	check_admin_referer( 'amw_toolbox_export' );

	$options = get_option( AMW_TOOLBOX_OPTION, array() );
	$payload = array(
		'plugin'   => 'amw-toolbox',
		'version'  => AMW_TOOLBOX_VERSION,
		'exported' => gmdate( 'c' ),
		'options'  => is_array( $options ) ? $options : array(),
	);
	// The signature icon is a media-library ID that only means something on this site.
	unset( $payload['options']['firma_logo'] );

	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="amw-toolbox-settings-' . gmdate( 'Ymd-His' ) . '.json"' );
	echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}

/**
 * Import settings from an uploaded JSON file. Values run through the normal
 * sanitiser, so only known keys and valid values are ever stored.
 */
function amw_toolbox_handle_import() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'amw-toolbox' ) );
	}
	check_admin_referer( 'amw_toolbox_import' );

	$redirect = admin_url( 'options-general.php?page=amw-toolbox' );

	if ( empty( $_FILES['amw_import_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['amw_import_file']['tmp_name'] ) ) {
		wp_safe_redirect( add_query_arg( 'amw_notice', 'import_error', $redirect ) );
		exit;
	}

	// La configuracion es un JSON minusculo; rechazamos cualquier archivo grande.
	if ( (int) $_FILES['amw_import_file']['size'] > 512 * 1024 ) {
		wp_safe_redirect( add_query_arg( 'amw_notice', 'import_error', $redirect ) );
		exit;
	}

	$raw  = file_get_contents( $_FILES['amw_import_file']['tmp_name'] ); // phpcs:ignore
	$data = json_decode( (string) $raw, true );

	// Accept either the wrapped export format or a bare options array.
	$options = null;
	if ( is_array( $data ) && isset( $data['options'] ) && is_array( $data['options'] ) ) {
		$options = $data['options'];
	} elseif ( is_array( $data ) ) {
		$options = $data;
	}

	if ( null === $options ) {
		wp_safe_redirect( add_query_arg( 'amw_notice', 'import_error', $redirect ) );
		exit;
	}

	// Keep this site's signature icon: an ID from another site would point to a different image.
	$current = get_option( AMW_TOOLBOX_OPTION, array() );
	$options['firma_logo'] = ( is_array( $current ) && isset( $current['firma_logo'] ) ) ? $current['firma_logo'] : 0;

	update_option( AMW_TOOLBOX_OPTION, amw_toolbox_sanitize( $options ) );
	wp_safe_redirect( add_query_arg( 'amw_notice', 'imported', $redirect ) );
	exit;
}

/**
 * Reset every option back to its default (everything off).
 */
function amw_toolbox_handle_reset() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'amw-toolbox' ) );
	}
	check_admin_referer( 'amw_toolbox_reset' );

	delete_option( AMW_TOOLBOX_OPTION );
	wp_safe_redirect( add_query_arg( 'amw_notice', 'reset', admin_url( 'options-general.php?page=amw-toolbox' ) ) );
	exit;
}

/**
 * Delete expired transients from the options table and report how many were removed.
 */
function amw_toolbox_handle_purge_transients() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'amw-toolbox' ) );
	}
	check_admin_referer( 'amw_toolbox_purge_transients' );

	$deleted = amw_toolbox_delete_expired_transients();

	$url = add_query_arg(
		array(
			'amw_notice' => 'transients',
			'amw_count'  => $deleted,
		),
		admin_url( 'options-general.php?page=amw-toolbox' )
	);
	wp_safe_redirect( $url );
	exit;
}

/**
 * Delete every expired transient (value + timeout pair). Returns the count.
 */
function amw_toolbox_delete_expired_transients() {
	global $wpdb;

	$now     = time();
	$timeout = $wpdb->esc_like( '_transient_timeout_' ) . '%';

	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
			$timeout,
			$now
		)
	);

	$deleted = 0;
	foreach ( $names as $timeout_name ) {
		$transient = substr( $timeout_name, strlen( '_transient_timeout_' ) );
		delete_transient( $transient );
		$deleted++;
	}

	return $deleted;
}

/**
 * Count the expired transients currently stored (for the panel button).
 */
function amw_toolbox_count_expired_transients() {
	global $wpdb;

	$now     = time();
	$timeout = $wpdb->esc_like( '_transient_timeout_' ) . '%';

	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
			$timeout,
			$now
		)
	);
}

/**
 * Show a notice after an import or reset action.
 */
function amw_toolbox_tools_notices() {
	if ( ! isset( $_GET['page'], $_GET['amw_notice'] ) || 'amw-toolbox' !== $_GET['page'] ) {
		return;
	}
	$notice = sanitize_key( wp_unslash( $_GET['amw_notice'] ) );

	if ( 'transients' === $notice ) {
		$n = isset( $_GET['amw_count'] ) ? absint( $_GET['amw_count'] ) : 0;
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html( sprintf( __( 'Deleted %d expired transients.', 'amw-toolbox' ), $n ) )
		);
		return;
	}

	$map    = array(
		'imported'     => array( 'success', __( 'Settings imported.', 'amw-toolbox' ) ),
		'reset'        => array( 'success', __( 'Settings reset to defaults.', 'amw-toolbox' ) ),
		'import_error' => array( 'error', __( 'Could not import: the file is not a valid AMW Toolbox export.', 'amw-toolbox' ) ),
	);
	if ( ! isset( $map[ $notice ] ) ) {
		return;
	}
	printf(
		'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
		esc_attr( $map[ $notice ][0] ),
		esc_html( $map[ $notice ][1] )
	);
}


/**
 * Register the settings page under the Settings menu.
 */
function amw_toolbox_register_settings_page() {
	add_options_page(
		__( 'AMW Toolbox', 'amw-toolbox' ),
		__( 'AMW Toolbox', 'amw-toolbox' ),
		'manage_options',
		'amw-toolbox',
		'amw_toolbox_render_settings'
	);
}

/**
 * Register the single option array + its sanitiser.
 */
function amw_toolbox_register_setting() {
	register_setting(
		'amw_toolbox_group',
		AMW_TOOLBOX_OPTION,
		array( 'sanitize_callback' => 'amw_toolbox_sanitize' )
	);
}

/**
 * Load the panel's CSS/JS only on our own screen.
 */
function amw_toolbox_enqueue_assets( $hook ) {
	if ( 'settings_page_amw-toolbox' !== $hook ) {
		return;
	}

	wp_enqueue_style(
		'amw-toolbox-admin',
		AMW_TOOLBOX_URL . 'assets/css/admin.css',
		array(),
		filemtime( AMW_TOOLBOX_DIR . 'assets/css/admin.css' )
	);

	// Selector de color nativo de WordPress para el campo del color del corazon.
	wp_enqueue_style( 'wp-color-picker' );

	// Biblioteca de medios para elegir el icono de la firma.
	wp_enqueue_media();

	wp_enqueue_script(
		'amw-toolbox-admin',
		AMW_TOOLBOX_URL . 'assets/js/admin.js',
		array( 'wp-color-picker' ),
		filemtime( AMW_TOOLBOX_DIR . 'assets/js/admin.js' ),
		true
	);

	// Inicializamos el color picker en los campos marcados con .amw-color-field.
	wp_add_inline_script( 'amw-toolbox-admin', 'jQuery(function($){$(".amw-color-field").wpColorPicker();});' );

	wp_localize_script( 'amw-toolbox-admin', 'amwToolbox', array(
		'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
		'purgeNonce' => wp_create_nonce( 'amw_toolbox_purge' ),
		'i18n'       => array(
			'deleting'     => __( 'Deleting…', 'amw-toolbox' ),
			'mediaTitle'   => __( 'Choose the signature icon', 'amw-toolbox' ),
			'mediaButton'  => __( 'Use this icon', 'amw-toolbox' ),
			'confirmLabel' => __( 'Delete revisions', 'amw-toolbox' ),
			'deletedTpl'   => __( 'Deleted %d revisions', 'amw-toolbox' ),
			'error'        => __( 'Something went wrong. Please try again.', 'amw-toolbox' ),
		),
	) );
}

/**
 * Snapshot the full admin menu on our own screen, before the removals (priority
 * 9999) run, so the settings checklist can list hidden items and re-enable them.
 */
function amw_toolbox_snapshot_admin_menu() {
	if ( isset( $_GET['page'] ) && 'amw-toolbox' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
		amw_toolbox_menu_snapshot( isset( $GLOBALS['menu'] ) ? $GLOBALS['menu'] : array() );
	}
}

/**
 * Store / retrieve the pre-removal menu snapshot.
 */
function amw_toolbox_menu_snapshot( $set = null ) {
	static $snapshot = array();

	if ( null !== $set ) {
		$snapshot = $set;
	}

	return $snapshot;
}

/**
 * Snapshot the live admin bar on our own screen (the bar is built on every admin
 * page, so it is available here), before our removals run. Captures the top-level
 * bar items so the settings list reflects what this site actually has.
 */
function amw_toolbox_snapshot_admin_bar() {
	if ( ! isset( $_GET['page'] ) || 'amw-toolbox' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
		return;
	}
	global $wp_admin_bar;
	if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'get_nodes' ) ) {
		return;
	}

	$nodes = $wp_admin_bar->get_nodes();
	if ( empty( $nodes ) ) {
		return;
	}

	$top = array();
	foreach ( $nodes as $id => $node ) {
		if ( empty( $id ) || ! empty( $node->group ) ) {
			continue; // skip group containers
		}
		$parent = isset( $node->parent ) ? (string) $node->parent : '';
		// Keep only top-bar items (direct, or in the left/right top groups).
		if ( '' !== $parent && 'top' !== $parent && 'top-secondary' !== $parent ) {
			continue;
		}
		$title       = isset( $node->title ) ? trim( wp_strip_all_tags( (string) $node->title ) ) : '';
		$top[ $id ] = ( '' !== $title ) ? $title : $id;
	}

	amw_toolbox_adminbar_snapshot( $top );
}

/**
 * Store / retrieve the pre-removal admin bar snapshot.
 */
function amw_toolbox_adminbar_snapshot( $set = null ) {
	static $snapshot = array();

	if ( null !== $set ) {
		$snapshot = $set;
	}

	return $snapshot;
}

/**
 * Admin bar items to offer in the settings list (id => label). Uses the live
 * snapshot, with curated labels for known core nodes; falls back to the known
 * list before the bar has been captured.
 */
function amw_toolbox_adminbar_nodes() {
	$snapshot = amw_toolbox_adminbar_snapshot();
	$known    = amw_toolbox_adminbar_known();

	if ( empty( $snapshot ) ) {
		return $known;
	}

	$items = array();
	foreach ( $snapshot as $id => $title ) {
		$items[ $id ] = isset( $known[ $id ] ) ? $known[ $id ] : $title;
	}

	return $items;
}

/**
 * AJAX: purge every stored post revision. Manual, admin-only, nonce-protected.
 */
function amw_toolbox_ajax_purge_revisions() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}

	check_ajax_referer( 'amw_toolbox_purge', 'nonce' );

	global $wpdb;
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision'" );

	$deleted = 0;
	foreach ( $ids as $id ) {
		if ( wp_delete_post_revision( (int) $id ) ) {
			$deleted++;
		}
	}

	wp_send_json_success( array( 'deleted' => $deleted ) );
}

/**
 * Count the post revisions currently stored in the database.
 */
function amw_toolbox_count_revisions() {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
}

/**
 * Top-level admin menu items to offer in the settings list (slug => label).
 * Uses the pre-removal snapshot so hidden items still appear and can be re-enabled.
 */
function amw_toolbox_get_admin_menus() {
	$menu = amw_toolbox_menu_snapshot();

	if ( empty( $menu ) && isset( $GLOBALS['menu'] ) ) {
		$menu = $GLOBALS['menu'];
	}

	$items = array();

	if ( empty( $menu ) || ! is_array( $menu ) ) {
		return $items;
	}

	foreach ( $menu as $entry ) {
		if ( empty( $entry[2] ) ) {
			continue;
		}

		$slug = $entry[2];

		// Skip separators and the Settings menu (it holds this panel).
		if ( 0 === strpos( $slug, 'separator' ) || 'options-general.php' === $slug ) {
			continue;
		}

		// Skip items the current user cannot access: WordPress does not render
		// those, so they should not appear here either (avoids "ghost" entries
		// like Links or the Site Editor that are registered but not shown).
		if ( isset( $entry[1] ) && '' !== $entry[1] && ! current_user_can( $entry[1] ) ) {
			continue;
		}

		// Drop count bubbles (e.g. pending comments/updates) from the label.
		$label = isset( $entry[0] ) ? preg_replace( '/<span[^>]*>.*?<\/span>/', '', $entry[0] ) : '';
		$label = trim( wp_strip_all_tags( $label ) );

		$items[ $slug ] = ( '' !== $label ) ? $label : $slug;
	}

	return $items;
}

/**
 * Registered image sizes to offer in the settings list (name => "name (WxH)").
 */
function amw_toolbox_get_image_sizes() {
	$items = array();

	if ( function_exists( 'wp_get_registered_image_subsizes' ) ) {
		foreach ( wp_get_registered_image_subsizes() as $name => $data ) {
			$w = isset( $data['width'] ) ? (int) $data['width'] : 0;
			$h = isset( $data['height'] ) ? (int) $data['height'] : 0;
			$items[ $name ] = sprintf( '%s (%d×%d)', $name, $w, $h );
		}
	} else {
		foreach ( get_intermediate_image_sizes() as $name ) {
			$items[ $name ] = $name;
		}
	}

	return $items;
}

/**
 * A small "?" button that reveals an explanation (a tooltip), so the panel does
 * not need a paragraph under every option. The text stays in the page, so
 * screen readers read it (aria-describedby) and the search box can match it.
 * Texts that warn about a risk get a warning colour so they are not missed.
 *
 * @param string $text Explanation. Plain text.
 * @param string $id   Element id of the tooltip (to reference it from the control).
 */
function amw_toolbox_help( $text, $id = '', $type = 'help' ) {
	static $n = 0;
	if ( '' === $id ) {
		$n++;
		$id = 'amw-tip-' . $n;
	}
	if ( 'overlap' === $type ) {
		$class = 'amw-help amw-help--overlap';
		$icon  = 'dashicons-warning';
		$label = __( 'Overlaps with another plugin', 'amw-toolbox' );
	} else {
		$warn  = (bool) preg_match( '/WARNING|can break|cannot be undone|irreversible/i', $text );
		$class = 'amw-help' . ( $warn ? ' amw-help--warn' : '' );
		$icon  = 'dashicons-editor-help';
		$label = $warn ? __( 'Important information', 'amw-toolbox' ) : __( 'More information', 'amw-toolbox' );
	}
	?>
	<span class="amw-help-wrap"><button type="button" class="<?php echo esc_attr( $class ); ?>" aria-expanded="false" aria-label="<?php echo esc_attr( $label ); ?>"><span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span></button><span class="amw-tip" role="tooltip" id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $text ); ?></span></span>
	<?php
}

function amw_toolbox_bool_row( $options, $key, $th_label, $checkbox_label, $description = '', $note = '', $extra_class = '' ) {
	$name    = AMW_TOOLBOX_OPTION . '[' . $key . ']';
	$desc_id = 'amw-desc-' . $key;
	$ids     = array();
	if ( $description ) {
		$ids[] = $desc_id;
	}
	if ( $note ) {
		$ids[] = $desc_id . '-note';
	}
	?>
	<tr class="amw-row-bool<?php echo $extra_class ? ' ' . esc_attr( $extra_class ) : ''; ?>">
		<th scope="row"><?php echo esc_html( $th_label ); ?></th>
		<td>
			<div class="amw-opt">
				<label>
					<input type="checkbox" class="amw-toggle" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( ! empty( $options[ $key ] ) ); ?><?php echo $ids ? ' aria-describedby="' . esc_attr( implode( ' ', $ids ) ) . '"' : ''; ?>>
					<span class="amw-row-label"><?php echo esc_html( $checkbox_label ); ?></span>
				</label>
				<span class="amw-icons">
					<span class="amw-slot"><?php
					if ( $note ) {
						amw_toolbox_help( $note, $desc_id . '-note', 'overlap' );
					}
					?></span>
					<span class="amw-slot"><?php
					if ( $description ) {
						amw_toolbox_help( $description, $desc_id );
					}
					?></span>
				</span>
			</div>
		</td>
	</tr>
	<?php
}

/**
 * A subheading row inside a form-table, to group related options. The search
 * box hides it when none of the rows under it match.
 */
function amw_toolbox_group_row( $title ) {
	?>
	<tr class="amw-group-row">
		<th colspan="2"><h3><?php echo esc_html( $title ); ?></h3></th>
	</tr>
	<?php
}

/**
 * A heading + form-table section holding a fieldset of "hide this item"
 * checkboxes ($items is value => label; a checked box means the item is hidden).
 */
function amw_toolbox_hide_section( $heading, $intro, $group, $items, $hidden, $th_label = '' ) {
	$name = AMW_TOOLBOX_OPTION . '[' . $group . '][]';

	if ( '' === $th_label ) {
		$th_label = __( 'Hide', 'amw-toolbox' );
	}
	?>
	<h2><?php echo esc_html( $heading ); ?></h2>
	<?php if ( $intro ) : ?>
		<p class="description amw-intro"><?php echo esc_html( $intro ); ?></p>
	<?php endif; ?>
	<table class="form-table" role="presentation">
		<tr class="amw-row-list">
			<th scope="row"><?php echo esc_html( $th_label ); ?></th>
			<td>
				<fieldset class="amw-checklist">
					<legend class="screen-reader-text"><?php echo esc_html( $heading . ': ' . $th_label ); ?></legend>
					<?php foreach ( $items as $value => $label ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( is_array( $hidden ) && in_array( $value, $hidden, true ) ); ?>>
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
	</table>
	<?php
}

/**
 * Render the settings page.
 */
function amw_toolbox_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$o = amw_toolbox_get_options();

	$rev_count = amw_toolbox_count_revisions();

	$woo_active       = class_exists( 'WooCommerce' );
	$divi_active      = amw_toolbox_is_divi_active();
	$yoast_active     = amw_toolbox_is_yoast_active();
	$yoast_note       = $yoast_active ? __( 'Yoast SEO can also do this in SEO -> Advanced -> Crawl optimization. If you use Yoast, manage it there and leave this off so it stays in one place.', 'amw-toolbox' ) : '';
	$shield_active    = amw_toolbox_is_shield_active();
	$shield_note      = $shield_active ? __( 'Shield Security can also do this. If you use Shield, manage it there and leave this off so it stays in one place.', 'amw-toolbox' ) : '';
	$wordfence_active = amw_toolbox_is_wordfence_active();
	$wordfence_note   = $wordfence_active ? __( 'Wordfence can also do this (in its options). If you use Wordfence, manage it there and leave this off so it stays in one place.', 'amw-toolbox' ) : '';

	// Varios plugins pueden cubrir la misma opcion; se unen las notas no vacias.
	$note_wp_version = implode( ' ', array_filter( array( $yoast_note, $wordfence_note ) ) );
	$note_user_enum  = implode( ' ', array_filter( array( $shield_note, $wordfence_note ) ) );
	$note_app_pw     = implode( ' ', array_filter( array( $shield_note, $wordfence_note ) ) );
	?>
	<div class="wrap amw-settings">

		<div class="amw-admin-header">
			<a class="amw-brand-chip" href="https://alvaromarquezweb.com" target="_blank" rel="noopener noreferrer" aria-label="alvaromarquezweb.com">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 156 198" style="height:34px; width:auto; display:block;" aria-hidden="true" focusable="false"><path d="M90,0h-24L0,129.119995v68.880005l18-18v-24l24,24,27.120003-27.119995v45.119995l44.879997-44.880005,42,44.880005v-68.880005L90,0ZM78,24l27.120003,72s-8.872002,3.120003-26.879997,3.120003-27.120003-3.120003-27.120003-3.120003l26.879997-72ZM138,156l-24-26.880005-27.120003,26.880005v-44.880005l-44.880001,44.880005-24-24,30-30s11.916,3.120003,30.000004,3.120003,30-3.120003,30-3.120003l30,30v24Z" style="fill:#f7f7f7;fill-rule:evenodd"/></svg>
			</a>
			<div class="amw-brand-meta">
				<h1>
					<?php esc_html_e( 'AMW Toolbox', 'amw-toolbox' ); ?>
					<span class="amw-ver">v<?php echo esc_html( AMW_TOOLBOX_VERSION ); ?></span>
				</h1>
				<p>
					<a href="https://alvaromarquezweb.com" target="_blank" rel="noopener noreferrer">alvaromarquezweb.com</a>
					<span class="amw-dot"> &middot; </span>
					<a href="https://buymeacoffee.com/alvaromarquezweb" target="_blank" rel="noopener noreferrer">&#9749; <?php esc_html_e( 'Buy me a coffee', 'amw-toolbox' ); ?></a>
				</p>
			</div>
		</div>

		<div class="amw-bar">
		<div class="amw-search">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<input type="search" id="amw-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search options, for example xml', 'amw-toolbox' ); ?>" aria-label="<?php esc_attr_e( 'Search options', 'amw-toolbox' ); ?>" autocomplete="off">
		</div>
		<p class="amw-status">
			<strong><?php printf( esc_html__( 'Active optimizations: %d', 'amw-toolbox' ), (int) amw_toolbox_active_count() ); ?></strong>
			<?php
			// Lista solo de lo que se detecta; si no hay nada, no mostramos la linea.
			$amw_detected = array();
			if ( $divi_active )   { $amw_detected[] = 'Divi'; }
			if ( $woo_active )    { $amw_detected[] = 'WooCommerce'; }
			if ( $yoast_active )  { $amw_detected[] = 'Yoast SEO'; }
			if ( $shield_active ) { $amw_detected[] = 'Shield Security'; }
			if ( $wordfence_active ) { $amw_detected[] = 'Wordfence'; }
			if ( $amw_detected ) :
				?>
				<span class="amw-detected"><?php esc_html_e( 'Detected:', 'amw-toolbox' ); ?> <?php echo esc_html( implode( ', ', $amw_detected ) ); ?></span>
			<?php endif; ?>
		</p>

		</div>

		<div class="amw-layout">
		<nav class="nav-tab-wrapper amw-tabs" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Settings sections', 'amw-toolbox' ); ?>">
			<a href="#" class="nav-tab nav-tab-active" data-amw-tab="admin"       id="amw-tab-admin"       role="tab" aria-controls="amw-panel-admin"       aria-selected="true"  tabindex="0"><?php esc_html_e( 'Admin Area', 'amw-toolbox' ); ?></a>
			<a href="#" class="nav-tab"                data-amw-tab="head"        id="amw-tab-head"        role="tab" aria-controls="amw-panel-head"        aria-selected="false" tabindex="-1"><?php esc_html_e( 'Head', 'amw-toolbox' ); ?></a>
			<a href="#" class="nav-tab"                data-amw-tab="security"    id="amw-tab-security"    role="tab" aria-controls="amw-panel-security"    aria-selected="false" tabindex="-1"><?php esc_html_e( 'Security', 'amw-toolbox' ); ?></a>
			<a href="#" class="nav-tab"                data-amw-tab="performance" id="amw-tab-performance" role="tab" aria-controls="amw-panel-performance" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Performance', 'amw-toolbox' ); ?></a>
			<a href="#" class="nav-tab"                data-amw-tab="utilities"   id="amw-tab-utilities"   role="tab" aria-controls="amw-panel-utilities"   aria-selected="false" tabindex="-1"><?php esc_html_e( 'Utilities', 'amw-toolbox' ); ?></a>
			<?php if ( $divi_active ) : ?>
			<a href="#" class="nav-tab"                data-amw-tab="divi"        id="amw-tab-divi"        role="tab" aria-controls="amw-panel-divi"        aria-selected="false" tabindex="-1"><?php esc_html_e( 'Divi', 'amw-toolbox' ); ?></a>
			<?php endif; ?>
			<?php if ( $woo_active ) : ?>
			<a href="#" class="nav-tab"                data-amw-tab="woocommerce" id="amw-tab-woocommerce" role="tab" aria-controls="amw-panel-woocommerce" aria-selected="false" tabindex="-1"><?php esc_html_e( 'WooCommerce', 'amw-toolbox' ); ?></a>
			<?php endif; ?>
			<a href="#" class="nav-tab"                data-amw-tab="tools"       id="amw-tab-tools"       role="tab" aria-controls="amw-panel-tools" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Maintenance', 'amw-toolbox' ); ?></a>
		</nav>

		<div class="amw-content">

		<p id="amw-search-empty" class="amw-hide" role="status"><?php esc_html_e( 'No options match your search.', 'amw-toolbox' ); ?></p>

		<form method="post" action="options.php">
			<?php settings_fields( 'amw_toolbox_group' ); ?>

			<div class="amw-tab-panel amw-active" data-amw-panel="admin" id="amw-panel-admin" role="tabpanel" aria-labelledby="amw-tab-admin" tabindex="0">
				<?php
				amw_toolbox_hide_section(
					__( 'Admin menu items', 'amw-toolbox' ),
					__( 'Check the top-level menus you want to hide from the sidebar. This list reflects the menus present on this site. Settings stays visible so you can always reach this panel.', 'amw-toolbox' ),
					'hidden_menus',
					amw_toolbox_get_admin_menus(),
					$o['hidden_menus']
				);

				amw_toolbox_hide_section(
					__( 'Admin bar', 'amw-toolbox' ),
					__( 'Check the top bar items you want to hide. This list reflects the admin bar on this site.', 'amw-toolbox' ),
					'hidden_adminbar',
					amw_toolbox_adminbar_nodes(),
					$o['hidden_adminbar']
				);
				?>

				<h2><?php esc_html_e( 'Comments', 'amw-toolbox' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					amw_toolbox_bool_row( $o, 'disable_comments', __( 'Comments', 'amw-toolbox' ), __( 'Disable comments completely', 'amw-toolbox' ), __( 'Removes comment support, its menu, and closes comments on the front end.', 'amw-toolbox' ) );
					?>
				</table>

				<h2><?php esc_html_e( 'Admin experience', 'amw-toolbox' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					amw_toolbox_bool_row( $o, 'hide_admin_bar_front', __( 'Front admin bar', 'amw-toolbox' ), __( 'Hide the admin bar on the front end', 'amw-toolbox' ), __( 'Hides the top toolbar on the site for everyone except administrators.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'hide_welcome_panel', __( 'Welcome panel', 'amw-toolbox' ), __( 'Hide the dashboard welcome panel', 'amw-toolbox' ), __( 'Removes the "Welcome to WordPress" box from the dashboard.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'hide_notices_for_clients', __( 'Admin notices', 'amw-toolbox' ), __( 'Hide admin notices for non-administrators', 'amw-toolbox' ), __( 'A cleaner admin for clients: users who cannot manage options stop seeing plugin and theme notices.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_block_widgets', __( 'Block widgets', 'amw-toolbox' ), __( 'Disable the block-based widgets screen', 'amw-toolbox' ), __( 'Restores the classic widgets screen instead of the block editor.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_font_library', __( 'Font library', 'amw-toolbox' ), __( 'Hide the WordPress font library', 'amw-toolbox' ), __( 'Disables the core font manager (the site editor, the Appearance -> Fonts page added in WordPress 7.0, and its REST endpoints). Fonts already installed keep working. Useful on Divi sites, where fonts uploaded here do not appear in the builder anyway; manage fonts in Divi instead.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'hide_default_theme_notice', __( 'Default theme check', 'amw-toolbox' ), __( 'Hide the "default theme available" Site Health check', 'amw-toolbox' ), __( 'Removes the Site Health recommendation to keep a default (Twenty*) theme installed as a fallback.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_admin_email_check', __( 'Admin email check', 'amw-toolbox' ), __( 'Disable the periodic admin email verification', 'amw-toolbox' ), __( 'Stops the "Is this admin email still correct?" screen that WordPress shows every few months.', 'amw-toolbox' ) );
					?>
				</table>
			</div>

			<div class="amw-tab-panel" data-amw-panel="head" id="amw-panel-head" role="tabpanel" aria-labelledby="amw-tab-head" tabindex="0">
				<h2><?php esc_html_e( 'Head', 'amw-toolbox' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					amw_toolbox_bool_row( $o, 'remove_powered_by', __( 'X-Powered-By', 'amw-toolbox' ), __( 'Remove the X-Powered-By header', 'amw-toolbox' ), __( 'Hides the PHP fingerprint sent in the response headers.', 'amw-toolbox' ), $yoast_note );
					amw_toolbox_bool_row( $o, 'clean_head_tags', __( '<head> cleanup', 'amw-toolbox' ), __( 'Clean up the <head>', 'amw-toolbox' ), __( 'Removes RSD, WLW, shortlinks and feed links.', 'amw-toolbox' ), $yoast_note );
					amw_toolbox_bool_row( $o, 'disable_feeds', __( 'RSS feeds', 'amw-toolbox' ), __( 'Disable all RSS feeds', 'amw-toolbox' ), __( 'Turns off every RSS and Atom feed (posts, comments, categories, authors) by redirecting the feed URLs to the home page, and removes the feed links from the <head>. Useful on client sites without a blog. Leave off if something consumes your feed, such as an email service (Mailchimp RSS) or a podcast.', 'amw-toolbox' ), $yoast_note );
					?>
				</table>
			</div>

			<div class="amw-tab-panel" data-amw-panel="security" id="amw-panel-security" role="tabpanel" aria-labelledby="amw-tab-security" tabindex="0">
				<h2><?php esc_html_e( 'Security', 'amw-toolbox' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					amw_toolbox_group_row( __( 'Information exposure and access', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'hide_wp_version', __( 'WordPress version', 'amw-toolbox' ), __( 'Hide the WordPress version', 'amw-toolbox' ), __( 'Removes the version from the head, RSS feeds and HTTP headers.', 'amw-toolbox' ), $note_wp_version );
					amw_toolbox_bool_row( $o, 'block_user_enumeration', __( 'User enumeration', 'amw-toolbox' ), __( 'Block user enumeration', 'amw-toolbox' ), __( 'Blocks ?author=N scans and the public REST users endpoints for logged-out visitors.', 'amw-toolbox' ), $note_user_enum );
					amw_toolbox_bool_row( $o, 'disable_app_passwords', __( 'Application Passwords', 'amw-toolbox' ), __( 'Disable Application Passwords', 'amw-toolbox' ), __( 'Turns off the WordPress Application Passwords feature.', 'amw-toolbox' ), $note_app_pw );
					amw_toolbox_bool_row( $o, 'disable_anon_rest', __( 'Anonymous REST API', 'amw-toolbox' ), __( 'Block the REST API for logged-out visitors', 'amw-toolbox' ), __( 'Returns a 401 for REST requests from visitors who are not logged in. This can break front-end blocks, forms or plugins that use the REST API, so only enable it if your front end does not need it. oEmbed stays allowed, and you can allow more routes with the amw_toolbox_rest_anon_allowed_routes filter.', 'amw-toolbox' ), $shield_note );
					amw_toolbox_group_row( __( 'XML-RPC and file editing', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_xmlrpc', __( 'XML-RPC', 'amw-toolbox' ), __( 'Disable XML-RPC', 'amw-toolbox' ), __( 'Blocks a common attack vector. Leave off if you use the WP app or Jetpack.', 'amw-toolbox' ), $shield_note );
					amw_toolbox_bool_row( $o, 'xmlrpc_harden', __( 'XML-RPC hardening', 'amw-toolbox' ), __( 'Remove the most-abused XML-RPC methods', 'amw-toolbox' ), __( 'Keeps XML-RPC on but drops pingbacks and system.multicall (used for brute-force amplification and pingback attacks), and the X-Pingback header. Not needed if you disable XML-RPC above.', 'amw-toolbox' ), $shield_note );
					amw_toolbox_bool_row( $o, 'disallow_file_edit', __( 'File editor', 'amw-toolbox' ), __( 'Disable the theme/plugin file editor', 'amw-toolbox' ), __( 'Defines DISALLOW_FILE_EDIT so code cannot be edited from the admin.', 'amw-toolbox' ), $shield_note );
					amw_toolbox_group_row( __( 'HTTP security headers', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'header_nosniff', __( 'X-Content-Type-Options', 'amw-toolbox' ), __( 'Send the nosniff header', 'amw-toolbox' ), __( 'Stops browsers from MIME-sniffing responses away from the declared content type.', 'amw-toolbox' ), $shield_note );
					amw_toolbox_bool_row( $o, 'header_frame', __( 'X-Frame-Options', 'amw-toolbox' ), __( 'Send SAMEORIGIN', 'amw-toolbox' ), __( 'Blocks other sites from framing yours (clickjacking). Leave off if you embed this site elsewhere.', 'amw-toolbox' ), $shield_note );
					amw_toolbox_bool_row( $o, 'header_referrer', __( 'Referrer-Policy', 'amw-toolbox' ), __( 'Send strict-origin-when-cross-origin', 'amw-toolbox' ), __( 'Sends only the origin as the referrer when navigating to other sites.', 'amw-toolbox' ), $shield_note );
					amw_toolbox_bool_row( $o, 'header_hsts', __( 'HSTS', 'amw-toolbox' ), __( 'Send Strict-Transport-Security (HSTS)', 'amw-toolbox' ), __( 'Forces HTTPS for a year, including subdomains. WARNING: only enable on sites fully served over HTTPS; a wrong setup can make the site unreachable for a while. Only sent on HTTPS requests.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'header_permissions_policy', __( 'Permissions-Policy', 'amw-toolbox' ), __( 'Send a restrictive Permissions-Policy', 'amw-toolbox' ), __( 'Disables camera, microphone and geolocation for the whole site. Leave off if the site legitimately uses any of them.', 'amw-toolbox' ) );
					?>
				</table>
			</div>

			<div class="amw-tab-panel" data-amw-panel="performance" id="amw-panel-performance" role="tabpanel" aria-labelledby="amw-tab-performance" tabindex="0">
				<h2><?php esc_html_e( 'Performance', 'amw-toolbox' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					amw_toolbox_group_row( __( 'Front end', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'remove_block_css', __( 'Block editor CSS', 'amw-toolbox' ), __( 'Remove the front-end block (Gutenberg) CSS', 'amw-toolbox' ), __( 'Dequeues wp-block-library, global styles and classic theme styles on the front. Leave off if any page uses core blocks.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_dashicons', __( 'Dashicons', 'amw-toolbox' ), __( 'Disable Dashicons on the front end', 'amw-toolbox' ), __( 'Removes the Dashicons CSS for logged-out visitors. Kept for logged-in users (admin bar).', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_oembed', __( 'oEmbed', 'amw-toolbox' ), __( 'Disable oEmbed', 'amw-toolbox' ), __( 'Removes the discovery links and the front-end wp-embed.js. Leave off if you embed external content in posts.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_emojis', __( 'Emojis', 'amw-toolbox' ), __( 'Disable emojis', 'amw-toolbox' ), __( 'Removes the emoji script, styles, TinyMCE plugin, feed/email filters and the s.w.org dns-prefetch.', 'amw-toolbox' ), $divi_active ? __( 'Divi can also disable WordPress emojis (Theme Options -> Performance). On a Divi site, manage it there and leave this off so it is in one place.', 'amw-toolbox' ) : $yoast_note );
					amw_toolbox_group_row( __( 'Background and media', 'amw-toolbox' ) );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Heartbeat API', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Controls the periodic AJAX pings. "Disable" also turns off autosave and post locking.', 'amw-toolbox' ) ); ?></th>
						<td>
							<select name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[heartbeat_mode]' ); ?>">
								<option value="default" <?php selected( $o['heartbeat_mode'], 'default' ); ?>><?php esc_html_e( 'Leave as default', 'amw-toolbox' ); ?></option>
								<option value="slow" <?php selected( $o['heartbeat_mode'], 'slow' ); ?>><?php esc_html_e( 'Slow down (~60s)', 'amw-toolbox' ); ?></option>
								<option value="off" <?php selected( $o['heartbeat_mode'], 'off' ); ?>><?php esc_html_e( 'Disable completely', 'amw-toolbox' ); ?></option>
							</select>
						</td>
					</tr>
					<?php
					amw_toolbox_bool_row( $o, 'disable_big_image_scaling', __( 'Large image scaling', 'amw-toolbox' ), __( 'Disable automatic scaling of big images', 'amw-toolbox' ), __( 'Stops WordPress from creating a downscaled "-scaled" copy of uploads above ~2560px.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_remote_block_patterns', __( 'Remote block patterns', 'amw-toolbox' ), __( 'Disable remote block patterns', 'amw-toolbox' ), __( 'Stops WordPress fetching block patterns from the wp.org directory. Fewer external calls; leave off if you use those patterns.', 'amw-toolbox' ) );
					?>
				</table>

				<h2><?php esc_html_e( 'Post revisions', 'amw-toolbox' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr class="amw-row-fields">
						<td>
							<div class="amw-fields">
								<div class="amw-field">
									<label class="amw-field-label" for="amw-revisions-mode"><?php esc_html_e( 'New revisions', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'How many revisions WordPress keeps per post from now on. Uses the WP_POST_REVISIONS constant, and is skipped if it is already defined in wp-config.php.', 'amw-toolbox' ) ) ?></label>
									<div class="amw-field-control">
										<select name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[revisions_mode]' ); ?>" id="amw-revisions-mode">
											<option value="default" <?php selected( $o['revisions_mode'], 'default' ); ?>><?php esc_html_e( 'Leave as default', 'amw-toolbox' ); ?></option>
											<option value="limit" <?php selected( $o['revisions_mode'], 'limit' ); ?>><?php esc_html_e( 'Keep only the latest…', 'amw-toolbox' ); ?></option>
											<option value="disable" <?php selected( $o['revisions_mode'], 'disable' ); ?>><?php esc_html_e( 'Disable revisions', 'amw-toolbox' ); ?></option>
										</select>
										<input type="number" min="1" step="1" class="small-text" id="amw-revisions-limit" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[revisions_limit]' ); ?>" value="<?php echo esc_attr( $o['revisions_limit'] ); ?>">
									</div>
								</div>
								<div class="amw-field">
									<span class="amw-field-label"><?php esc_html_e( 'Existing revisions', 'amw-toolbox' ); ?></span>
									<div class="amw-field-control">
										<button type="button" class="button amw-btn" id="amw-purge-revisions">
											<span class="dashicons dashicons-trash" aria-hidden="true"></span>
											<span><?php esc_html_e( 'Delete existing revisions', 'amw-toolbox' ); ?> (<span id="amw-revision-count"><?php echo (int) $rev_count; ?></span>)</span>
										</button>
									</div>
								</div>
							</div>
							<p class="description"><?php esc_html_e( 'Permanently removes revisions already stored in the database. Manual and irreversible; make sure you have a backup.', 'amw-toolbox' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Trash', 'amw-toolbox' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr class="amw-row-fields">
						<td>
							<div class="amw-fields">
								<div class="amw-field">
									<label class="amw-field-label" for="amw-trash-mode"><?php esc_html_e( 'Empty trash', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'How often trashed items are permanently deleted. Uses EMPTY_TRASH_DAYS, and is skipped if already defined in wp-config.php. 0 disables the trash entirely (items are deleted immediately).', 'amw-toolbox' ) ) ?></label>
									<div class="amw-field-control">
										<select id="amw-trash-mode" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[empty_trash_mode]' ); ?>">
											<option value="default" <?php selected( $o['empty_trash_mode'], 'default' ); ?>><?php esc_html_e( 'Leave as default (30 days)', 'amw-toolbox' ); ?></option>
											<option value="days" <?php selected( $o['empty_trash_mode'], 'days' ); ?>><?php esc_html_e( 'Empty after…', 'amw-toolbox' ); ?></option>
										</select>
										<input type="number" min="0" step="1" class="small-text" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[empty_trash_days]' ); ?>" value="<?php echo esc_attr( $o['empty_trash_days'] ); ?>" aria-label="<?php esc_attr_e( 'days', 'amw-toolbox' ); ?>">
										<span class="amw-unit"><?php esc_html_e( 'days', 'amw-toolbox' ); ?></span>
									</div>
								</div>
							</div>
						</td>
					</tr>
				</table>

				<?php
				amw_toolbox_hide_section(
					__( 'Image sizes', 'amw-toolbox' ),
					__( 'Check the image sizes you do NOT want WordPress to generate on new uploads. Existing images are not affected. Note: thumbnail and medium are used by the admin and most themes; leave them unless you are sure.', 'amw-toolbox' ),
					'disabled_image_sizes',
					amw_toolbox_get_image_sizes(),
					$o['disabled_image_sizes'],
					__( 'Skip', 'amw-toolbox' )
				);
				?>
			</div>

				<div class="amw-tab-panel" data-amw-panel="utilities" id="amw-panel-utilities" role="tabpanel" aria-labelledby="amw-tab-utilities" tabindex="0">
					<h2><?php esc_html_e( 'Utilities', 'amw-toolbox' ); ?></h2>
					<p class="description amw-intro"><?php esc_html_e( 'Optional extras that add a capability to WordPress or the admin, instead of hiding, cleaning or hardening something.', 'amw-toolbox' ); ?></p>
					<table class="form-table" role="presentation">
					<?php
					amw_toolbox_group_row( __( 'Admin footer', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'custom_admin_footer', __( 'Admin footer', 'amw-toolbox' ), __( 'Replace the admin footer text', 'amw-toolbox' ), __( 'Replaces the "Thank you for creating with WordPress" text at the bottom of the admin. Enable and set the text below.', 'amw-toolbox' ), '', 'amw-row-parent' );
					?>
					<tr class="amw-row-dep">
						<th scope="row"><?php esc_html_e( 'Admin footer text', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Shown only when "Replace the admin footer text" is enabled. Basic HTML, including links, is allowed. Leave empty to show no footer text.', 'amw-toolbox' ) ); ?></th>
						<td>
							<input type="text" class="regular-text" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[admin_footer_text]' ); ?>" value="<?php echo esc_attr( $o['admin_footer_text'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Site by Your Name', 'amw-toolbox' ); ?>">
						</td>
					</tr>
						<?php
						amw_toolbox_group_row( __( 'Dashboard access', 'amw-toolbox' ) );
						amw_toolbox_bool_row( $o, 'block_dashboard_non_editors', __( 'Dashboard access', 'amw-toolbox' ), __( 'Block the dashboard for users without editing permission', 'amw-toolbox' ), __( 'Logged-in users who cannot edit content (subscribers and custom roles without edit permission, such as a bookings manager) are redirected out of /wp-admin to the front page. Administrators and editors are unaffected. This also blocks the profile screen, so an administrator must reset those users\' passwords for them. AJAX (admin-ajax.php), admin-post.php form handlers and WP-Cron are never blocked, and logged-out visitors still reach the login screen. The redirect target can be changed per role with the amw_toolbox_dashboard_redirect filter.', 'amw-toolbox' ) );
						amw_toolbox_group_row( __( 'Signature', 'amw-toolbox' ) );
						amw_toolbox_bool_row( $o, 'enable_firma_shortcode', __( 'Footer signature', 'amw-toolbox' ), __( 'Enable the [amw_firma] footer credit shortcode', 'amw-toolbox' ), __( 'Registers [amw_firma], a footer credit with the year (it updates on its own), the site or client name and a credit line such as "Hecho con ♥ por" with the creator. Put it in a Text module in your footer. Choose its style and set the creator, the link and the heart color below.

Usage:
[amw_firma]
[amw_firma cliente="Client name" desde="2020" align="center"]
[amw_firma tipo="web"]
[amw_firma pastilla="simple"]
[amw_firma texto="Desarrollado por {creator}"]

Attributes: cliente (default: the site name), desde (start year, prints 2020–2026), align (left, center or right), tipo (signature style), pastilla (simple, clara, oscura or personalizada), texto (your own text, with {creator} and {heart}), color_corazon (heart color, hex).', 'amw-toolbox' ), '', 'amw-row-parent' );
						?>
					<tr class="amw-row-dep">
						<th scope="row"><?php esc_html_e( 'Signature style', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'The text of the credit line that [amw_firma] prints by default. You can use another one in a single place with [amw_firma tipo="web"] (the name is the one shown in brackets), or add your own below.', 'amw-toolbox' ) ); ?></th>
						<td>
							<?php
							$firma_tipos   = amw_toolbox_firma_types( amw_toolbox_firma_args() );
							$firma_default = amw_toolbox_firma_default_type( $firma_tipos );
							?>
							<select name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_estilo]' ); ?>">
								<?php foreach ( $firma_tipos as $slug => $plantilla ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $firma_default, $slug ); ?>><?php echo esc_html( str_replace( array( '{heart}', '{creator}' ), array( '♥', '…' ), $plantilla ) . '  [' . $slug . ']' ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr class="amw-row-dep">
						<th scope="row"><?php esc_html_e( 'Signature creator', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Name shown in the creator pill of the signature. Leave empty to hide the credit line.', 'amw-toolbox' ) ); ?></th>
						<td>
							<input type="text" class="regular-text" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_autor]' ); ?>" value="<?php echo esc_attr( $o['firma_autor'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Your Name', 'amw-toolbox' ); ?>">
						</td>
					</tr>
					<tr class="amw-row-dep">
						<th scope="row"><?php esc_html_e( 'Signature link', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'URL the creator name links to. Leave empty to show the name without a link.', 'amw-toolbox' ) ); ?></th>
						<td>
							<input type="url" class="regular-text" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_url]' ); ?>" value="<?php echo esc_attr( $o['firma_url'] ); ?>" placeholder="https://example.com">
						</td>
					</tr>
					<tr class="amw-row-dep">
						<th scope="row"><?php esc_html_e( 'Signature icon', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Optional image shown inside the creator pill, before the name. Choose it from the media library (a transparent PNG or an SVG works best). Leave it empty for no icon.', 'amw-toolbox' ) ); ?></th>
						<td>
							<?php
							$logo_id  = absint( $o['firma_logo'] );
							$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'thumbnail' ) : '';
							?>
							<div class="amw-media" data-amw-media>
								<input type="hidden" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_logo]' ); ?>" value="<?php echo esc_attr( $logo_id ); ?>">
								<span class="amw-media-preview"<?php echo $logo_url ? '' : ' hidden'; ?>><img src="<?php echo esc_url( $logo_url ); ?>" alt=""></span>
								<button type="button" class="button amw-btn" data-amw-media-choose><span class="dashicons dashicons-format-image" aria-hidden="true"></span><?php esc_html_e( 'Choose image', 'amw-toolbox' ); ?></button>
								<button type="button" class="button-link" data-amw-media-clear<?php echo $logo_url ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'amw-toolbox' ); ?></button>
							</div>
						</td>
					</tr>
					<tr class="amw-row-dep">
						<th scope="row"><?php esc_html_e( 'Pill style', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Simple shows only the name, with no pill. Otherwise the name sits in a pill whose background is light, dark, or custom with your own colors. You can also choose it in one place with [amw_firma pastilla="simple"].', 'amw-toolbox' ) ); ?></th>
						<td>
							<select id="amw-firma-pastilla" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_pastilla]' ); ?>">
								<option value="simple" <?php selected( $o['firma_pastilla'], 'simple' ); ?>><?php esc_html_e( 'Simple (no pill, just the name)', 'amw-toolbox' ); ?></option>
								<option value="clara" <?php selected( $o['firma_pastilla'], 'clara' ); ?>><?php esc_html_e( 'Light pill (for dark footers)', 'amw-toolbox' ); ?></option>
								<option value="oscura" <?php selected( $o['firma_pastilla'], 'oscura' ); ?>><?php esc_html_e( 'Dark pill (for light footers)', 'amw-toolbox' ); ?></option>
								<option value="personalizada" <?php selected( $o['firma_pastilla'], 'personalizada' ); ?>><?php esc_html_e( 'Custom (choose the colors)', 'amw-toolbox' ); ?></option>
							</select>
						</td>
					</tr>
					<tr class="amw-row-dep">
						<th scope="row"><?php esc_html_e( 'Heart color', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Hex color of the heart, for example #b33a2b. Leave empty for the default red.', 'amw-toolbox' ) ); ?></th>
						<td>
							<input type="text" class="amw-color-field" data-default-color="#b33a2b" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_corazon]' ); ?>" value="<?php echo esc_attr( $o['firma_corazon'] ); ?>">
						</td>
					</tr>
					<tr class="amw-row-dep amw-row-custom-pill">
						<th scope="row"><?php esc_html_e( 'Pill background color', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Only applies when the pill style is Custom.', 'amw-toolbox' ) ); ?></th>
						<td>
							<input type="text" class="amw-color-field" data-default-color="#ffffff" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_pastilla_bg]' ); ?>" value="<?php echo esc_attr( $o['firma_pastilla_bg'] ); ?>">
						</td>
					</tr>
					<tr class="amw-row-dep amw-row-custom-pill">
						<th scope="row"><?php esc_html_e( 'Pill hover color', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Pill background when the pointer is over it. Only applies to the Custom style.', 'amw-toolbox' ) ); ?></th>
						<td>
							<input type="text" class="amw-color-field" data-default-color="#f0f0f0" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_pastilla_bg_hover]' ); ?>" value="<?php echo esc_attr( $o['firma_pastilla_bg_hover'] ); ?>">
						</td>
					</tr>
					<tr class="amw-row-dep amw-row-wide">
						<th scope="row"><?php esc_html_e( 'Custom signatures', 'amw-toolbox' ); ?> <?php amw_toolbox_help( __( 'Optional. One signature per line, written as: name | text. Use {creator} for the creator pill and {heart} for the heart (optional). They then appear in the style list above and can be used with [amw_firma tipo="name"]. You can also write the text directly with [amw_firma texto="Desarrollado por {creator}"].', 'amw-toolbox' ) ); ?></th>
						<td>
							<textarea class="large-text" rows="3" name="<?php echo esc_attr( AMW_TOOLBOX_OPTION . '[firma_tipos]' ); ?>" placeholder="premium | Sitio creado con cariño por {creator}"><?php echo esc_textarea( $o['firma_tipos'] ); ?></textarea>
						</td>
					</tr>
					</table>
				</div>

			<?php if ( $divi_active ) : ?>
			<div class="amw-tab-panel" data-amw-panel="divi" id="amw-panel-divi" role="tabpanel" aria-labelledby="amw-tab-divi" tabindex="0">
				<h2><?php esc_html_e( 'Divi', 'amw-toolbox' ); ?></h2>
				<p class="description amw-intro"><?php esc_html_e( 'These options only appear and act while Divi is active.', 'amw-toolbox' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					amw_toolbox_bool_row( $o, 'fix_divi_viewport', __( 'Viewport', 'amw-toolbox' ), __( 'Fix the Divi viewport (allow zoom)', 'amw-toolbox' ), __( 'Replaces Divi\'s viewport tag so users can pinch-to-zoom.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'disable_divi_projects', __( 'Projects', 'amw-toolbox' ), __( 'Disable the Divi Projects (portfolio) post type', 'amw-toolbox' ), __( 'Removes the Projects post type and its categories/tags, including its admin menu and public URLs. Enable only on sites that do not use the Divi portfolio.', 'amw-toolbox' ) );
					?>
				</table>
			</div>
			<?php endif; ?>

			<?php if ( $woo_active ) : ?>
			<div class="amw-tab-panel" data-amw-panel="woocommerce" id="amw-panel-woocommerce" role="tabpanel" aria-labelledby="amw-tab-woocommerce" tabindex="0">
				<h2><?php esc_html_e( 'WooCommerce', 'amw-toolbox' ); ?></h2>
				<p class="description amw-intro"><?php esc_html_e( 'These options only appear and act while WooCommerce is active.', 'amw-toolbox' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					amw_toolbox_bool_row( $o, 'wc_disable_analytics', __( 'Analytics', 'amw-toolbox' ), __( 'Disable WooCommerce Analytics', 'amw-toolbox' ), __( 'Removes the Analytics feature and its menu.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'wc_disable_ads', __( 'Marketplace ads', 'amw-toolbox' ), __( 'Hide marketing and promotion notices', 'amw-toolbox' ), __( 'Removes the admin inbox promotions and the payment/extension suggestions.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'wc_disable_marketplace_suggestions', __( 'Marketplace suggestions', 'amw-toolbox' ), __( 'Hide Marketplace suggestions and product ads', 'amw-toolbox' ), __( 'Removes the in-admin extension and marketplace suggestions.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'wc_disable_tracker', __( 'Usage tracking', 'amw-toolbox' ), __( 'Disable the WooCommerce tracker', 'amw-toolbox' ), __( 'Forces WooCommerce usage tracking off.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'wc_hide_marketplace_menu', __( 'Extensions menu', 'amw-toolbox' ), __( 'Hide the WooCommerce Extensions (Marketplace) submenu', 'amw-toolbox' ), __( 'Removes WooCommerce -> Extensions from the admin menu.', 'amw-toolbox' ) );
					amw_toolbox_bool_row( $o, 'wc_conditional_styles', __( 'Store styles', 'amw-toolbox' ), __( 'Load WooCommerce styles only on store pages', 'amw-toolbox' ), __( 'Dequeues WooCommerce CSS everywhere except shop, cart, checkout and account. Leave off if you use Woo shortcodes or blocks on other pages.', 'amw-toolbox' ) );
					?>
				</table>
			</div>
			<?php endif; ?>

			<div class="amw-submit"><?php submit_button(); ?></div>
		</form>

		<div class="amw-tab-panel" data-amw-panel="tools" id="amw-panel-tools" role="tabpanel" aria-labelledby="amw-tab-tools" tabindex="0">
			<h2><?php esc_html_e( 'Import, export & reset', 'amw-toolbox' ); ?></h2>
			<p class="description amw-intro"><?php esc_html_e( 'Copy this site\'s configuration to another site, or start over. All settings live in a single option, so a whole configuration is one small JSON file.', 'amw-toolbox' ); ?></p>

			<div class="amw-tools">
				<section class="amw-tool">
					<h3><?php esc_html_e( 'Export', 'amw-toolbox' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Downloads your current configuration as a JSON file.', 'amw-toolbox' ); ?></p>
					<div class="amw-tool-actions">
						<a class="button amw-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amw_toolbox_export' ), 'amw_toolbox_export' ) ); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Download settings (JSON)', 'amw-toolbox' ); ?></a>
					</div>
				</section>

				<section class="amw-tool">
					<h3><?php esc_html_e( 'Import', 'amw-toolbox' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Upload a JSON file exported from AMW Toolbox. Imported values are validated against the known options before being saved.', 'amw-toolbox' ); ?></p>
					<form class="amw-tool-actions amw-tool-actions--stack" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
						<input type="hidden" name="action" value="amw_toolbox_import">
						<?php wp_nonce_field( 'amw_toolbox_import' ); ?>
						<label class="amw-file">
							<input type="file" name="amw_import_file" id="amw-import-file" accept="application/json,.json" required>
							<span class="button amw-btn amw-file-btn"><span class="dashicons dashicons-upload" aria-hidden="true"></span><?php esc_html_e( 'Choose file', 'amw-toolbox' ); ?></span>
							<span class="amw-file-name" data-empty="<?php esc_attr_e( 'No file selected', 'amw-toolbox' ); ?>"><?php esc_html_e( 'No file selected', 'amw-toolbox' ); ?></span>
						</label>
						<button type="submit" name="amw_import_submit" id="amw-import-submit" class="button button-primary amw-btn"><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php esc_html_e( 'Import settings', 'amw-toolbox' ); ?></button>
					</form>
				</section>

				<section class="amw-tool">
					<h3><?php esc_html_e( 'Reset', 'amw-toolbox' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Turns every option off and clears all hide lists. This cannot be undone.', 'amw-toolbox' ); ?></p>
					<form class="amw-tool-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Reset all AMW Toolbox settings to their defaults? Everything will be turned off.', 'amw-toolbox' ) ); ?>');">
						<input type="hidden" name="action" value="amw_toolbox_reset">
						<?php wp_nonce_field( 'amw_toolbox_reset' ); ?>
						<button type="submit" class="button amw-btn amw-btn--danger"><span class="dashicons dashicons-undo" aria-hidden="true"></span><?php esc_html_e( 'Reset to defaults', 'amw-toolbox' ); ?></button>
					</form>
				</section>

				<section class="amw-tool">
					<h3><?php esc_html_e( 'Expired transients', 'amw-toolbox' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Removes expired transient rows left in the options table. Safe: transients are a cache and are recreated as needed.', 'amw-toolbox' ); ?></p>
					<form class="amw-tool-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="amw_toolbox_purge_transients">
						<?php wp_nonce_field( 'amw_toolbox_purge_transients' ); ?>
						<button type="submit" class="button amw-btn"><span class="dashicons dashicons-trash" aria-hidden="true"></span><?php
						/* translators: %d: number of expired transients */
						echo esc_html( sprintf( __( 'Delete expired transients (%d)', 'amw-toolbox' ), amw_toolbox_count_expired_transients() ) );
						?></button>
					</form>
				</section>
			</div>
		</div>

		</div>
		</div>

		<div id="amw-purge-modal" class="amw-modal" hidden>
			<div class="amw-modal-box" role="dialog" aria-modal="true" aria-labelledby="amw-purge-title">
				<h2 id="amw-purge-title"><?php esc_html_e( 'Delete all post revisions?', 'amw-toolbox' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %s: number of revisions */
						esc_html__( 'This will permanently delete %s revisions. This cannot be undone.', 'amw-toolbox' ),
						'<strong id="amw-purge-count">0</strong>'
					);
					?>
				</p>
				<p class="amw-modal-actions">
					<button type="button" class="button" id="amw-purge-cancel"><?php esc_html_e( 'Cancel', 'amw-toolbox' ); ?></button>
					<button type="button" class="button button-primary" id="amw-purge-confirm"><?php esc_html_e( 'Delete revisions', 'amw-toolbox' ); ?></button>
				</p>
			</div>
		</div>
	</div>
	<?php
}
