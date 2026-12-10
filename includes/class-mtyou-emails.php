<?php
/**
 * Confirmation emails with calendar files.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends booking, reschedule and cancellation emails.
 */
class MTYOU_Emails {

	/**
	 * Send emails for an event.
	 *
	 * @param string $event          booked, rescheduled or cancelled.
	 * @param int    $booking_id     Booking ID.
	 * @param array  $who            Recipients: customer and/or owner.
	 * @param string $previous_start Previous start, for reschedules.
	 */
	public static function send( $event, $booking_id, array $who, $previous_start = '' ) {
		$booking = MTYOU_Bookings::get( $booking_id );
		if ( ! $booking ) {
			return;
		}
		$customer = MTYOU_Bookings::contact( $booking );
		if ( ! $customer ) {
			return;
		}

		if ( in_array( 'customer', $who, true ) && is_email( $customer->email ) ) {
			self::mail(
				$customer->email,
				self::subject( $event, 'customer', $booking ),
				self::body( $event, 'customer', $booking, $customer, $previous_start ),
				self::ics( $booking, $customer, 'customer' ),
				MTYOU_Settings::get( 'notify_email' )
			);
		}

		$owner = MTYOU_Settings::get( 'notify_email' );
		if ( in_array( 'owner', $who, true ) && is_email( $owner ) ) {
			self::mail(
				$owner,
				self::subject( $event, 'owner', $booking ),
				self::body( $event, 'owner', $booking, $customer, $previous_start ),
				self::ics( $booking, $customer, 'owner' ),
				$customer->email
			);
		}
	}

	/**
	 * Email subject.
	 *
	 * @param string $event   Event.
	 * @param string $to      customer or owner.
	 * @param object $booking Booking.
	 * @return string
	 */
	private static function subject( $event, $to, $booking ) {
		$business = MTYOU_Settings::get( 'business_name' );
		$when     = MTYOU_Scheduler::date_label( $booking->start_at, __( 'M j', 'mobile-to-you-booking' ) ) . ', ' . MTYOU_Scheduler::time_label( $booking->start_at );

		if ( 'owner' === $to ) {
			switch ( $event ) {
				case 'rescheduled':
					/* translators: %s: date and time */
					return sprintf( __( 'Booking moved to %s', 'mobile-to-you-booking' ), $when );
				case 'cancelled':
					/* translators: %s: date and time */
					return sprintf( __( 'Booking cancelled: %s', 'mobile-to-you-booking' ), $when );
				default:
					/* translators: 1: service name, 2: date and time */
					return sprintf( __( 'New booking: %1$s on %2$s', 'mobile-to-you-booking' ), $booking->service_name, $when );
			}
		}

		switch ( $event ) {
			case 'rescheduled':
				/* translators: 1: business name, 2: date and time */
				return sprintf( __( 'Your visit with %1$s is now %2$s', 'mobile-to-you-booking' ), $business, $when );
			case 'cancelled':
				/* translators: %s: business name */
				return sprintf( __( 'Your visit with %s is cancelled', 'mobile-to-you-booking' ), $business );
			default:
				/* translators: 1: business name, 2: date and time */
				return sprintf( __( 'Your visit with %1$s is booked for %2$s', 'mobile-to-you-booking' ), $business, $when );
		}
	}

