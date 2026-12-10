<?php
/**
 * ZIP code lookups and drive time estimates.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns places into drive times.
 *
 * Without a Google key, drive time comes from the straight-line distance between
 * two points, multiplied by a road factor and divided by the owner's average speed.
 * With a key, the Google Routes API returns real drive times with traffic.
 */
class MTYOU_Geo {

	/**
	 * Bytes per record in data/zips.dat ("85233  33.3524 -111.8126\n").
	 */
	const RECORD = 25;

	/**
	 * Contents of the ZIP data file.
	 *
	 * @var string|null
	 */
	private static $data = null;

	/**
	 * Drive times known in this request, keyed by date then pair.
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Clean a ZIP code to five digits, or return an empty string.
	 *
	 * @param string $zip Raw ZIP.
	 * @return string
	 */
	public static function clean_zip( $zip ) {
		$zip = preg_replace( '/[^0-9]/', '', (string) $zip );
		return 5 <= strlen( $zip ) ? substr( $zip, 0, 5 ) : '';
	}

	/**
	 * Latitude and longitude of a ZIP code's center.
	 *
	 * @param string $zip Five digit ZIP.
	 * @return array|null array( lat, lng ) or null if unknown.
	 */
	public static function zip_point( $zip ) {
		$zip = self::clean_zip( $zip );
		if ( '' === $zip ) {
			return null;
		}
		if ( null === self::$data ) {
			$file       = MTYOU_DIR . 'data/zips.dat';
			$contents   = is_readable( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local data file bundled with the plugin.
			self::$data = false === $contents ? '' : $contents;
		}
		$count = (int) floor( strlen( self::$data ) / self::RECORD );
		$low   = 0;
		$high  = $count - 1;
		while ( $low <= $high ) {
			$mid = (int) floor( ( $low + $high ) / 2 );
			$row = substr( self::$data, $mid * self::RECORD, self::RECORD );
			$cmp = strcmp( substr( $row, 0, 5 ), $zip );
			if ( 0 === $cmp ) {
				return array( (float) substr( $row, 5, 9 ), (float) substr( $row, 14, 10 ) );
			}
			if ( $cmp < 0 ) {
				$low = $mid + 1;
			} else {
				$high = $mid - 1;
			}
		}
		return null;
	}

	/**
	 * Straight-line distance in miles.
	 *
	 * @param array $a Point with lat and lng.
	 * @param array $b Point with lat and lng.
	 * @return float
	 */
	public static function miles( $a, $b ) {
		$r    = 3958.8;
		$lat1 = deg2rad( (float) $a['lat'] );
		$lat2 = deg2rad( (float) $b['lat'] );
		$dlat = $lat2 - $lat1;
		$dlng = deg2rad( (float) $b['lng'] - (float) $a['lng'] );
		$h    = sin( $dlat / 2 ) * sin( $dlat / 2 ) + cos( $lat1 ) * cos( $lat2 ) * sin( $dlng / 2 ) * sin( $dlng / 2 );
		return 2 * $r * asin( min( 1, sqrt( $h ) ) );
	}

	/**
	 * Estimated drive minutes from distance, rounded up to 5 minutes.
	 *
	 * @param array $a Point.
	 * @param array $b Point.
	 * @return int
	 */
	public static function estimate_minutes( $a, $b ) {
		$speed  = max( 5, (float) MTYOU_Settings::get( 'speed_mph' ) );
		$factor = max( 1, (float) MTYOU_Settings::get( 'road_factor' ) );
		$miles  = self::miles( $a, $b ) * $factor;
		$min    = ( $miles / $speed ) * 60;
		return max( 5, (int) ( ceil( $min / 5 ) * 5 ) );
	}

	/**
	 * Whether two points are the same place (no drive, no wrap-up).
	 *
	 * @param array $a Point.
	 * @param array $b Point.
	 * @return bool
	 */
	public static function same_place( $a, $b ) {
		return ! empty( $a['key'] ) && ! empty( $b['key'] ) && 'new' !== $a['key'] && $a['key'] === $b['key'];
	}

	/**
	 * Key that identifies a street address, so two visits at the same place match.
	 *
	 * @param string $address Street address.
	 * @param string $zip     ZIP code.
	 * @return string
	 */
	public static function place_key( $address, $zip ) {
		$address = strtolower( trim( preg_replace( '/[^a-z0-9]+/i', ' ', (string) $address ) ) );
		if ( '' === $address ) {
			return 'new';
		}
		return 'h' . substr( md5( $address . '|' . self::clean_zip( $zip ) ), 0, 16 );
	}

	/**
	 * Drive minutes between two points on a date.
	 *
	 * @param array  $a    Point.
	 * @param array  $b    Point.
	 * @param string $date Date (Y-m-d) the drive happens.
	 * @return int
	 */
	public static function drive_minutes( $a, $b, $date ) {
		if ( self::same_place( $a, $b ) ) {
			return 0;
		}
		if ( ! self::use_google() ) {
			return self::estimate_minutes( $a, $b );
		}
		$pair = self::pair_key( $a, $b );
		$memo = self::load_memo( $date );
		if ( isset( $memo[ $pair ] ) ) {
			return (int) $memo[ $pair ];
		}
		self::prefetch( array( $a, $b ), $date );
		$memo = self::load_memo( $date );
		if ( isset( $memo[ $pair ] ) ) {
			return (int) $memo[ $pair ];
		}
		return self::estimate_minutes( $a, $b );
	}

	/**
	 * Whether drive times come from Google.
	 *
	 * @return bool
	 */
	public static function use_google() {
		// After an error, use estimates for 10 minutes so booking stays fast.
		return '' !== MTYOU_Settings::google_server_key() && ! get_transient( 'mtyou_google_pause' );
	}

	/**
	 * Fetch Google drive times for every pair of points in one request.
	 *
	 * @param array  $points Points.
	 * @param string $date   Date (Y-m-d).
	 */
	public static function prefetch( array $points, $date ) {
		if ( ! self::use_google() ) {
			return;
		}
		$unique = array();
		foreach ( $points as $p ) {
			$unique[ self::coord_key( $p ) ] = $p;
		}
		$unique = array_values( array_slice( $unique, 0, 25 ) );
		$memo   = self::load_memo( $date );

		$missing = false;
		foreach ( $unique as $a ) {
			foreach ( $unique as $b ) {
				if ( self::coord_key( $a ) !== self::coord_key( $b ) && ! isset( $memo[ self::pair_key( $a, $b ) ] ) ) {
					$missing = true;
					break 2;
				}
			}
		}
		if ( ! $missing || count( $unique ) < 2 ) {
			return;
		}

		$result = self::google_matrix( $unique, $date );
		if ( is_wp_error( $result ) ) {
			return;
		}
		foreach ( $result as $pair => $minutes ) {
			$memo[ $pair ] = $minutes;
		}
		self::save_memo( $date, $memo );
	}

	/**
	 * Call the Google Routes API compute route matrix endpoint.
	 *
	 * @param array  $points Points.
	 * @param string $date   Date (Y-m-d).
	 * @return array|WP_Error Pair key => minutes.
	 */
	public static function google_matrix( array $points, $date ) {
		$waypoints = array();
		foreach ( $points as $p ) {
			$waypoints[] = array(
				'waypoint' => array(
					'location' => array(
						'latLng' => array(
							'latitude'  => (float) $p['lat'],
							'longitude' => (float) $p['lng'],
						),
					),
				),
			);
		}

		$body = array(
			'origins'           => $waypoints,
			'destinations'      => $waypoints,
			'travelMode'        => 'DRIVE',
			'routingPreference' => 'TRAFFIC_AWARE',
			'departureTime'     => self::departure_time( $date ),
		);

		$response = wp_remote_post(
			'https://routes.googleapis.com/distanceMatrix/v2:computeRouteMatrix',
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'     => 'application/json',
					'X-Goog-Api-Key'   => MTYOU_Settings::google_server_key(),
					'X-Goog-FieldMask' => 'originIndex,destinationIndex,duration,condition',
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			self::record_error( $response->get_error_message() );
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			$message = is_array( $data ) && isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
			self::record_error( $message );
			return new WP_Error( 'mtyou_google', $message );
		}

		$out = array();
		foreach ( $data as $element ) {
			if ( ! isset( $element['originIndex'], $element['destinationIndex'], $element['duration'] ) ) {
				continue;
			}
			if ( isset( $element['condition'] ) && 'ROUTE_EXISTS' !== $element['condition'] ) {
				continue;
			}
			$a = $points[ (int) $element['originIndex'] ];
			$b = $points[ (int) $element['destinationIndex'] ];
			if ( self::coord_key( $a ) === self::coord_key( $b ) ) {
				continue;
			}
			$seconds                       = (int) rtrim( (string) $element['duration'], 's' );
			$out[ self::pair_key( $a, $b ) ] = max( 1, (int) ceil( $seconds / 60 ) );
		}

		delete_option( 'mtyou_google_error' );
		return $out;
	}

	/**
	 * Departure time for traffic: the middle of the working day, never in the past.
	 *
	 * @param string $date Date (Y-m-d).
	 * @return string RFC 3339 UTC time.
	 */
	private static function departure_time( $date ) {
		$tz    = wp_timezone();
		$day   = strtolower( gmdate( 'D', strtotime( $date . ' 12:00:00 UTC' ) ) );
		$hours = MTYOU_Settings::get( 'hours' );
		$start = isset( $hours[ $day ]['start'] ) ? $hours[ $day ]['start'] : '08:00';
		$end   = isset( $hours[ $day ]['end'] ) ? $hours[ $day ]['end'] : '17:00';
		try {
			$a   = new DateTimeImmutable( $date . ' ' . $start, $tz );
			$b   = new DateTimeImmutable( $date . ' ' . $end, $tz );
			$mid = $a->getTimestamp() + (int) ( ( $b->getTimestamp() - $a->getTimestamp() ) / 2 );
		} catch ( Exception $e ) {
			$mid = time();
		}
		$mid = max( $mid, time() + 120 );
		return gmdate( 'Y-m-d\TH:i:s\Z', $mid );
	}

	/**
	 * Save the last Google error for the settings screen.
	 *
	 * @param string $message Error text.
	 */
	private static function record_error( $message ) {
		set_transient( 'mtyou_google_pause', 1, 10 * MINUTE_IN_SECONDS );
		update_option(
			'mtyou_google_error',
			array(
				'time'    => time(),
				'message' => sanitize_text_field( $message ),
			),
			false
		);
	}

	/**
	 * Cache key for a point's coordinates.
	 *
	 * @param array $p Point.
	 * @return string
	 */
	private static function coord_key( $p ) {
		return sprintf( '%.4f,%.4f', (float) $p['lat'], (float) $p['lng'] );
	}

	/**
	 * Cache key for a directed pair.
	 *
	 * @param array $a From.
	 * @param array $b To.
	 * @return string
	 */
	private static function pair_key( $a, $b ) {
		return self::coord_key( $a ) . '>' . self::coord_key( $b );
	}

	/**
	 * Load cached drive times for a date.
	 *
	 * @param string $date Date.
	 * @return array
	 */
	private static function load_memo( $date ) {
		if ( ! isset( self::$memo[ $date ] ) ) {
			$cached              = get_transient( 'mtyou_dt_' . $date );
			self::$memo[ $date ] = is_array( $cached ) ? $cached : array();
		}
		return self::$memo[ $date ];
	}

	/**
	 * Save cached drive times for a date (kept for 12 hours).
	 *
	 * @param string $date Date.
	 * @param array  $memo Pairs.
	 */
	private static function save_memo( $date, $memo ) {
		if ( count( $memo ) > 600 ) {
			$memo = array_slice( $memo, -600, null, true );
		}
		self::$memo[ $date ] = $memo;
		set_transient( 'mtyou_dt_' . $date, $memo, 12 * HOUR_IN_SECONDS );
	}
}
