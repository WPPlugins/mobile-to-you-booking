<?php
/**
 * Removes plugin data on delete, only if the owner chose that in Settings.
 *
 * @package MobileToYou
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$mtyou_settings = get_option( 'mtyou_settings', array() );

if ( is_array( $mtyou_settings ) && ! empty( $mtyou_settings['delete_data'] ) ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'mtyou_bookings' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'mtyou_customers' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	delete_option( 'mtyou_settings' );
	delete_option( 'mtyou_db_version' );
	delete_option( 'mtyou_google_error' );
	delete_option( 'mtyou_booking_page' );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", '_transient_mtyou_%', '_transient_timeout_mtyou_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
