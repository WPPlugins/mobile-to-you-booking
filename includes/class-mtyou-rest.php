<?php
/**
 * REST API for the booking form and the admin screens.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles REST routes.
 */
class MTYOU_Rest {

	const NS = 'mobile-to-you/v1';

	/**
	 * Register routes.
	 */
	public static function register_routes() {
		$public = array(
			'check'             => 'check',
			'slots'             => 'slots',
			'book'              => 'book',
			'manage'            => 'manage',
			'manage/slots'      => 'manage_slots',
			'manage/reschedule' => 'manage_reschedule',
			'manage/cancel'     => 'manage_cancel',
		);
		foreach ( $public as $route => $method ) {
			register_rest_route(
				self::NS,
				'/' . $route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, $method ),
					'permission_callback' => '__return_true',
				)
			);
		}

		$admin = array(
			'admin/slots'       => 'admin_slots',
			'admin/reschedule'  => 'admin_reschedule',
			'admin/test-google' => 'admin_test_google',
		);
		foreach ( $admin as $route => $method ) {
			register_rest_route(
				self::NS,
				'/' . $route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, $method ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);
		}
	}

	/**
	 * Admin permission.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Error response.
	 *
	 * @param string $message Message for the customer.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( $message, $status = 400 ) {
		return new WP_Error( 'mtyou_error', $message, array( 'status' => $status ) );
	}

	/**
	 * Visit mode from a request.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return string house or shop.
	 */
	private static function mode( $req ) {
		return 'shop' === $req->get_param( 'mode' ) && MTYOU_Settings::shop_enabled() ? 'shop' : 'house';
	}

	/**
	 * Build the customer's location from a request.
	 *
	 * @param WP_REST_Request $req  Request.
	 * @param string          $mode house or shop.
	 * @return array|WP_Error Point.
	 */
	private static function point_from_request( $req, $mode ) {
		if ( 'shop' === $mode ) {
			return MTYOU_Settings::shop_point();
		}
		$zip = MTYOU_Geo::clean_zip( $req->get_param( 'zip' ) );
		if ( '' === $zip ) {
			return self::error( __( 'Please enter a 5 digit ZIP code.', 'mobile-to-you-booking' ) );
		}
		$lat = $req->get_param( 'lat' );
		$lng = $req->get_param( 'lng' );
		if ( MTYOU_Settings::google_enabled() && is_numeric( $lat ) && is_numeric( $lng ) && abs( (float) $lat ) <= 90 && abs( (float) $lng ) <= 180 ) {
			$lat = (float) $lat;
			$lng = (float) $lng;
		} else {
			$center = MTYOU_Geo::zip_point( $zip );
			if ( ! $center ) {
				return self::error( __( "We couldn't find that ZIP code. Please check it and try again.", 'mobile-to-you-booking' ) );
			}
			list( $lat, $lng ) = $center;
		}
		return array(
			'key' => MTYOU_Geo::place_key( sanitize_text_field( (string) $req->get_param( 'address' ) ), $zip ),
			'lat' => $lat,
			'lng' => $lng,
			'zip' => $zip,
		);
	}

	/**
	 * Date list for the response.
	 *
	 * @param array $dates Dates (Y-m-d).
	 * @return array
	 */
	private static function date_items( array $dates ) {
		$out = array();
		foreach ( $dates as $date ) {
			$out[] = array(
				'date'    => $date,
				'weekday' => MTYOU_Scheduler::date_label( $date, 'D' ),
				'day'     => MTYOU_Scheduler::date_label( $date, 'j' ),
				'month'   => MTYOU_Scheduler::date_label( $date, 'M' ),
				'label'   => MTYOU_Scheduler::date_label( $date ),
			);
		}
		return $out;
	}

	/**
	 * Slot list for the response.
	 *
	 * @param array $slots Scheduler slots.
	 * @return array
	 */
	private static function slot_items( array $slots ) {
		$out = array();
		foreach ( $slots as $slot ) {
			$out[] = array(
				'time'  => $slot['time'],
				'label' => $slot['label'],
				'best'  => $slot['best'],
			);
		}
		return $out;
	}

	/**
	 * Step 1: check the address against the service area and list open days.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function check( $req ) {
		if ( ! MTYOU_Settings::is_ready() ) {
			return self::error( __( 'Online booking is not open yet.', 'mobile-to-you-booking' ), 503 );
		}
		$mode  = self::mode( $req );
		$point = self::point_from_request( $req, $mode );
		if ( is_wp_error( $point ) ) {
			return $point;
		}

		$area = null;
		if ( 'house' === $mode ) {
			$area = MTYOU_Scheduler::area_check( $point );
			if ( ! $area['ok'] ) {
				return rest_ensure_response(
					array(
						'ok'      => false,
						'message' => __( "Sorry, that address is outside our service area, so we can't come to you there.", 'mobile-to-you-booking' ),
						'shop'    => MTYOU_Settings::shop_enabled() && count( MTYOU_Settings::services( 'shop' ) ) > 0,
					)
				);
			}
		}

		$dates = MTYOU_Scheduler::available_dates( $mode, $area );
		$note  = '';
		if ( $area && ! $area['general'] && ! empty( $area['labels'] ) ) {
			/* translators: %s: list of area days, such as "Tuesdays in Gilbert" */
			$note = sprintf( __( "We're in your area %s.", 'mobile-to-you-booking' ), implode( ', ', $area['labels'] ) );
		}

		return rest_ensure_response(
			array(
				'ok'       => true,
				'note'     => $note,
				'dates'    => self::date_items( $dates ),
				'services' => self::public_services( $mode ),
			)
		);
	}

	/**
	 * Services shown to customers.
	 *
	 * @param string $mode house or shop.
	 * @return array
	 */
	public static function public_services( $mode ) {
		$out = array();
		foreach ( MTYOU_Settings::services( $mode ) as $s ) {
			$out[] = array(
				'id'       => (int) $s['id'],
				'name'     => $s['name'],
				'duration' => (int) $s['duration'],
				'price'    => $s['price'],
			);
		}
		return $out;
	}

	/**
	 * Validate a service for a mode.
	 *
	 * @param mixed  $id   Service ID.
	 * @param string $mode house or shop.
	 * @return array|WP_Error
	 */
	private static function service_for( $id, $mode ) {
		foreach ( MTYOU_Settings::services( $mode ) as $s ) {
			if ( (int) $s['id'] === (int) $id ) {
				return $s;
			}
		}
		return self::error( __( 'Please choose a service.', 'mobile-to-you-booking' ) );
	}

	/**
	 * Validate a date string.
	 *
	 * @param mixed $date Date.
	 * @return string Empty when invalid.
	 */
	private static function clean_date( $date ) {
		$date = (string) $date;
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ? $date : '';
	}

	/**
	 * Validate a time string.
	 *
	 * @param mixed $time Time.
	 * @return string Empty when invalid.
	 */
	private static function clean_time( $time ) {
		$time = (string) $time;
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : '';
	}

	/**
	 * Step 3: open times for a date.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function slots( $req ) {
		$mode  = self::mode( $req );
		$point = self::point_from_request( $req, $mode );
		if ( is_wp_error( $point ) ) {
			return $point;
		}
		$service = self::service_for( $req->get_param( 'service_id' ), $mode );
		if ( is_wp_error( $service ) ) {
			return $service;
		}
		$date = self::clean_date( $req->get_param( 'date' ) );
		$area = 'house' === $mode ? MTYOU_Scheduler::area_check( $point ) : null;
		if ( '' === $date || ! MTYOU_Scheduler::day_allowed( $date, $mode, $area ) ) {
			return self::error( __( 'Please pick another day.', 'mobile-to-you-booking' ) );
		}
		return rest_ensure_response(
			array(
				'slots' => self::slot_items( MTYOU_Scheduler::slots( $date, $point, (int) $service['duration'] ) ),
			)
		);
	}

	/**
	 * Step 4: create the booking.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function book( $req ) {
		if ( '' !== trim( (string) $req->get_param( 'website' ) ) ) {
			return self::error( __( 'Something went wrong. Please try again.', 'mobile-to-you-booking' ) );
		}
		if ( self::rate_limited() ) {
			return self::error( __( 'Too many bookings from this connection. Please try again later.', 'mobile-to-you-booking' ), 429 );
		}

		$mode  = self::mode( $req );
		$point = self::point_from_request( $req, $mode );
		if ( is_wp_error( $point ) ) {
			return $point;
		}
		$service = self::service_for( $req->get_param( 'service_id' ), $mode );
		if ( is_wp_error( $service ) ) {
			return $service;
		}
		$date = self::clean_date( $req->get_param( 'date' ) );
		$time = self::clean_time( $req->get_param( 'time' ) );
		if ( '' === $date || '' === $time ) {
			return self::error( __( 'Please pick a time.', 'mobile-to-you-booking' ) );
		}

		$name    = sanitize_text_field( (string) $req->get_param( 'name' ) );
		$email   = sanitize_email( (string) $req->get_param( 'email' ) );
		$phone   = sanitize_text_field( (string) $req->get_param( 'phone' ) );
		$address = 'house' === $mode ? sanitize_text_field( (string) $req->get_param( 'address' ) ) : '';

		if ( '' === $name || strlen( $name ) > 190 ) {
			return self::error( __( 'Please enter your name.', 'mobile-to-you-booking' ) );
		}
		if ( ! is_email( $email ) ) {
			return self::error( __( 'Please enter a valid email address.', 'mobile-to-you-booking' ) );
		}
		if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 7 || strlen( $phone ) > 50 ) {
			return self::error( __( 'Please enter a phone number we can reach you at.', 'mobile-to-you-booking' ) );
		}
		if ( 'house' === $mode && ( '' === $address || strlen( $address ) > 255 ) ) {
			return self::error( __( 'Please enter your street address.', 'mobile-to-you-booking' ) );
		}

		$area = 'house' === $mode ? MTYOU_Scheduler::area_check( $point ) : null;
		if ( ! MTYOU_Scheduler::day_allowed( $date, $mode, $area ) ) {
			return self::error( __( 'Please pick another day.', 'mobile-to-you-booking' ) );
		}

		$locked = self::lock();
		if ( ! MTYOU_Scheduler::slot_available( $date, $time, $point, (int) $service['duration'] ) ) {
			self::unlock( $locked );
			return self::error( __( 'Sorry, that time was just taken. Please pick another time.', 'mobile-to-you-booking' ), 409 );
		}

		$start = $date . ' ' . $time . ':00';
		$end   = gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC' ) + (int) $service['duration'] * 60 );

		$customer_id = MTYOU_Bookings::find_or_create_customer(
			array(
				'name'    => $name,
				'email'   => $email,
				'phone'   => $phone,
				'address' => $address,
				'zip'     => 'house' === $mode ? $point['zip'] : '',
				'lat'     => 'house' === $mode ? $point['lat'] : null,
				'lng'     => 'house' === $mode ? $point['lng'] : null,
			)
		);

		$page_id = absint( $req->get_param( 'page_id' ) );
		if ( $page_id && 'publish' !== get_post_status( $page_id ) ) {
			$page_id = 0;
		}

		$id = MTYOU_Bookings::insert(
			array(
				'customer_id'   => $customer_id,
				'contact_name'  => $name,
				'contact_email' => $email,
				'contact_phone' => $phone,
				'service_id'    => (int) $service['id'],
				'service_name'  => $service['name'],
				'price_label'   => $service['price'],
				'duration'      => (int) $service['duration'],
				'location_type' => $mode,
				'address'       => $address,
				'zip'           => 'house' === $mode ? $point['zip'] : '',
				'lat'           => 'house' === $mode ? $point['lat'] : null,
				'lng'           => 'house' === $mode ? $point['lng'] : null,
				'start_at'      => $start,
				'end_at'        => $end,
				'page_id'       => $page_id,
			)
		);
		self::unlock( $locked );

		if ( ! $id ) {
			return self::error( __( 'Something went wrong saving your booking. Please try again.', 'mobile-to-you-booking' ), 500 );
		}
		self::count_booking();

		MTYOU_Emails::send( 'booked', $id, array( 'customer', 'owner' ) );
		$booking = MTYOU_Bookings::get( $id );

		return rest_ensure_response(
			array(
				'ok'      => true,
				'summary' => self::summary( $booking ),
			)
		);
	}

	/**
	 * Short description of a booking for the customer.
	 *
	 * @param object $booking Booking.
	 * @return array
	 */
	private static function summary( $booking ) {
		return array(
			'service' => $booking->service_name,
			'price'   => $booking->price_label,
			'date'    => MTYOU_Scheduler::date_label( $booking->start_at ),
			'time'    => MTYOU_Scheduler::time_label( $booking->start_at ),
			'where'   => MTYOU_Emails::where( $booking ),
			'status'  => $booking->status,
		);
	}

	/**
	 * Booking from a manage token, if it can still be changed.
	 *
	 * @param WP_REST_Request $req          Request.
	 * @param bool            $need_change  Whether the booking must still be changeable.
	 * @return object|WP_Error
	 */
	private static function managed_booking( $req, $need_change = true ) {
		$booking = MTYOU_Bookings::get_by_token( (string) $req->get_param( 'token' ) );
		if ( ! $booking ) {
			return self::error( __( "We couldn't find that booking. Please check the link in your email.", 'mobile-to-you-booking' ), 404 );
		}
		if ( $need_change && 'cancelled' === $booking->status ) {
			return self::error( __( 'This visit is already cancelled.', 'mobile-to-you-booking' ), 409 );
		}
		if ( $need_change && ! self::can_change( $booking ) ) {
			return self::error( __( "It's too close to your visit to change it online. Please reply to your confirmation email.", 'mobile-to-you-booking' ), 403 );
		}
		return $booking;
	}

	/**
	 * Whether a customer can still change a booking online.
	 *
	 * @param object $booking Booking.
	 * @return bool
	 */
	private static function can_change( $booking ) {
		if ( 'confirmed' !== $booking->status ) {
			return false;
		}
		$cutoff = MTYOU_Scheduler::site_now()->modify( '+' . (int) round( (float) MTYOU_Settings::get( 'notice_hours' ) * 60 ) . ' minutes' )->format( 'Y-m-d H:i:s' );
		return $booking->start_at > $cutoff;
	}

	/**
	 * Area result for an existing booking.
	 *
	 * @param object $booking Booking.
	 * @return array|null
	 */
	private static function booking_area( $booking ) {
		return 'house' === $booking->location_type ? MTYOU_Scheduler::area_check( MTYOU_Bookings::point( $booking ) ) : null;
	}

	/**
	 * Manage view: booking details and open days.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function manage( $req ) {
		$booking = self::managed_booking( $req, false );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		$can   = self::can_change( $booking );
		$dates = array();
		if ( $can ) {
			$area = self::booking_area( $booking );
			if ( 'house' !== $booking->location_type || ( $area && $area['ok'] ) ) {
				$dates = MTYOU_Scheduler::available_dates( $booking->location_type, $area );
			}
		}
		return rest_ensure_response(
			array(
				'summary'    => self::summary( $booking ),
				'can_change' => $can,
				'dates'      => self::date_items( $dates ),
			)
		);
	}

	/**
	 * Manage view: open times for a new date.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function manage_slots( $req ) {
		$booking = self::managed_booking( $req );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		$date = self::clean_date( $req->get_param( 'date' ) );
		if ( '' === $date || ! MTYOU_Scheduler::day_allowed( $date, $booking->location_type, self::booking_area( $booking ) ) ) {
			return self::error( __( 'Please pick another day.', 'mobile-to-you-booking' ) );
		}
		$slots = array();
		foreach ( MTYOU_Scheduler::slots( $date, MTYOU_Bookings::point( $booking ), (int) $booking->duration, (int) $booking->id ) as $slot ) {
			// Don't offer the time they already have.
			if ( $slot['start'] !== $booking->start_at ) {
				$slots[] = $slot;
			}
		}
		return rest_ensure_response( array( 'slots' => self::slot_items( $slots ) ) );
	}

	/**
	 * Manage view: move the booking.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function manage_reschedule( $req ) {
		$booking = self::managed_booking( $req );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		$date = self::clean_date( $req->get_param( 'date' ) );
		$time = self::clean_time( $req->get_param( 'time' ) );
		if ( '' === $date || '' === $time || ! MTYOU_Scheduler::day_allowed( $date, $booking->location_type, self::booking_area( $booking ) ) ) {
			return self::error( __( 'Please pick a new time.', 'mobile-to-you-booking' ) );
		}

		$locked = self::lock();
		if ( ! MTYOU_Scheduler::slot_available( $date, $time, MTYOU_Bookings::point( $booking ), (int) $booking->duration, (int) $booking->id ) ) {
			self::unlock( $locked );
			return self::error( __( 'Sorry, that time was just taken. Please pick another time.', 'mobile-to-you-booking' ), 409 );
		}
		$previous = $booking->start_at;
		MTYOU_Bookings::reschedule( $booking, $date . ' ' . $time . ':00' );
		self::unlock( $locked );

		MTYOU_Emails::send( 'rescheduled', (int) $booking->id, array( 'customer', 'owner' ), $previous );

		return rest_ensure_response(
			array(
				'ok'      => true,
				'summary' => self::summary( MTYOU_Bookings::get( (int) $booking->id ) ),
			)
		);
	}

	/**
	 * Manage view: cancel the booking.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function manage_cancel( $req ) {
		$booking = self::managed_booking( $req );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		MTYOU_Bookings::cancel( $booking );
		MTYOU_Emails::send( 'cancelled', (int) $booking->id, array( 'customer', 'owner' ) );
		return rest_ensure_response(
			array(
				'ok'      => true,
				'summary' => self::summary( MTYOU_Bookings::get( (int) $booking->id ) ),
			)
		);
	}

	/**
	 * Admin: open times for moving a booking.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function admin_slots( $req ) {
		$booking = MTYOU_Bookings::get( absint( $req->get_param( 'booking_id' ) ) );
		$date    = self::clean_date( $req->get_param( 'date' ) );
		if ( ! $booking || '' === $date ) {
			return self::error( __( 'Pick a date.', 'mobile-to-you-booking' ) );
		}
		$slots = MTYOU_Scheduler::slots( $date, MTYOU_Bookings::point( $booking ), (int) $booking->duration, (int) $booking->id );
		$out   = array();
		foreach ( $slots as $slot ) {
			if ( $slot['start'] === $booking->start_at ) {
				continue;
			}
			$out[] = array(
				'time'     => $slot['time'],
				'label'    => $slot['label'],
				'best'     => $slot['best'],
				'drive_in' => $slot['drive_in'],
			);
		}
		return rest_ensure_response(
			array(
				'slots'   => $out,
				'working' => null !== MTYOU_Scheduler::hours( $date ),
			)
		);
	}

	/**
	 * Admin: move a booking, optionally to any time.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function admin_reschedule( $req ) {
		$booking = MTYOU_Bookings::get( absint( $req->get_param( 'booking_id' ) ) );
		$date    = self::clean_date( $req->get_param( 'date' ) );
		$time    = self::clean_time( $req->get_param( 'time' ) );
		if ( ! $booking || 'confirmed' !== $booking->status || '' === $date || '' === $time ) {
			return self::error( __( 'Pick a date and time.', 'mobile-to-you-booking' ) );
		}
		$force = (bool) $req->get_param( 'force' );
		if ( ! $force && ! MTYOU_Scheduler::slot_available( $date, $time, MTYOU_Bookings::point( $booking ), (int) $booking->duration, (int) $booking->id ) ) {
			return self::error( __( "That time doesn't fit the route. Pick an offered time, or tick \"Any time\" to place it anyway.", 'mobile-to-you-booking' ), 409 );
		}
		$previous = $booking->start_at;
		MTYOU_Bookings::reschedule( $booking, $date . ' ' . $time . ':00' );
		if ( $req->get_param( 'notify' ) ) {
			MTYOU_Emails::send( 'rescheduled', (int) $booking->id, array( 'customer' ), $previous );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Admin: test the Google drive time connection.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function admin_test_google( $req ) {
		$home = MTYOU_Settings::home_point();
		$zip  = MTYOU_Geo::clean_zip( $req->get_param( 'zip' ) );
		$to   = MTYOU_Geo::zip_point( $zip );
		if ( ! $home || ! $to ) {
			return self::error( __( 'Save your home base first, then enter a ZIP code to test.', 'mobile-to-you-booking' ) );
		}
		if ( '' === MTYOU_Settings::google_server_key() ) {
			return self::error( __( 'Add a Google key and save first.', 'mobile-to-you-booking' ) );
		}
		delete_transient( 'mtyou_google_pause' );
		$point  = array(
			'key' => 'test',
			'lat' => $to[0],
			'lng' => $to[1],
			'zip' => $zip,
		);
		$result = MTYOU_Geo::google_matrix( array( $home, $point ), MTYOU_Scheduler::site_now()->format( 'Y-m-d' ) );
		if ( is_wp_error( $result ) ) {
			/* translators: %s: error from Google */
			return self::error( sprintf( __( 'Google said: %s', 'mobile-to-you-booking' ), $result->get_error_message() ) );
		}
		$minutes = reset( $result );
		if ( false === $minutes ) {
			return self::error( __( 'Google found no driving route between those places.', 'mobile-to-you-booking' ) );
		}
		return rest_ensure_response(
			array(
				'message' => sprintf(
					/* translators: 1: Google minutes, 2: estimate minutes */
					__( 'It works. Google: %1$d min with traffic. Estimate without Google: %2$d min.', 'mobile-to-you-booking' ),
					$minutes,
					MTYOU_Geo::estimate_minutes( $home, $point )
				),
			)
		);
	}

	/**
	 * Allow at most 10 new bookings per hour from one connection.
	 *
	 * @return bool
	 */
	private static function rate_limited() {
		return (int) get_transient( self::rate_key() ) >= 10;
	}

	/**
	 * Count a successful booking for the rate limit.
	 */
	private static function count_booking() {
		$key = self::rate_key();
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
	}

	/**
	 * Rate limit key for this connection.
	 *
	 * @return string
	 */
	private static function rate_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return 'mtyou_rl_' . md5( $ip );
	}

	/**
	 * Short database lock so two people can't take the same time at once.
	 *
	 * @return bool Whether the lock was taken.
	 */
	private static function lock() {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$got      = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $wpdb->prefix . 'mtyou_book' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );
		return '1' === (string) $got;
	}

	/**
	 * Release the booking lock.
	 *
	 * @param bool $locked Whether we hold it.
	 */
	private static function unlock( $locked ) {
		global $wpdb;
		if ( $locked ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $wpdb->prefix . 'mtyou_book' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