	/**
	 * Plain text email body.
	 *
	 * @param string $event          Event.
	 * @param string $to             customer or owner.
	 * @param object $booking        Booking.
	 * @param object $customer       Customer.
	 * @param string $previous_start Previous start.
	 * @return string
	 */
	private static function body( $event, $to, $booking, $customer, $previous_start ) {
		$business = MTYOU_Settings::get( 'business_name' );
		$lines    = array();

		if ( 'customer' === $to ) {
			/* translators: %s: customer name */
			$lines[] = sprintf( __( 'Hi %s,', 'mobile-to-you-booking' ), $customer->name );
			$lines[] = '';
			if ( 'cancelled' === $event ) {
				$lines[] = __( 'Your visit has been cancelled.', 'mobile-to-you-booking' );
			} elseif ( 'rescheduled' === $event ) {
				$lines[] = __( 'Your visit has a new time.', 'mobile-to-you-booking' );
			} else {
				$lines[] = __( 'Thanks for booking. Here are your details.', 'mobile-to-you-booking' );
			}
		} elseif ( 'cancelled' === $event ) {
			$lines[] = __( 'This booking has been cancelled.', 'mobile-to-you-booking' );
		} elseif ( 'rescheduled' === $event ) {
			$lines[] = __( 'This booking has a new time.', 'mobile-to-you-booking' );
		} else {
			$lines[] = __( 'You have a new booking.', 'mobile-to-you-booking' );
		}

		$lines[] = '';
		/* translators: %s: service name */
		$lines[] = sprintf( __( 'Service: %s', 'mobile-to-you-booking' ), $booking->service_name );
		if ( '' !== $booking->price_label ) {
			/* translators: %s: price */
			$lines[] = sprintf( __( 'Price: %s', 'mobile-to-you-booking' ), $booking->price_label );
		}
		/* translators: 1: date, 2: time */
		$lines[] = sprintf( __( 'When: %1$s at %2$s', 'mobile-to-you-booking' ), MTYOU_Scheduler::date_label( $booking->start_at ), MTYOU_Scheduler::time_label( $booking->start_at ) );
		if ( 'rescheduled' === $event && '' !== $previous_start ) {
			/* translators: 1: date, 2: time */
			$lines[] = sprintf( __( 'Was: %1$s at %2$s', 'mobile-to-you-booking' ), MTYOU_Scheduler::date_label( $previous_start ), MTYOU_Scheduler::time_label( $previous_start ) );
		}
		/* translators: %d: minutes */
		$lines[] = sprintf( __( 'Length: %d minutes', 'mobile-to-you-booking' ), (int) $booking->duration );
		/* translators: %s: address */
		$lines[] = sprintf( __( 'Where: %s', 'mobile-to-you-booking' ), self::where( $booking ) );

		if ( 'owner' === $to ) {
			$lines[] = '';
			/* translators: %s: customer name */
			$lines[] = sprintf( __( 'Customer: %s', 'mobile-to-you-booking' ), $customer->name );
			/* translators: %s: phone */
			$lines[] = sprintf( __( 'Phone: %s', 'mobile-to-you-booking' ), $customer->phone );
			/* translators: %s: email */
			$lines[] = sprintf( __( 'Email: %s', 'mobile-to-you-booking' ), $customer->email );
			$lines[] = '';
			$lines[] = __( 'See your day:', 'mobile-to-you-booking' );
			$lines[] = add_query_arg(
				array(
					'page' => 'mobile-to-you',
					'date' => substr( $booking->start_at, 0, 10 ),
				),
				admin_url( 'admin.php' )
			);
		} elseif ( 'cancelled' !== $event ) {
			$link = self::manage_url( $booking );
			if ( '' !== $link ) {
				$lines[] = '';
				$lines[] = __( 'Need to change or cancel? Use this link:', 'mobile-to-you-booking' );
				$lines[] = $link;
			}
			$lines[] = '';
			$lines[] = __( 'A calendar file is attached so you can add the visit to your calendar.', 'mobile-to-you-booking' );
		}

		if ( 'customer' === $to ) {
			$lines[] = '';
			$lines[] = $business;
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Where the visit happens, as text.
	 *
	 * @param object $booking Booking.
	 * @return string
	 */
	public static function where( $booking ) {
		if ( 'shop' === $booking->location_type ) {
			$shop = trim( MTYOU_Settings::get( 'shop_address' ) . ' ' . MTYOU_Settings::get( 'shop_zip' ) );
			/* translators: %s: shop address */
			return sprintf( __( 'At our shop, %s', 'mobile-to-you-booking' ), $shop );
		}
		$address = trim( $booking->address );
		if ( '' !== $booking->zip && false === strpos( $address, $booking->zip ) ) {
			$address = trim( $address . ' ' . $booking->zip );
		}
		return $address;
	}

	/**
	 * Customer's private link to change or cancel.
	 *
	 * @param object $booking Booking.
	 * @return string
	 */
	public static function manage_url( $booking ) {
		$page = $booking->page_id ? (int) $booking->page_id : (int) get_option( 'mtyou_booking_page' );
		$base = $page && 'publish' === get_post_status( $page ) ? get_permalink( $page ) : '';
		if ( ! $base ) {
			return '';
		}
		return add_query_arg( 'mtyou_manage', $booking->token, $base );
	}

	/**
	 * Build the calendar file.
	 *
	 * @param object $booking  Booking.
	 * @param object $customer Customer.
	 * @param string $to       customer or owner.
	 * @return string
	 */
	public static function ics( $booking, $customer, $to ) {
		$tz    = wp_timezone();
		$start = new DateTimeImmutable( $booking->start_at, $tz );
		$end   = new DateTimeImmutable( $booking->end_at, $tz );
		$utc   = new DateTimeZone( 'UTC' );
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( 'owner' === $to ) {
			/* translators: 1: service name, 2: customer name */
			$summary = sprintf( __( '%1$s: %2$s', 'mobile-to-you-booking' ), $booking->service_name, $customer->name );
			$details = $customer->phone . ' ' . $customer->email;
		} else {
			/* translators: 1: service name, 2: business name */
			$summary = sprintf( __( '%1$s with %2$s', 'mobile-to-you-booking' ), $booking->service_name, MTYOU_Settings::get( 'business_name' ) );
			$details = self::manage_url( $booking );
		}

		$cancelled = 'cancelled' === $booking->status;
		$lines     = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Mobile to You//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:' . ( $cancelled ? 'CANCEL' : 'PUBLISH' ),
			'BEGIN:VEVENT',
			'UID:mtyou-' . (int) $booking->id . '@' . $host,
			'SEQUENCE:' . (int) $booking->ics_sequence,
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . $start->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
			'DTEND:' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
			'SUMMARY:' . self::ics_text( $summary ),
			'LOCATION:' . self::ics_text( self::where( $booking ) ),
			'DESCRIPTION:' . self::ics_text( $details ),
			'STATUS:' . ( $cancelled ? 'CANCELLED' : 'CONFIRMED' ),
			'END:VEVENT',
			'END:VCALENDAR',
		);

		$out = '';
		foreach ( $lines as $line ) {
			$out .= self::fold( $line ) . "\r\n";
		}
		return $out;
	}

	/**
	 * Escape text for a calendar file.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function ics_text( $text ) {
		$text = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), (string) $text );
		return str_replace( array( "\r\n", "\n", "\r" ), '\\n', $text );
	}

	/**
	 * Fold long calendar lines at 75 bytes.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function fold( $line ) {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out   = '';
		$chunk = '';
		$limit = 75;
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			if ( strlen( $chunk . $char ) > $limit ) {
				$out  .= $chunk . "\r\n ";
				$chunk = '';
				$limit = 74;
			}
			$chunk .= $char;
		}
		return $out . $chunk;
	}

	/**
	 * Send one email with the calendar file attached.
	 *
	 * @param string $to       Recipient.
	 * @param string $subject  Subject.
	 * @param string $body     Plain text body.
	 * @param string $ics      Calendar file contents.
	 * @param string $reply_to Reply-To address.
	 */
	private static function mail( $to, $subject, $body, $ics, $reply_to ) {
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		// Attach the calendar file straight from memory. Nothing is written to disk.
		$attach = function ( $phpmailer ) use ( $ics ) {
			$phpmailer->addStringAttachment( $ics, 'appointment.ics', 'base64', 'text/calendar; charset=UTF-8; method=' . ( false !== strpos( $ics, 'METHOD:CANCEL' ) ? 'CANCEL' : 'PUBLISH' ) );
		};
		add_action( 'phpmailer_init', $attach );
		wp_mail( $to, $subject, $body, $headers );
		remove_action( 'phpmailer_init', $attach );
	}
}
