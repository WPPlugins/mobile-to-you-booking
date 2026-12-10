<?php
/**
 * Database tables and activation.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades the plugin's tables.
 */
class MTYOU_Install {

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::create_tables();
		if ( false === get_option( MTYOU_Settings::OPTION ) ) {
			add_option( MTYOU_Settings::OPTION, MTYOU_Settings::defaults(), '', false );
		}
	}

	/**
	 * Run table updates when the stored DB version is behind.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'mtyou_db_version' ) !== MTYOU_DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Table name helper.
	 *
	 * @param string $name Short name: bookings or customers.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'mtyou_' . $name;
	}

	/**
	 * Create or update tables with dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$customers = self::table( 'customers' );
		$bookings  = self::table( 'bookings' );

		$sql_customers = "CREATE TABLE {$customers} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			address varchar(255) NOT NULL DEFAULT '',
			zip varchar(10) NOT NULL DEFAULT '',
			lat decimal(10,6) DEFAULT NULL,
			lng decimal(10,6) DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY email (email)
		) {$charset};";

		$sql_bookings = "CREATE TABLE {$bookings} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			contact_name varchar(190) NOT NULL DEFAULT '',
			contact_email varchar(190) NOT NULL DEFAULT '',
			contact_phone varchar(50) NOT NULL DEFAULT '',
			service_id bigint(20) unsigned NOT NULL DEFAULT 0,
			service_name varchar(190) NOT NULL DEFAULT '',
			price_label varchar(100) NOT NULL DEFAULT '',
			duration smallint(5) unsigned NOT NULL DEFAULT 60,
			location_type varchar(10) NOT NULL DEFAULT 'house',
			address varchar(255) NOT NULL DEFAULT '',
			zip varchar(10) NOT NULL DEFAULT '',
			lat decimal(10,6) DEFAULT NULL,
			lng decimal(10,6) DEFAULT NULL,
			start_at datetime NOT NULL,
			end_at datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'confirmed',
			token varchar(64) NOT NULL DEFAULT '',
			page_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ics_sequence smallint(5) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY start_at (start_at),
			KEY status (status),
			KEY customer_id (customer_id),
			KEY token (token)
		) {$charset};";

		dbDelta( $sql_customers );
		dbDelta( $sql_bookings );

		update_option( 'mtyou_db_version', MTYOU_DB_VERSION, false );
	}
}
