<?php
/**
 * Uninstall: drops the plugin's tables and options, only when Settings → "Delete plugin tables and data" is on.
 *
 * @package PromoScheduler
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$promosched_settings = get_option( 'promosched_settings', array() );
if ( empty( $promosched_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'campaigns', 'items', 'order_items' ) as $promosched_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on uninstall, as the user asked.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'promosched_' . $promosched_table ) );
}
delete_option( 'promosched_settings' );
delete_option( 'promosched_db_version' );
delete_transient( 'promosched_badge_map' );
// Per-campaign analytics transients and batch locks have dynamic names.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup of the plugin's own rows.
$wpdb->query(
	$wpdb->prepare(
		'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
		$wpdb->options,
		$wpdb->esc_like( '_transient_promosched_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_promosched_' ) . '%',
		$wpdb->esc_like( 'promosched_lock_' ) . '%'
	)
);
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'promo-scheduler' );
}
