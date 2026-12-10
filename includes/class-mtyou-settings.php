<?php
/**
 * Settings storage and defaults.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All plugin settings live in one option array.
 */
class MTYOU_Settings {

	const OPTION = 'mtyou_settings';

	/**
	 * Cached settings for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Weekday codes in display order, Monday first.
	 *
	 * @return array
	 */
	public static function weekdays() {
		return array(
			'mon' => __( 'Monday', 'mobile-to-you-booking' ),
			'tue' => __( 'Tuesday', 'mobile-to-you-booking' ),
			'wed' => __( 'Wednesday', 'mobile-to-you-booking' ),
			'thu' => __( 'Thursday', 'mobile-to-you-booking' ),
			'fri' => __( 'Friday', 'mobile-to-you-booking' ),
			'sat' => __( 'Saturday', 'mobile-to-you-booking' ),
			'sun' => __( 'Sunday', 'mobile-to-you-booking' ),
		);
	}

	/**
	 * Plural weekday names for "Tuesdays in Gilbert" style labels.
	 *
	 * @param string $code Weekday code.
	 * @return string
	 */
	public static function weekday_plural( $code ) {
		$names = array(
			'mon' => __( 'Mondays', 'mobile-to-you-booking' ),
			'tue' => __( 'Tuesdays', 'mobile-to-you-booking' ),
			'wed' => __( 'Wednesdays', 'mobile-to-you-booking' ),
			'thu' => __( 'Thursdays', 'mobile-to-you-booking' ),
			'fri' => __( 'Fridays', 'mobile-to-you-booking' ),
			'sat' => __( 'Saturdays', 'mobile-to-you-booking' ),
			'sun' => __( 'Sundays', 'mobile-to-you-booking' ),
		);
		return isset( $names[ $code ] ) ? $names[ $code ] : '';
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$hours = array();
		foreach ( array_keys( self::weekdays() ) as $day ) {
			$hours[ $day ] = array(
				'on'    => in_array( $day, array( 'sat', 'sun' ), true ) ? 0 : 1,
				'start' => '08:00',
				'end'   => '17:00',
			);
		}

		return array(
			'business_name'     => get_bloginfo( 'name' ),
			'notify_email'      => get_option( 'admin_email' ),
			'home_zip'          => '',
			'home_address'      => '',
			'home_lat'          => '',
			'home_lng'          => '',
			'shop_enabled'      => 0,
			'shop_address'      => '',
			'shop_zip'          => '',
			'shop_lat'          => '',
			'shop_lng'          => '',
			'hours'             => $hours,
			'speed_mph'         => 30,
			'road_factor'       => 1.3,
			'wrapup_min'        => 10,
			'notice_hours'      => 2,
			'days_ahead'        => 60,
			'slot_step'         => 30,
			'radius_on'         => 1,
			'radius_miles'      => 25,
			'ziplist_on'        => 0,
			'ziplist'           => array(),
			'areadays_on'       => 0,
			'areadays'          => array(),
			'services'          => array(),
			'next_service_id'   => 1,
			'google_key'        => '',
			'google_server_key' => '',
			'osm_map'           => 0,
			'delete_data'       => 0,
		);
	}

	/**
	 * Get all settings, or one key.
	 *
	 * @param string|null $key Optional key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$saved = get_option( self::OPTION, array() );
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			self::$cache = array_merge( self::defaults(), $saved );
		}
		if ( null === $key ) {
			return self::$cache;
		}
		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	/**
	 * Merge new values into the stored settings.
	 *
	 * @param array $values Already sanitized values.
	 */
	public static function update( array $values ) {
		$current = self::get();
		$merged  = array_merge( $current, $values );
		update_option( self::OPTION, $merged, false );
		self::$cache = $merged;
	}

	/**
	 * Forget the request cache (used after saving).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Active services, optionally filtered by where they happen.
	 *
	 * @param string $mode Optional "house" or "shop".
	 * @return array
	 */
	public static function services( $mode = '' ) {
		$out = array();
		foreach ( (array) self::get( 'services' ) as $service ) {
			if ( empty( $service['active'] ) ) {
				continue;
			}
			if ( 'house' === $mode && 'shop' === $service['where'] ) {
				continue;
			}
			if ( 'shop' === $mode && ( 'house' === $service['where'] || ! self::shop_enabled() ) ) {
				continue;
			}
			$out[] = $service;
		}
		return $out;
	}

	/**
	 * Find one service by ID, active or not.
	 *
	 * @param int $id Service ID.
	 * @return array|null
	 */
	public static function service( $id ) {
		foreach ( (array) self::get( 'services' ) as $service ) {
			if ( (int) $service['id'] === (int) $id ) {
				return $service;
			}
		}
		return null;
	}

	/**
	 * Whether shop visits are switched on and the shop has a location.
	 *
	 * @return bool
	 */
	public static function shop_enabled() {
		return ! empty( self::get( 'shop_enabled' ) ) && null !== self::shop_point();
	}

	/**
	 * Whether a Google key is set.
	 *
	 * @return bool
	 */
	public static function google_enabled() {
		return '' !== trim( (string) self::get( 'google_key' ) );
	}

	/**
	 * Key used for server-side Google requests.
	 *
	 * @return string
	 */
	public static function google_server_key() {
		$server = trim( (string) self::get( 'google_server_key' ) );
		return '' !== $server ? $server : trim( (string) self::get( 'google_key' ) );
	}

	/**
	 * Home base location.
	 *
	 * @return array|null Point array or null when not set up.
	 */
	public static function home_point() {
		$s = self::get();
		if ( '' !== $s['home_lat'] && '' !== $s['home_lng'] ) {
			return array(
				'key' => 'home',
				'lat' => (float) $s['home_lat'],
				'lng' => (float) $s['home_lng'],
				'zip' => $s['home_zip'],
			);
		}
		$zip = MTYOU_Geo::zip_point( $s['home_zip'] );
		if ( ! $zip ) {
			return null;
		}
		return array(
			'key' => 'home',
			'lat' => $zip[0],
			'lng' => $zip[1],
			'zip' => $s['home_zip'],
		);
	}

	/**
	 * Shop location.
	 *
	 * @return array|null
	 */
	public static function shop_point() {
		$s = self::get();
		if ( '' !== $s['shop_lat'] && '' !== $s['shop_lng'] ) {
			return array(
				'key' => 'shop',
				'lat' => (float) $s['shop_lat'],
				'lng' => (float) $s['shop_lng'],
				'zip' => $s['shop_zip'],
			);
		}
		$zip = MTYOU_Geo::zip_point( $s['shop_zip'] );
		if ( ! $zip ) {
			return null;
		}
		return array(
			'key' => 'shop',
			'lat' => $zip[0],
			'lng' => $zip[1],
			'zip' => $s['shop_zip'],
		);
	}

	/**
	 * Whether the minimum setup is done (home base and at least one service).
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return null !== self::home_point() && count( self::services() ) > 0;
	}
}
