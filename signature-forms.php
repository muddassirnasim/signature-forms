<?php
/**
 * Plugin Name:       Signature Forms
 * Description:       Multi-step form builder with e-signature (draw, type or upload), email notifications, PDF copies, file uploads and captcha.
 * Version:           1.4.11
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Nasim Miah
 * Plugin URI:        https://profiles.wordpress.org/muddassirnasim/
 * Author URI:        https://profiles.wordpress.org/muddassirnasim/
 * License:           GPL-2.0-or-later
 * Text Domain:       signature-forms
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

define( 'ESF_VERSION', '1.4.11' );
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
register_deactivation_hook(
	__FILE__,
	function () {
		wp_unschedule_hook( 'esf_retry_mail' );
	}
);

// Once per site: give existing forms the visitor confirmation (after the form type is registered).
add_action( 'init', array( 'ESF_Templates', 'add_confirmations_to_existing' ), 20 );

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
	if ( ! isset( $opts[ $key ] ) || '' === $opts[ $key ] ) {
		return $fallback;
	}
	return esf_is_secret_key( $key ) ? esf_secret_decrypt( $opts[ $key ] ) : $opts[ $key ];
}

/**
 * Settings that hold passwords or API secrets. These are stored encrypted.
 *
 * @param string $key Setting name.
 * @return bool
 */
function esf_is_secret_key( $key ) {
	return in_array( $key, array( 'smtp_pass', 'recaptcha_v2_secret', 'recaptcha_v3_secret', 'hcaptcha_secret', 'turnstile_secret' ), true );
}

/**
 * Key for encrypting secrets, derived from this site's WordPress security keys.
 *
 * @return string 32-byte binary key.
 */
function esf_secret_key() {
	$material = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' ) . 'signature-forms';
	return hash( 'sha256', $material, true );
}

/**
 * Encrypts a secret with AES-256-CBC. Returns the value unchanged when OpenSSL is unavailable.
 *
 * @param string $plain Secret to store.
 * @return string Encrypted value prefixed with "enc:".
 */
function esf_secret_encrypt( $plain ) {
	$plain = (string) $plain;
	if ( '' === $plain || ! function_exists( 'openssl_encrypt' ) ) {
		return $plain;
	}
	$iv     = random_bytes( 16 );
	$cipher = openssl_encrypt( $plain, 'aes-256-cbc', esf_secret_key(), OPENSSL_RAW_DATA, $iv );
	return false === $cipher ? '' : 'enc:' . base64_encode( $iv . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encoding ciphertext for storage, not obfuscating code.
}

/**
 * Decrypts a secret stored by esf_secret_encrypt(). Plain values from older versions pass through.
 *
 * @param string $stored Stored value.
 * @return string
 */
function esf_secret_decrypt( $stored ) {
	$stored = (string) $stored;
	if ( 0 !== strpos( $stored, 'enc:' ) ) {
		return $stored;
	}
	if ( ! function_exists( 'openssl_decrypt' ) ) {
		return '';
	}
	$raw = base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding stored ciphertext.
	if ( false === $raw || strlen( $raw ) < 17 ) {
		return '';
	}
	$plain = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', esf_secret_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
	return false === $plain ? '' : $plain;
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
