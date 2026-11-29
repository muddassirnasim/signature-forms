<?php
/**
 * Runs only when the plugin is deleted from the Plugins screen.
 *
 * @package ESF
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_unschedule_hook( 'esf_retry_mail' );
delete_option( 'esf_mail_alert' );

// Data is kept by default so entries and signatures are never lost by accident.
// Define ESF_REMOVE_ALL_DATA as true in wp-config.php to wipe everything on delete.
if ( ! defined( 'ESF_REMOVE_ALL_DATA' ) || ! ESF_REMOVE_ALL_DATA ) {
	return;
}

global $wpdb;
$table = $wpdb->prefix . 'esf_entries';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time removal on uninstall.

$form_ids = get_posts(
	array(
		'post_type'   => 'esf_form',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
	)
);
foreach ( $form_ids as $form_id ) {
	wp_delete_post( $form_id, true );
}

delete_option( 'esf_settings' );
delete_option( 'esf_db_version' );
delete_option( 'esf_sample_created' );
