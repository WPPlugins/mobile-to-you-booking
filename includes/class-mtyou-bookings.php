<?php
/**
 * Bookings and customers storage.
 *
 * Every query passes table names through the %i identifier placeholder
 * (WordPress 6.2+) and values through %s or %d, so nothing is placed into
 * SQL unescaped.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the bookings and customers tables.
 *
 * These are the plugin's own tables, so direct queries are expected here.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class MTYOU_Bookings {

	/**
	 * Current site time as a MySQL datetime.
	 *
	 * @return string
	 */
	public static function now() {
		return current_time( 'mysql' );
	}

	/**
	 * Get one booking.
	 *
	 * @param int $id Booking ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				MTYOU_Install::table( 'bookings' ),
				(int) $id
			)
		);
	}

	/**
	 * Get a booking by its private manage token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( 32 !== strlen( $token ) ) {
			return null;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE token = %s',
				MTYOU_Install::table( 'bookings' ),
				$token
			)
		);
		if ( $row && hash_equals( $row->token, $token ) ) {
			return $row;
		}
		return null;
	}

	/**
	 * Confirmed bookings on a date, sorted by start time.
	 *
	 * @param string $date       Date (Y-m-d).
	 * @param int    $exclude_id Booking to leave out (when rescheduling it).
	 * @return array
	 */
	public static function for_date( $date, $exclude_id = 0 ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE status = %s AND start_at >= %s AND start_at <= %s AND id <> %d ORDER BY start_at ASC',
				MTYOU_Install::table( 'bookings' ),
				'confirmed',
				$date . ' 00:00:00',
				$date . ' 23:59:59',
				(int) $exclude_id
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Location point for a booking.
	 *
	 * @param object $booking Booking row.
	 * @return array
	 */
	public static function point( $booking ) {
		if ( 'shop' === $booking->location_type ) {
			$shop = MTYOU_Settings::shop_point();
			if ( $shop ) {
				return $shop;
			}
		}
		$lat = null !== $booking->lat ? (float) $booking->lat : null;
		$lng = null !== $booking->lng ? (float) $booking->lng : null;
		if ( null === $lat || null === $lng ) {
			$zip  = MTYOU_Geo::zip_point( $booking->zip );
			$home = MTYOU_Settings::home_point();
			if ( $zip ) {
				list( $lat, $lng ) = $zip;
			} elseif ( $home ) {
				// No usable location (for example, a shop visit after the shop was removed).
				$lat = $home['lat'];
				$lng = $home['lng'];
			} else {
				$lat = 0.0;
				$lng = 0.0;
			}
		}
		return array(
			'key' => MTYOU_Geo::place_key( $booking->address, $booking->zip ),
			'lat' => $lat,
			'lng' => $lng,
			'zip' => $booking->zip,
		);
	}

	/**
	 * Find a customer by email, or create one.
	 *
	 * A booking from the public form never changes an existing customer's saved
	 * details, because anyone can type any email address into that form. Each
	 * booking keeps its own contact details instead (see contact()), and only the
	 * site owner can edit a saved customer.
	 *
	 * @param array $data name, email, phone, address, zip, lat, lng.
	 * @return int Customer ID.
	 */
	public static function find_or_create_customer( array $data ) {
		global $wpdb;
		$table    = MTYOU_Install::table( 'customers' );
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE email = %s LIMIT 1',
				$table,
				$data['email']
			)
		);
		if ( $existing ) {
			return (int) $existing;
		}

		$wpdb->insert(
			$table,
			array(
				'name'       => $data['name'],
				'email'      => $data['email'],
				'phone'      => $data['phone'],
				'address'    => $data['address'],
				'zip'        => $data['zip'],
				'lat'        => $data['lat'],
				'lng'        => $data['lng'],
				'created_at' => self::now(),
				'updated_at' => self::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Contact details for a booking: the name, email and phone entered with it,
	 * falling back to the saved customer for older bookings.
	 *
	 * @param object $booking Booking row.
	 * @return object|null Object with name, email and phone.
	 */
	public static function contact( $booking ) {
		$customer = self::customer( $booking->customer_id );
		$name     = isset( $booking->contact_name ) ? (string) $booking->contact_name : '';
		$email    = isset( $booking->contact_email ) ? (string) $booking->contact_email : '';
		$phone    = isset( $booking->contact_phone ) ? (string) $booking->contact_phone : '';
		if ( '' === $email && ! $customer ) {
			return null;
		}
		return (object) array(
			'name'  => '' !== $name ? $name : ( $customer ? $customer->name : '' ),
			'email' => '' !== $email ? $email : ( $customer ? $customer->email : '' ),
			'phone' => '' !== $phone ? $phone : ( $customer ? $customer->phone : '' ),
		);
	}

	/**
	 * Get one customer.
	 *
	 * @param int $id Customer ID.
	 * @return object|null
	 */
	public static function customer( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				MTYOU_Install::table( 'customers' ),
				(int) $id
			)
		);
	}

	/**
	 * Insert a booking.
	 *
	 * @param array $data Columns.
	 * @return int Booking ID.
	 */
	public static function insert( array $data ) {
		global $wpdb;
		$data['token']      = bin2hex( random_bytes( 16 ) );
		$data['status']     = 'confirmed';
		$data['created_at'] = self::now();
		$data['updated_at'] = self::now();
		$wpdb->insert( MTYOU_Install::table( 'bookings' ), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Move a booking to a new start time.
	 *
	 * @param object $booking Booking row.
	 * @param string $start   New start (Y-m-d H:i:s).
	 */
	public static function reschedule( $booking, $start ) {
		global $wpdb;
		$end = gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC' ) + (int) $booking->duration * 60 );
		$wpdb->update(
			MTYOU_Install::table( 'bookings' ),
			array(
				'start_at'     => $start,
				'end_at'       => $end,
				'ics_sequence' => (int) $booking->ics_sequence + 1,
				'updated_at'   => self::now(),
			),
			array( 'id' => (int) $booking->id )
		);
	}

	/**
	 * Cancel a booking.
	 *
	 * @param object $booking Booking row.
	 */
	public static function cancel( $booking ) {
		global $wpdb;
		$wpdb->update(
			MTYOU_Install::table( 'bookings' ),
			array(
				'status'       => 'cancelled',
				'ics_sequence' => (int) $booking->ics_sequence + 1,
				'updated_at'   => self::now(),
			),
			array( 'id' => (int) $booking->id )
		);
	}

	/**
	 * Bookings for the admin list.
	 *
	 * @param string $view     upcoming, past or cancelled.
	 * @param int    $page     Page number.
	 * @param int    $per_page Rows per page.
	 * @return array array( rows, total ).
	 */
	public static function admin_list( $view, $page, $per_page ) {
		global $wpdb;
		$b      = MTYOU_Install::table( 'bookings' );
		$c      = MTYOU_Install::table( 'customers' );
		$now    = self::now();
		$limit  = (int) $per_page;
		$offset = max( 0, ( (int) $page - 1 ) * $limit );

		if ( 'cancelled' === $view ) {
			$total = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE status = %s',
					$b,
					'cancelled'
				)
			);
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT b.*, COALESCE(NULLIF(b.contact_name, %s), c.name) AS customer_name, COALESCE(NULLIF(b.contact_email, %s), c.email) AS customer_email, COALESCE(NULLIF(b.contact_phone, %s), c.phone) AS customer_phone FROM %i AS b LEFT JOIN %i AS c ON c.id = b.customer_id WHERE b.status = %s ORDER BY b.start_at DESC LIMIT %d OFFSET %d',
					'',
					'',
					'',
					$b,
					$c,
					'cancelled',
					$limit,
					$offset
				)
			);
		} elseif ( 'past' === $view ) {
			$total = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE status = %s AND start_at < %s',
					$b,
					'confirmed',
					$now
				)
			);
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT b.*, COALESCE(NULLIF(b.contact_name, %s), c.name) AS customer_name, COALESCE(NULLIF(b.contact_email, %s), c.email) AS customer_email, COALESCE(NULLIF(b.contact_phone, %s), c.phone) AS customer_phone FROM %i AS b LEFT JOIN %i AS c ON c.id = b.customer_id WHERE b.status = %s AND b.start_at < %s ORDER BY b.start_at DESC LIMIT %d OFFSET %d',
					'',
					'',
					'',
					$b,
					$c,
					'confirmed',
					$now,
					$limit,
					$offset
				)
			);
		} else {
			$total = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE status = %s AND end_at >= %s',
					$b,
					'confirmed',
					$now
				)
			);
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT b.*, COALESCE(NULLIF(b.contact_name, %s), c.name) AS customer_name, COALESCE(NULLIF(b.contact_email, %s), c.email) AS customer_email, COALESCE(NULLIF(b.contact_phone, %s), c.phone) AS customer_phone FROM %i AS b LEFT JOIN %i AS c ON c.id = b.customer_id WHERE b.status = %s AND b.end_at >= %s ORDER BY b.start_at ASC LIMIT %d OFFSET %d',
					'',
					'',
					'',
					$b,
					$c,
					'confirmed',
					$now,
					$limit,
					$offset
				)
			);
		}

		return array( is_array( $rows ) ? $rows : array(), (int) $total );
	}

	/**
	 * Customers for the admin list, with booking counts.
	 *
	 * @param string $search   Search text.
	 * @param int    $page     Page number.
	 * @param int    $per_page Rows per page.
	 * @return array array( rows, total ).
	 */
	public static function customer_list( $search, $page, $per_page ) {
		global $wpdb;
		$b      = MTYOU_Install::table( 'bookings' );
		$c      = MTYOU_Install::table( 'customers' );
		$limit  = (int) $per_page;
		$offset = max( 0, ( (int) $page - 1 ) * $limit );

		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$total = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE name LIKE %s OR email LIKE %s OR phone LIKE %s OR address LIKE %s OR zip LIKE %s',
					$c,
					$like,
					$like,
					$like,
					$like,
					$like
				)
			);
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT c.*, (SELECT COUNT(*) FROM %i AS b WHERE b.customer_id = c.id AND b.status = %s) AS bookings, (SELECT MAX(b2.start_at) FROM %i AS b2 WHERE b2.customer_id = c.id AND b2.status = %s) AS last_visit FROM %i AS c WHERE c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s OR c.address LIKE %s OR c.zip LIKE %s ORDER BY c.name ASC LIMIT %d OFFSET %d',
					$b,
					'confirmed',
					$b,
					'confirmed',
					$c,
					$like,
					$like,
					$like,
					$like,
					$like,
					$limit,
					$offset
				)
			);
		} else {
			$total = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i',
					$c
				)
			);
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT c.*, (SELECT COUNT(*) FROM %i AS b WHERE b.customer_id = c.id AND b.status = %s) AS bookings, (SELECT MAX(b2.start_at) FROM %i AS b2 WHERE b2.customer_id = c.id AND b2.status = %s) AS last_visit FROM %i AS c ORDER BY c.name ASC LIMIT %d OFFSET %d',
					$b,
					'confirmed',
					$b,
					'confirmed',
					$c,
					$limit,
					$offset
				)
			);
		}

		return array( is_array( $rows ) ? $rows : array(), (int) $total );
	}

	/**
	 * Update a customer's details from the admin.
	 *
	 * @param int   $id     Customer ID.
	 * @param array $fields Sanitized fields.
	 */
	public static function update_customer( $id, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = self::now();
		$wpdb->update( MTYOU_Install::table( 'customers' ), $fields, array( 'id' => (int) $id ) );
	}
}
