<?php
/**
 * Plugin Name:       E-Signature Form Builder
 * Description:       Multi-step form builder with e-signature (draw, type or upload), email notifications, PDF copies, file uploads and captcha.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Nasim Miah
 * Plugin URI:        https://profiles.wordpress.org/muddassirnasim/
 * Author URI:        https://profiles.wordpress.org/muddassirnasim/
 * License:           GPL-2.0-or-later
 * Text Domain:       e-signature-form-builder
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

define( 'ESF_VERSION', '1.3.0' );
define( 'ESF_FILE', __FILE__ );
define( 'ESF_DIR', plugin_dir_path( __FILE__ ) );
define( 'ESF_URL', plugin_dir_url( __FILE__ ) );

require_once ESF_DIR . 'includes/class-esf-db.php';
require_once ESF_DIR . 'includes/class-esf-forms.php';
require_once ESF_DIR . 'includes/class-esf-render.php';
require_once ESF_DIR . 'includes/class-esf-submit.php';
require_once ESF_DIR . 'includes/class-esf-mailer.php';
require_once ESF_DIR . 'includes/class-esf-pdf.php';
require_once ESF_DIR . 'includes/class-esf-templates.php';

if ( is_admin() ) {
	require_once ESF_DIR . 'admin/class-esf-admin.php';
	require_once ESF_DIR . 'admin/class-esf-builder.php';
	require_once ESF_DIR . 'admin/class-esf-entries.php';
	require_once ESF_DIR . 'admin/class-esf-settings.php';
	require_once ESF_DIR . 'admin/class-esf-mail-log.php';
}

register_activation_hook( __FILE__, array( 'ESF_DB', 'activate' ) );

add_action(
	'plugins_loaded',
	function () {
		ESF_DB::maybe_upgrade();
		ESF_Forms::init();
		ESF_Render::init();
		ESF_Submit::init();
		ESF_Mailer::init();
		if ( is_admin() ) {
			ESF_Admin::init();
			ESF_Builder::init();
			ESF_Entries::init();
			ESF_Settings::init();
		}
	}
);

/**
 * Global plugin option helper.
 *
 * @param mixed $key The $key value.
 * @param mixed $fallback The $fallback value.
 */
function esf_option( $key, $fallback = '' ) {
	$opts = get_option( 'esf_settings', array() );
	return isset( $opts[ $key ] ) && '' !== $opts[ $key ] ? $opts[ $key ] : $fallback;
}

/**
 * Reads one sanitized request value.
 *
 * Use for display-only parameters (filters, tabs, status notices) and for values
 * read after a nonce check. Arrays are not returned here; read those explicitly.
 *
 * @param string $key     Parameter name.
 * @param string $source  'GET' or 'POST'.
 * @param string $fallback Returned when the parameter is missing.
 * @return string
 */
function esf_request( $key, $source = 'GET', $fallback = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification -- see docblock: display-only or verified by the caller.
	$arr = 'POST' === $source ? $_POST : $_GET;
	if ( ! isset( $arr[ $key ] ) || is_array( $arr[ $key ] ) ) {
		return $fallback;
	}
	return sanitize_text_field( wp_unslash( $arr[ $key ] ) );
}

/**
 * Asset version: plugin version + file time, so browsers pick up updates immediately.
 *
 * @param mixed $rel The $rel value.
 */
function esf_ver( $rel ) {
	$t = file_exists( ESF_DIR . $rel ) ? filemtime( ESF_DIR . $rel ) : 0;
	return ESF_VERSION . ( $t ? '.' . $t : '' );
}
