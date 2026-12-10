<?php
/**
 * Service area checks and drive-time-safe time slots.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides where and when a visit can happen.
 */
class MTYOU_Scheduler {

	/**
	 * Check a customer location against the service area.
	 *
	 * Radius, ZIP list and area days can be combined. A place is inside the
	 * general area if any general method matches. Area days add places on their
	 * own days, and on a day that has area-day rules, house calls that day are
	 * only offered inside that day's areas.
	 *
	 * @param array $point Point with lat, lng, zip.
	 * @return array ok, general, days (weekday codes), labels.
	 */
	public static function area_check( $point ) {
		$s          = MTYOU_Settings::get();
		$general    = false;
		$any_method = false;

		if ( ! empty( $s['radius_on'] ) ) {
			$any_method = true;
			$home       = MTYOU_Settings::home_point();
			if ( $home && MTYOU_Geo::miles( $home, $point ) <= (float) $s['radius_miles'] ) {
				$general = true;
			}
		}

		if ( ! empty( $s['ziplist_on'] ) ) {
			$any_method = true;
			if ( in_array( $point['zip'], (array) $s['ziplist'], true ) ) {
				$general = true;
			}
		}

		$days   = array();
		$labels = array();
		if ( ! empty( $s['areadays_on'] ) ) {
			foreach ( (array) $s['areadays'] as $rule ) {
				$any_method = true;
				if ( self::rule_matches( $rule, $point ) ) {
					$days[ $rule['day'] ] = true;
					$labels[]             = sprintf(
						/* translators: 1: weekday plural such as Tuesdays, 2: area name such as Gilbert */
						__( '%1$s in %2$s', 'mobile-to-you-booking' ),
						MTYOU_Settings::weekday_plural( $rule['day'] ),
						$rule['label']
					);
				}
			}
		}

		// No service area set up at all: house calls are offered everywhere.
		if ( ! $any_method ) {
			$general = true;
		}

		return array(
			'ok'      => $general || ! empty( $days ),
			'general' => $general,
			'days'    => array_keys( $days ),
			'labels'  => array_values( array_unique( $labels ) ),
		);
	}

	/**
	 * Whether an area-day rule covers a point.
	 *
	 * @param array $rule  Rule: day, label, zips, center_zip, radius.
	 * @param array $point Point.
	 * @return bool
	 */
	private static function rule_matches( $rule, $point ) {
		if ( in_array( $point['zip'], (array) $rule['zips'], true ) ) {
			return true;
		}
		if ( ! empty( $rule['center_zip'] ) && (float) $rule['radius'] > 0 ) {
			$center = MTYOU_Geo::zip_point( $rule['center_zip'] );
			if ( $center && MTYOU_Geo::miles(
				array(
					'lat' => $center[0],
					'lng' => $center[1],
				),
				$point
			) <= (float) $rule['radius'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Weekday code (mon to sun) for a date.
	 *
	 * @param string $date Date (Y-m-d).
	 * @return string
	 */
	public static function weekday( $date ) {
		return strtolower( gmdate( 'D', strtotime( $date . ' 12:00:00 UTC' ) ) );
	}

	/**
	 * Working hours on a date as minutes after midnight.
	 *
	 * @param string $date Date.
	 * @return array|null array( start, end ) or null when not working.
	 */
	public static function hours( $date ) {
		$hours = MTYOU_Settings::get( 'hours' );
		$day   = self::weekday( $date );
		if ( empty( $hours[ $day ]['on'] ) ) {
			return null;
		}
		$start = self::to_minutes( $hours[ $day ]['start'] );
		$end   = self::to_minutes( $hours[ $day ]['end'] );
		return $end > $start ? array( $start, $end ) : null;
	}

	/**
	 * "08:30" to 510.
	 *
	 * @param string $time Time.
	 * @return int
	 */
	public static function to_minutes( $time ) {
		$parts = explode( ':', (string) $time );
		return (int) $parts[0] * 60 + ( isset( $parts[1] ) ? (int) $parts[1] : 0 );
	}

	/**
	 * Minutes after midnight of a datetime string.
	 *
	 * @param string $datetime Y-m-d H:i:s.
	 * @return int
	 */
	private static function minutes_of( $datetime ) {
		return self::to_minutes( substr( $datetime, 11, 5 ) );
	}

	/**
	 * Current site time.
	 *
	 * @return DateTimeImmutable
	 */
	public static function site_now() {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Whether a date can take this kind of visit.
	 *
	 * @param string     $date Date.
	 * @param string     $mode house or shop.
	 * @param array|null $area Result of area_check for house calls.
	 * @return bool
	 */
	public static function day_allowed( $date, $mode, $area ) {
		if ( null === self::hours( $date ) ) {
			return false;
		}
		$today = self::site_now()->format( 'Y-m-d' );
		$last  = self::site_now()->modify( '+' . (int) MTYOU_Settings::get( 'days_ahead' ) . ' days' )->format( 'Y-m-d' );
		if ( $date < $today || $date > $last ) {
			return false;
		}
		if ( 'house' !== $mode ) {
			return true;
		}
		if ( ! $area || empty( $area['ok'] ) ) {
			return false;
		}
		$day = self::weekday( $date );
		if ( ! empty( MTYOU_Settings::get( 'areadays_on' ) ) ) {
			foreach ( (array) MTYOU_Settings::get( 'areadays' ) as $rule ) {
				if ( $rule['day'] === $day ) {
					// This weekday is an area day: only that day's areas.
					return in_array( $day, $area['days'], true );
				}
			}
		}
		return ! empty( $area['general'] );
	}

	/**
	 * Dates a customer can pick from.
	 *
	 * @param string     $mode house or shop.
	 * @param array|null $area Area check result.
	 * @return array Dates (Y-m-d).
	 */
	public static function available_dates( $mode, $area ) {
		$out   = array();
		$day   = self::site_now();
		$ahead = (int) MTYOU_Settings::get( 'days_ahead' );
		for ( $i = 0; $i <= $ahead; $i++ ) {
			$date = $day->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
			if ( self::day_allowed( $date, $mode, $area ) ) {
				$out[] = $date;
			}
		}
		return $out;
	}

	/**
	 * Drive-time-safe start times for a visit on a date.
	 *
	 * @param string $date       Date (Y-m-d).
	 * @param array  $point      Customer or shop point.
	 * @param int    $duration   Visit length in minutes.
	 * @param int    $exclude_id Booking to ignore (when rescheduling it).
	 * @return array List of slots: start, time, label, best, extra, drive_in.
	 */
	public static function slots( $date, $point, $duration, $exclude_id = 0 ) {
		$hours = self::hours( $date );
		$home  = MTYOU_Settings::home_point();
		if ( null === $hours || null === $home ) {
			return array();
		}
		list( $ws, $we ) = $hours;

		$wrap  = max( 0, (int) MTYOU_Settings::get( 'wrapup_min' ) );
		$step  = max( 5, (int) MTYOU_Settings::get( 'slot_step' ) );
		$early = self::site_now()->modify( '+' . (int) round( (float) MTYOU_Settings::get( 'notice_hours' ) * 60 ) . ' minutes' )->format( 'Y-m-d H:i:s' );

		$events = array();
		$points = array( $home, $point );
		foreach ( MTYOU_Bookings::for_date( $date, $exclude_id ) as $b ) {
			$p        = MTYOU_Bookings::point( $b );
			$points[] = $p;
			$events[] = array(
				'start' => self::minutes_of( $b->start_at ),
				'end'   => self::minutes_of( $b->end_at ),
				'point' => $p,
			);
		}
		MTYOU_Geo::prefetch( $points, $date );

		$candidates = array();
		for ( $t = $ws; $t + $duration <= $we; $t += $step ) {
			$start = $date . ' ' . self::format_minutes( $t ) . ':00';
			if ( $start < $early ) {
				continue;
			}
			$end  = $t + $duration;
			$prev = null;
			$next = null;
			$skip = false;
			foreach ( $events as $e ) {
				if ( $t < $e['end'] && $end > $e['start'] ) {
					$skip = true;
					break;
				}
				if ( $e['end'] <= $t ) {
					$prev = $e;
				} elseif ( null === $next && $e['start'] >= $end ) {
					$next = $e;
				}
			}
			if ( $skip ) {
				continue;
			}

			$from     = $prev ? $prev['point'] : $home;
			$drive_in = MTYOU_Geo::drive_minutes( $from, $point, $date );
			if ( $prev ) {
				$ready = $prev['end'] + ( MTYOU_Geo::same_place( $prev['point'], $point ) ? 0 : $wrap + $drive_in );
			} else {
				$ready = $ws + $drive_in;
			}
			if ( $ready > $t ) {
				continue;
			}

			$idle_after = PHP_INT_MAX;
			$drive_out  = 0;
			if ( $next ) {
				$drive_out = MTYOU_Geo::drive_minutes( $point, $next['point'], $date );
				$leave_by  = $next['start'] - ( MTYOU_Geo::same_place( $point, $next['point'] ) ? 0 : $wrap + $drive_out );
				if ( $end > $leave_by ) {
					continue;
				}
				$idle_after = $leave_by - $end;
			}

			$extra = $drive_in + $drive_out;
			if ( $next ) {
				$extra -= MTYOU_Geo::drive_minutes( $from, $next['point'], $date );
			}

			$candidates[] = array(
				'start'    => $start,
				'time'     => self::format_minutes( $t ),
				'label'    => self::time_label( $start ),
				'best'     => false,
				'extra'    => max( 0, $extra ),
				'idle'     => min( $t - $ready, $idle_after ),
				'drive_in' => $drive_in,
			);
		}

		// "Best fit": the time that adds the least driving and leaves the
		// smallest idle gap, shown only when other visits are already booked.
		if ( ! empty( $events ) && count( $candidates ) > 1 ) {
			$best = 0;
			foreach ( $candidates as $i => $c ) {
				$b = $candidates[ $best ];
				if ( $c['extra'] < $b['extra'] || ( $c['extra'] === $b['extra'] && $c['idle'] < $b['idle'] ) ) {
					$best = $i;
				}
			}
			$candidates[ $best ]['best'] = true;
		}

		return $candidates;
	}

	/**
	 * Whether a start time is one of the offered slots.
	 *
	 * @param string $date       Date.
	 * @param string $time       HH:MM.
	 * @param array  $point      Point.
	 * @param int    $duration   Minutes.
	 * @param int    $exclude_id Booking to ignore.
	 * @return bool
	 */
	public static function slot_available( $date, $time, $point, $duration, $exclude_id = 0 ) {
		foreach ( self::slots( $date, $point, $duration, $exclude_id ) as $slot ) {
			if ( $slot['time'] === $time ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 510 to "08:30".
	 *
	 * @param int $minutes Minutes after midnight.
	 * @return string
	 */
	public static function format_minutes( $minutes ) {
		return sprintf( '%02d:%02d', (int) floor( $minutes / 60 ), $minutes % 60 );
	}

	/**
	 * Display time for a local datetime, using the site's time format.
	 *
	 * @param string $datetime Y-m-d H:i:s.
	 * @return string
	 */
	public static function time_label( $datetime ) {
		$dt = date_create_immutable( $datetime, wp_timezone() );
		return $dt ? wp_date( get_option( 'time_format', 'g:i a' ), $dt->getTimestamp() ) : $datetime;
	}

	/**
	 * Display date for a local date or datetime.
	 *
	 * @param string $datetime Y-m-d or Y-m-d H:i:s.
	 * @param string $format   Optional PHP date format.
	 * @return string
	 */
	public static function date_label( $datetime, $format = '' ) {
		$dt = date_create_immutable( strlen( $datetime ) > 10 ? $datetime : $datetime . ' 12:00:00', wp_timezone() );
		if ( '' === $format ) {
			$format = __( 'l, F j', 'mobile-to-you-booking' );
		}
		return $dt ? wp_date( $format, $dt->getTimestamp() ) : $datetime;
	}
}
