<?php
/**
 * Owner admin screens.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Today's route, bookings, customers and settings.
 */
class MTYOU_Admin {

	const CAP = 'manage_options';

	/**
	 * Van with a map pin, as SVG paths in a 20x20 box.
	 */
	const ICON_PATHS = '<path fill-rule="evenodd" d="M6 .3a3.6 3.6 0 0 0-3.6 3.6C2.4 6.5 6 9.4 6 9.4s3.6-2.9 3.6-5.5A3.6 3.6 0 0 0 6 .3zm0 5a1.4 1.4 0 1 1 0-2.8 1.4 1.4 0 0 1 0 2.8z"/><path fill-rule="evenodd" d="M10.6 8.2h3.1c.4 0 .7.2.9.5l2.2 3 1.5.6c.5.2.8.6.8 1.1v2.2c0 .4-.3.7-.7.7h-.9a2.6 2.6 0 0 0-5.1 0H8a2.6 2.6 0 0 0-5.1 0h-.8c-.4 0-.7-.3-.7-.7v-4.9c0-.5.4-.9.9-.9h2.6c.9 1 1.6 1.6 1.6 1.6s2.5-2 3.6-3.6l.5.4zm1.2 1.4v2.3h3.6l-1.6-2.3h-2z"/><circle cx="5.45" cy="16.6" r="1.75"/><circle cx="14.4" cy="16.6" r="1.75"/>';

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_mtyou_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_mtyou_cancel', array( __CLASS__, 'cancel_booking' ) );
		add_action( 'admin_post_mtyou_save_customer', array( __CLASS__, 'save_customer' ) );
		add_action( 'admin_post_mtyou_map', array( __CLASS__, 'toggle_map' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MTYOU_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * The icon as a data URI.
	 *
	 * @param string $color Fill color.
	 * @return string
	 */
	public static function icon_uri( $color = 'black' ) {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="' . $color . '">' . self::ICON_PATHS . '</svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Menu icon data URI, as WordPress expects.
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'mobile-to-you-settings' ) ) . '">' . esc_html__( 'Settings', 'mobile-to-you-booking' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin URL for one of our pages.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Mobile to You', 'mobile-to-you-booking' ),
			__( 'Mobile to You', 'mobile-to-you-booking' ),
			self::CAP,
			'mobile-to-you',
			array( __CLASS__, 'page_today' ),
			self::icon_uri(),
			26
		);
		add_submenu_page( 'mobile-to-you', __( "Today's route", 'mobile-to-you-booking' ), __( "Today's route", 'mobile-to-you-booking' ), self::CAP, 'mobile-to-you', array( __CLASS__, 'page_today' ) );
		add_submenu_page( 'mobile-to-you', __( 'Bookings', 'mobile-to-you-booking' ), __( 'Bookings', 'mobile-to-you-booking' ), self::CAP, 'mobile-to-you-bookings', array( __CLASS__, 'page_bookings' ) );
		add_submenu_page( 'mobile-to-you', __( 'Customers', 'mobile-to-you-booking' ), __( 'Customers', 'mobile-to-you-booking' ), self::CAP, 'mobile-to-you-customers', array( __CLASS__, 'page_customers' ) );
		add_submenu_page( 'mobile-to-you', __( 'Settings', 'mobile-to-you-booking' ), __( 'Settings', 'mobile-to-you-booking' ), self::CAP, 'mobile-to-you-settings', array( __CLASS__, 'page_settings' ) );
	}

	/**
	 * Our page slug, if the current screen is one of ours.
	 *
	 * @return string
	 */
	private static function current_page() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 0 === strpos( $page, 'mobile-to-you' ) ? $page : '';
	}

	/**
	 * Body class for our screens, so our styles only apply there.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		return '' !== self::current_page() ? $classes . ' mtyou-screen' : $classes;
	}

	/**
	 * Scripts and styles.
	 */
	public static function assets() {
		$page = self::current_page();
		if ( '' === $page ) {
			return;
		}
		wp_enqueue_style( 'mtyou-admin', MTYOU_URL . 'assets/css/admin.css', array(), MTYOU_VERSION );
		wp_enqueue_script( 'mtyou-admin', MTYOU_URL . 'assets/js/admin.js', array( 'wp-i18n', 'wp-api-fetch' ), MTYOU_VERSION, true );
		wp_set_script_translations( 'mtyou-admin', 'mobile-to-you-booking' );
		wp_add_inline_script(
			'mtyou-admin',
			'window.mtyouAdmin = ' . wp_json_encode(
				array(
					'google' => MTYOU_Settings::google_enabled(),
				)
			) . ';',
			'before'
		);

		$google = MTYOU_Settings::google_enabled();
		if ( 'mobile-to-you' === $page ) {
			if ( $google ) {
				wp_enqueue_script( 'mtyou-route-map', MTYOU_URL . 'assets/js/route-map.js', array( 'mtyou-admin' ), MTYOU_VERSION, true );
			} elseif ( ! empty( MTYOU_Settings::get( 'osm_map' ) ) ) {
				// OpenStreetMap tiles load only after the owner turns the map on.
				wp_enqueue_style( 'mtyou-leaflet', MTYOU_URL . 'assets/vendor/leaflet/leaflet.css', array(), '1.9.4' );
				wp_enqueue_script( 'mtyou-leaflet', MTYOU_URL . 'assets/vendor/leaflet/leaflet.js', array(), '1.9.4', true );
				wp_enqueue_script( 'mtyou-route-map', MTYOU_URL . 'assets/js/route-map.js', array( 'mtyou-admin', 'mtyou-leaflet' ), MTYOU_VERSION, true );
			}
		}
		if ( $google && in_array( $page, array( 'mobile-to-you', 'mobile-to-you-settings' ), true ) ) {
			MTYOU_Frontend::enqueue_google( 'mtyou-admin' );
		}
	}

	/**
	 * Nudge to finish setup.
	 */
	public static function setup_notice() {
		if ( ! current_user_can( self::CAP ) || MTYOU_Settings::is_ready() ) {
			return;
		}
		$page       = self::current_page();
		$on_plugins = function_exists( 'get_current_screen' ) && get_current_screen() && 'plugins' === get_current_screen()->id;
		if ( '' === $page && ! $on_plugins ) {
			return;
		}
		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'Mobile to You is almost ready. Add your home base ZIP code and at least one service, then add the Mobile to You Booking block (or the [mobile_to_you] shortcode) to a page.', 'mobile-to-you-booking' );
		echo ' <a href="' . esc_url( self::url( 'mobile-to-you-settings' ) ) . '">' . esc_html__( 'Finish setup', 'mobile-to-you-booking' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Show a saved or error message from a redirect.
	 */
	private static function messages() {
		$msg = isset( $_GET['mtyou_msg'] ) ? sanitize_key( wp_unslash( $_GET['mtyou_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map = array(
			'saved'     => array( 'good', __( 'Settings saved.', 'mobile-to-you-booking' ) ),
			'badzip'    => array( 'bad', __( "Saved, but we couldn't find that home base ZIP code. Please check it.", 'mobile-to-you-booking' ) ),
			'badshop'   => array( 'bad', __( "Saved, but we couldn't find the shop ZIP code, so shop visits are off until it's fixed.", 'mobile-to-you-booking' ) ),
			'cancelled' => array( 'good', __( 'Booking cancelled.', 'mobile-to-you-booking' ) ),
			'customer'  => array( 'good', __( 'Customer saved.', 'mobile-to-you-booking' ) ),
		);
		if ( isset( $map[ $msg ] ) ) {
			printf( '<div class="mtyou-toast is-%1$s" role="status">%2$s</div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
		}
	}

	/**
	 * Branded page header with the section navigation.
	 *
	 * @param string $active   Active page slug.
	 * @param string $title    Page title.
	 * @param string $subtitle Optional line under the title.
	 */
	private static function header( $active, $title, $subtitle = '' ) {
		$nav  = array(
			'mobile-to-you'           => __( "Today's route", 'mobile-to-you-booking' ),
			'mobile-to-you-bookings'  => __( 'Bookings', 'mobile-to-you-booking' ),
			'mobile-to-you-customers' => __( 'Customers', 'mobile-to-you-booking' ),
			'mobile-to-you-settings'  => __( 'Settings', 'mobile-to-you-booking' ),
		);
		$page = (int) get_option( 'mtyou_booking_page' );
		$link = $page && 'publish' === get_post_status( $page ) ? get_permalink( $page ) : '';
		?>
		<header class="mtyou-hero">
			<div class="mtyou-hero-top">
				<div class="mtyou-brand">
					<span class="mtyou-logo"><img src="<?php echo esc_attr( self::icon_uri( '#ffffff' ) ); ?>" alt="" width="28" height="28"></span>
					<div>
						<p class="mtyou-eyebrow"><?php echo esc_html( MTYOU_Settings::get( 'business_name' ) ? MTYOU_Settings::get( 'business_name' ) : __( 'Mobile to You', 'mobile-to-you-booking' ) ); ?></p>
						<h1 class="mtyou-title"><?php echo esc_html( $title ); ?></h1>
						<?php if ( '' !== $subtitle ) : ?>
							<p class="mtyou-sub"><?php echo esc_html( $subtitle ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( $link ) : ?>
					<a class="mtyou-btn mtyou-btn-ghost" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View booking page', 'mobile-to-you-booking' ); ?></a>
				<?php endif; ?>
			</div>
			<nav class="mtyou-nav" aria-label="<?php esc_attr_e( 'Mobile to You', 'mobile-to-you-booking' ); ?>">
				<?php foreach ( $nav as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $slug ) ); ?>" class="mtyou-nav-item<?php echo $slug === $active ? ' is-on' : ''; ?>"<?php echo $slug === $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</header>
		<hr class="wp-header-end">
		<?php
		self::messages();
	}

	/**
	 * Minutes as "1 hr 15 min".
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	private static function duration( $minutes ) {
		$minutes = (int) $minutes;
		if ( $minutes < 60 ) {
			/* translators: %d: minutes */
			return sprintf( __( '%d min', 'mobile-to-you-booking' ), $minutes );
		}
		$h = (int) floor( $minutes / 60 );
		$m = $minutes % 60;
		/* translators: 1: hours, 2: minutes */
		return $m ? sprintf( __( '%1$d hr %2$d min', 'mobile-to-you-booking' ), $h, $m ) : sprintf( /* translators: %d: hours */ _n( '%d hr', '%d hr', $h, 'mobile-to-you-booking' ), $h );
	}

	/**
	 * Initials for an avatar circle.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function initials( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ) );
		$out   = '';
		foreach ( array_slice( $parts, 0, 2 ) as $part ) {
			$out .= function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1 ) : substr( $part, 0, 1 );
		}
		return strtoupper( '' !== $out ? $out : '?' );
	}

	/* ------------------------------------------------------------------
	 * Today's route
	 * ------------------------------------------------------------------ */

	/**
	 * Today's route page.
	 */
	public static function page_today() {
		$today = MTYOU_Scheduler::site_now()->format( 'Y-m-d' );
		$date  = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : $today; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = $today;
		}
		$prev = gmdate( 'Y-m-d', strtotime( $date . ' 12:00:00 UTC -1 day' ) );
		$next = gmdate( 'Y-m-d', strtotime( $date . ' 12:00:00 UTC +1 day' ) );

		$home     = MTYOU_Settings::home_point();
		$bookings = MTYOU_Bookings::for_date( $date );
		$wrap     = (int) MTYOU_Settings::get( 'wrapup_min' );

		$points = array();
		if ( $home ) {
			$points[] = $home;
		}
		foreach ( $bookings as $b ) {
			$points[] = MTYOU_Bookings::point( $b );
		}
		MTYOU_Geo::prefetch( $points, $date );

		$rows     = array();
		$stops    = array();
		$driving  = 0;
		$leave_by = null;
		$from     = $home;
		$prev_end = null;
		if ( $home ) {
			$stops[] = array(
				'lat'   => $home['lat'],
				'lng'   => $home['lng'],
				'label' => __( 'Home base', 'mobile-to-you-booking' ),
				'num'   => 'H',
			);
		}
		foreach ( $bookings as $i => $b ) {
			$point    = MTYOU_Bookings::point( $b );
			$customer = MTYOU_Bookings::contact( $b );
			$same     = $from && MTYOU_Geo::same_place( $from, $point );
			$drive    = $from ? MTYOU_Geo::drive_minutes( $from, $point, $date ) : 0;
			$driving += $drive;
			$start    = MTYOU_Scheduler::to_minutes( substr( $b->start_at, 11, 5 ) );
			$end      = MTYOU_Scheduler::to_minutes( substr( $b->end_at, 11, 5 ) );
			$late     = 0;
			if ( null === $prev_end ) {
				$leave_by = max( 0, $start - $drive );
			} else {
				$late = max( 0, $prev_end + ( $same ? 0 : $wrap + $drive ) - $start );
			}
			$rows[]   = array(
				'booking'  => $b,
				'customer' => $customer,
				'drive'    => $drive,
				'same'     => $same && null !== $prev_end,
				'late'     => $late,
				'start'    => $start,
				'end'      => $end,
			);
			$stops[]  = array(
				'lat'   => $point['lat'],
				'lng'   => $point['lng'],
				'label' => MTYOU_Scheduler::time_label( $b->start_at ) . ' ' . ( $customer ? $customer->name : '' ),
				'num'   => (string) ( $i + 1 ),
			);
			$from     = $point;
			$prev_end = $end;
		}

		$google   = MTYOU_Settings::google_enabled();
		$source   = MTYOU_Geo::use_google() ? __( 'Drive times from Google, with traffic.', 'mobile-to-you-booking' ) : __( 'Drive times are estimates from ZIP code distance.', 'mobile-to-you-booking' );
		$is_today = $date === $today;

		self::open( 'mobile-to-you' );
		self::header(
			'mobile-to-you',
			MTYOU_Scheduler::date_label( $date, __( 'l, F j', 'mobile-to-you-booking' ) ),
			$is_today ? __( "Today's route, in driving order.", 'mobile-to-you-booking' ) : __( 'Your route for this day, in driving order.', 'mobile-to-you-booking' )
		);
		?>
		<div class="mtyou-toolbar">
			<div class="mtyou-daynav">
				<a class="mtyou-btn mtyou-btn-ghost mtyou-btn-icon" href="<?php echo esc_url( self::url( 'mobile-to-you', array( 'date' => $prev ) ) ); ?>" aria-label="<?php esc_attr_e( 'Previous day', 'mobile-to-you-booking' ); ?>">&lsaquo;</a>
				<?php if ( ! $is_today ) : ?>
					<a class="mtyou-btn mtyou-btn-ghost" href="<?php echo esc_url( self::url( 'mobile-to-you' ) ); ?>"><?php esc_html_e( 'Today', 'mobile-to-you-booking' ); ?></a>
				<?php endif; ?>
				<a class="mtyou-btn mtyou-btn-ghost mtyou-btn-icon" href="<?php echo esc_url( self::url( 'mobile-to-you', array( 'date' => $next ) ) ); ?>" aria-label="<?php esc_attr_e( 'Next day', 'mobile-to-you-booking' ); ?>">&rsaquo;</a>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="mtyou-datejump">
					<input type="hidden" name="page" value="mobile-to-you">
					<label class="screen-reader-text" for="mtyou-date"><?php esc_html_e( 'Go to date', 'mobile-to-you-booking' ); ?></label>
					<input type="date" id="mtyou-date" name="date" value="<?php echo esc_attr( $date ); ?>" class="mtyou-input" onchange="this.form.submit()">
				</form>
			</div>
			<div class="mtyou-stats">
				<div class="mtyou-stat"><span><?php esc_html_e( 'Visits', 'mobile-to-you-booking' ); ?></span><strong><?php echo esc_html( count( $bookings ) ); ?></strong></div>
				<div class="mtyou-stat is-warm"><span><?php esc_html_e( 'Driving', 'mobile-to-you-booking' ); ?></span><strong><?php echo esc_html( self::duration( $driving ) ); ?></strong></div>
				<?php if ( null !== $leave_by ) : ?>
					<div class="mtyou-stat"><span><?php esc_html_e( 'Leave home by', 'mobile-to-you-booking' ); ?></span><strong><?php echo esc_html( MTYOU_Scheduler::time_label( $date . ' ' . MTYOU_Scheduler::format_minutes( $leave_by ) . ':00' ) ); ?></strong></div>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( ! $home ) : ?>
			<div class="mtyou-card mtyou-empty">
				<h2><?php esc_html_e( 'Set your home base first', 'mobile-to-you-booking' ); ?></h2>
				<p><?php esc_html_e( 'Your route starts from your home base ZIP code.', 'mobile-to-you-booking' ); ?></p>
				<a class="mtyou-btn" href="<?php echo esc_url( self::url( 'mobile-to-you-settings' ) ); ?>"><?php esc_html_e( 'Open Settings', 'mobile-to-you-booking' ); ?></a>
			</div>
		<?php else : ?>
			<?php self::timeline( $date, $rows, $wrap ); ?>
			<div class="mtyou-grid">
				<section class="mtyou-card">
					<h2 class="mtyou-card-title"><?php esc_html_e( 'Stops', 'mobile-to-you-booking' ); ?></h2>
					<?php if ( empty( $rows ) ) : ?>
						<div class="mtyou-empty">
							<p><?php esc_html_e( 'No visits booked this day. Enjoy the open road.', 'mobile-to-you-booking' ); ?></p>
						</div>
					<?php else : ?>
						<ol class="mtyou-route">
							<li class="mtyou-route-home">
								<span class="mtyou-dot is-home">H</span>
								<span><?php esc_html_e( 'Leave home base', 'mobile-to-you-booking' ); ?></span>
								<?php if ( null !== $leave_by ) : ?>
									<strong><?php echo esc_html( MTYOU_Scheduler::time_label( $date . ' ' . MTYOU_Scheduler::format_minutes( $leave_by ) . ':00' ) ); ?></strong>
								<?php endif; ?>
							</li>
							<?php foreach ( $rows as $i => $row ) : ?>
								<?php
								$b        = $row['booking'];
								$c        = $row['customer'];
								$where    = MTYOU_Emails::where( $b );
								$maps_url = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $where );
								?>
								<li>
									<div class="mtyou-leg">
										<span class="mtyou-drive-pill<?php echo $row['same'] ? ' is-same' : ''; ?>">
											<?php
											echo esc_html(
												$row['same']
													? __( 'Same address, no drive', 'mobile-to-you-booking' )
													/* translators: %s: duration such as 25 min */
													: sprintf( __( '%s drive', 'mobile-to-you-booking' ), self::duration( $row['drive'] ) )
											);
											?>
										</span>
										<?php if ( $row['late'] > 0 ) : ?>
											<span class="mtyou-badge is-warn"><?php echo esc_html( sprintf( /* translators: %s: duration */ __( 'Tight: about %s short', 'mobile-to-you-booking' ), self::duration( $row['late'] ) ) ); ?></span>
										<?php endif; ?>
									</div>
									<div class="mtyou-stop">
										<span class="mtyou-dot"><?php echo esc_html( $i + 1 ); ?></span>
										<div class="mtyou-stop-main">
											<strong><?php echo esc_html( $c ? $c->name : __( 'Customer', 'mobile-to-you-booking' ) ); ?></strong>
											<span class="mtyou-stop-service"><?php echo esc_html( $b->service_name ); ?><?php echo 'shop' === $b->location_type ? ' &middot; ' . esc_html__( 'At the shop', 'mobile-to-you-booking' ) : ''; ?></span>
											<a href="<?php echo esc_url( $maps_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $where ); ?></a>
											<?php if ( $c ) : ?>
												<span class="mtyou-contact"><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $c->phone ) ); ?>"><?php echo esc_html( $c->phone ); ?></a> <a href="<?php echo esc_url( 'mailto:' . $c->email ); ?>"><?php echo esc_html( $c->email ); ?></a></span>
											<?php endif; ?>
										</div>
										<div class="mtyou-stop-time">
											<strong><?php echo esc_html( MTYOU_Scheduler::time_label( $b->start_at ) ); ?></strong>
											<span><?php echo esc_html( self::duration( $b->duration ) ); ?></span>
										</div>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>
					<p class="mtyou-foot"><?php echo esc_html( $source ); ?></p>
				</section>
				<section class="mtyou-card mtyou-card-map">
					<?php if ( $google || ! empty( MTYOU_Settings::get( 'osm_map' ) ) ) : ?>
						<div id="mtyou-route-map" class="mtyou-map" data-stops="<?php echo esc_attr( wp_json_encode( $stops ) ); ?>" role="img" aria-label="<?php esc_attr_e( "Map of the day's visits in driving order", 'mobile-to-you-booking' ); ?>"></div>
						<div class="mtyou-foot">
							<?php
							if ( $google ) {
								esc_html_e( 'Map by Google. Lines connect the stops in order.', 'mobile-to-you-booking' );
							} else {
								esc_html_e( 'Map by OpenStreetMap. Lines connect the stops in order.', 'mobile-to-you-booking' );
								echo ' ';
								self::map_toggle_button( false );
							}
							?>
						</div>
					<?php else : ?>
						<div class="mtyou-map-off">
							<h2 class="mtyou-card-title"><?php esc_html_e( 'Route map is off', 'mobile-to-you-booking' ); ?></h2>
							<p><?php esc_html_e( 'Turn it on to see your stops on a map. The map images come from OpenStreetMap, so your browser will contact tile.openstreetmap.org, which receives your IP address and the area of the map you are viewing. No booking or customer details are sent.', 'mobile-to-you-booking' ); ?></p>
							<?php self::map_toggle_button( true ); ?>
							<p class="mtyou-foot"><?php esc_html_e( 'You can turn it off again at any time. Adding a Google key in Settings shows Google maps instead.', 'mobile-to-you-booking' ); ?></p>
						</div>
					<?php endif; ?>
				</section>
			</div>
		<?php endif; ?>
		<?php
		self::close();
	}

	/**
	 * Day timeline: visits, drives and wrap-up time across the working day.
	 *
	 * @param string $date Date.
	 * @param array  $rows Route rows.
	 * @param int    $wrap Wrap-up minutes.
	 */
	private static function timeline( $date, $rows, $wrap ) {
		$hours = MTYOU_Scheduler::hours( $date );
		$start = $hours ? $hours[0] : 8 * 60;
		$end   = $hours ? $hours[1] : 17 * 60;
		foreach ( $rows as $row ) {
			$start = min( $start, $row['start'] - $row['drive'] );
			$end   = max( $end, $row['end'] + $wrap );
		}
		$start = (int) floor( max( 0, $start ) / 60 ) * 60;
		$end   = (int) ceil( min( 1440, $end ) / 60 ) * 60;
		$span  = max( 60, $end - $start );
		$pos   = function ( $minutes ) use ( $start, $span ) {
			return round( ( $minutes - $start ) / $span * 100, 3 );
		};
		?>
		<section class="mtyou-card mtyou-timeline-card">
			<div class="mtyou-timeline-head">
				<h2 class="mtyou-card-title"><?php esc_html_e( 'The day at a glance', 'mobile-to-you-booking' ); ?></h2>
				<ul class="mtyou-legend">
					<li><span class="mtyou-key is-visit"></span><?php esc_html_e( 'Visit', 'mobile-to-you-booking' ); ?></li>
					<li><span class="mtyou-key is-drive"></span><?php esc_html_e( 'Driving', 'mobile-to-you-booking' ); ?></li>
					<li><span class="mtyou-key is-wrap"></span><?php esc_html_e( 'Wrap-up', 'mobile-to-you-booking' ); ?></li>
					<li><span class="mtyou-key is-off"></span><?php esc_html_e( 'Outside working hours', 'mobile-to-you-booking' ); ?></li>
				</ul>
			</div>
			<div class="mtyou-timeline">
				<div class="mtyou-tl-track">
					<?php if ( $hours ) : ?>
						<?php if ( $hours[0] > $start ) : ?>
							<span class="mtyou-tl-off" style="left:0;width:<?php echo esc_attr( $pos( $hours[0] ) ); ?>%"></span>
						<?php endif; ?>
						<?php if ( $hours[1] < $end ) : ?>
							<span class="mtyou-tl-off" style="left:<?php echo esc_attr( $pos( $hours[1] ) ); ?>%;right:0"></span>
						<?php endif; ?>
					<?php else : ?>
						<span class="mtyou-tl-off" style="left:0;right:0"></span>
					<?php endif; ?>
					<?php foreach ( $rows as $i => $row ) : ?>
						<?php if ( $row['drive'] > 0 && ! $row['same'] ) : ?>
							<span class="mtyou-tl-drive" style="left:<?php echo esc_attr( $pos( $row['start'] - $row['drive'] ) ); ?>%;width:<?php echo esc_attr( $pos( $start + $row['drive'] ) ); ?>%" title="<?php echo esc_attr( sprintf( /* translators: %s: duration */ __( '%s drive', 'mobile-to-you-booking' ), self::duration( $row['drive'] ) ) ); ?>"></span>
						<?php endif; ?>
						<span class="mtyou-tl-visit" style="left:<?php echo esc_attr( $pos( $row['start'] ) ); ?>%;width:<?php echo esc_attr( $pos( $start + $row['end'] - $row['start'] ) ); ?>%" title="<?php echo esc_attr( MTYOU_Scheduler::time_label( $row['booking']->start_at ) . ', ' . ( $row['customer'] ? $row['customer']->name : '' ) . ', ' . $row['booking']->service_name ); ?>"><?php echo esc_html( $i + 1 ); ?></span>
						<?php
						$next_same = isset( $rows[ $i + 1 ] ) && $rows[ $i + 1 ]['same'];
						if ( $wrap > 0 && ! $next_same ) :
							?>
							<span class="mtyou-tl-wrap" style="left:<?php echo esc_attr( $pos( $row['end'] ) ); ?>%;width:<?php echo esc_attr( $pos( $start + $wrap ) ); ?>%"></span>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<div class="mtyou-tl-ticks" aria-hidden="true">
					<?php for ( $t = $start; $t <= $end; $t += 60 ) : ?>
						<span style="left:<?php echo esc_attr( $pos( $t ) ); ?>%"><?php echo esc_html( wp_date( 'g a', strtotime( '2000-01-01 ' . MTYOU_Scheduler::format_minutes( min( $t, 1439 ) ) . ':00 UTC' ), new DateTimeZone( 'UTC' ) ) ); ?></span>
					<?php endfor; ?>
				</div>
			</div>
			<?php if ( empty( $rows ) ) : ?>
				<p class="mtyou-foot"><?php echo $hours ? esc_html__( 'Nothing booked yet. Open time shows as the empty track.', 'mobile-to-you-booking' ) : esc_html__( 'This is not one of your working days.', 'mobile-to-you-booking' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Form button that turns the OpenStreetMap route map on or off.
	 *
	 * @param bool $on Whether the button turns the map on.
	 */
	private static function map_toggle_button( $on ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mtyou-inline-form">
			<?php wp_nonce_field( 'mtyou_map' ); ?>
			<input type="hidden" name="action" value="mtyou_map">
			<input type="hidden" name="osm_map" value="<?php echo $on ? '1' : '0'; ?>">
			<?php if ( $on ) : ?>
				<button type="submit" class="mtyou-btn"><?php esc_html_e( 'Turn on the map', 'mobile-to-you-booking' ); ?></button>
			<?php else : ?>
				<button type="submit" class="mtyou-linkbtn"><?php esc_html_e( 'Turn the map off', 'mobile-to-you-booking' ); ?></button>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Save the route map choice.
	 */
	public static function toggle_map() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'mobile-to-you-booking' ) );
		}
		check_admin_referer( 'mtyou_map' );
		MTYOU_Settings::update( array( 'osm_map' => empty( $_POST['osm_map'] ) ? 0 : 1 ) );
		wp_safe_redirect( self::url( 'mobile-to-you' ) );
		exit;
	}

	/**
	 * Open our page wrapper.
	 *
	 * @param string $page Page slug.
	 */
	private static function open( $page ) {
		echo '<div class="wrap mtyou-admin mtyou-page-' . esc_attr( $page ) . '">';
	}

	/**
	 * Close our page wrapper.
	 */
	private static function close() {
		echo '</div>';
	}

	/* ------------------------------------------------------------------
	 * Bookings
	 * ------------------------------------------------------------------ */

	/**
	 * Bookings list page.
	 */
	public static function page_bookings() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'upcoming';
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		if ( ! in_array( $view, array( 'upcoming', 'past', 'cancelled' ), true ) ) {
			$view = 'upcoming';
		}
		$per = 25;
		list( $rows, $total ) = MTYOU_Bookings::admin_list( $view, $paged, $per );
		$views = array(
			'upcoming'  => __( 'Upcoming', 'mobile-to-you-booking' ),
			'past'      => __( 'Past', 'mobile-to-you-booking' ),
			'cancelled' => __( 'Cancelled', 'mobile-to-you-booking' ),
		);

		self::open( 'bookings' );
		self::header( 'mobile-to-you-bookings', __( 'Bookings', 'mobile-to-you-booking' ), __( 'Move or cancel visits. Customers get an email when you do.', 'mobile-to-you-booking' ) );
		?>
		<div class="mtyou-toolbar">
			<div class="mtyou-segment" role="group" aria-label="<?php esc_attr_e( 'Show bookings', 'mobile-to-you-booking' ); ?>">
				<?php foreach ( $views as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( 'mobile-to-you-bookings', array( 'view' => $key ) ) ); ?>" class="<?php echo $key === $view ? 'is-on' : ''; ?>"<?php echo $key === $view ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>
			<p class="mtyou-count">
				<?php
				/* translators: %d: number of bookings */
				echo esc_html( sprintf( _n( '%d booking', '%d bookings', $total, 'mobile-to-you-booking' ), $total ) );
				?>
			</p>
		</div>

		<?php if ( empty( $rows ) ) : ?>
			<div class="mtyou-card mtyou-empty">
				<h2><?php esc_html_e( 'Nothing here yet', 'mobile-to-you-booking' ); ?></h2>
				<p><?php echo 'upcoming' === $view ? esc_html__( 'New bookings show up here as soon as customers book.', 'mobile-to-you-booking' ) : esc_html__( 'No bookings in this list.', 'mobile-to-you-booking' ); ?></p>
			</div>
		<?php endif; ?>

		<div class="mtyou-list">
		<?php foreach ( $rows as $b ) : ?>
			<?php $open = 'confirmed' === $b->status && 'past' !== $view; ?>
			<article class="mtyou-card mtyou-booking<?php echo 'cancelled' === $b->status ? ' is-cancelled' : ''; ?>">
				<a class="mtyou-datebox" href="<?php echo esc_url( self::url( 'mobile-to-you', array( 'date' => substr( $b->start_at, 0, 10 ) ) ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: date */ __( 'See the route for %s', 'mobile-to-you-booking' ), MTYOU_Scheduler::date_label( $b->start_at ) ) ); ?>">
					<span><?php echo esc_html( MTYOU_Scheduler::date_label( $b->start_at, 'M' ) ); ?></span>
					<strong><?php echo esc_html( MTYOU_Scheduler::date_label( $b->start_at, 'j' ) ); ?></strong>
					<span><?php echo esc_html( MTYOU_Scheduler::date_label( $b->start_at, 'D' ) ); ?></span>
				</a>
				<div class="mtyou-booking-main">
					<div class="mtyou-booking-top">
						<strong class="mtyou-booking-time"><?php echo esc_html( MTYOU_Scheduler::time_label( $b->start_at ) ); ?></strong>
						<span class="mtyou-booking-service"><?php echo esc_html( $b->service_name ); ?></span>
						<span class="mtyou-badge"><?php echo esc_html( self::duration( $b->duration ) ); ?></span>
						<?php if ( '' !== $b->price_label ) : ?>
							<span class="mtyou-badge"><?php echo esc_html( $b->price_label ); ?></span>
						<?php endif; ?>
						<span class="mtyou-badge <?php echo 'shop' === $b->location_type ? 'is-shop' : 'is-house'; ?>"><?php echo 'shop' === $b->location_type ? esc_html__( 'At the shop', 'mobile-to-you-booking' ) : esc_html__( 'House call', 'mobile-to-you-booking' ); ?></span>
						<?php if ( 'cancelled' === $b->status ) : ?>
							<span class="mtyou-badge is-warn"><?php esc_html_e( 'Cancelled', 'mobile-to-you-booking' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="mtyou-person">
						<span class="mtyou-avatar" aria-hidden="true"><?php echo esc_html( self::initials( (string) $b->customer_name ) ); ?></span>
						<div>
							<strong><?php echo esc_html( (string) $b->customer_name ); ?></strong>
							<span><?php echo esc_html( MTYOU_Emails::where( $b ) ); ?></span>
							<span class="mtyou-contact"><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', (string) $b->customer_phone ) ); ?>"><?php echo esc_html( (string) $b->customer_phone ); ?></a> <a href="<?php echo esc_url( 'mailto:' . $b->customer_email ); ?>"><?php echo esc_html( (string) $b->customer_email ); ?></a></span>
						</div>
					</div>
				</div>
				<?php if ( $open ) : ?>
					<div class="mtyou-booking-actions">
						<button type="button" class="mtyou-btn mtyou-reschedule-toggle" aria-expanded="false" aria-controls="mtyou-rs-<?php echo esc_attr( $b->id ); ?>"><?php esc_html_e( 'Reschedule', 'mobile-to-you-booking' ); ?></button>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mtyou-cancel-form">
							<?php wp_nonce_field( 'mtyou_cancel_' . $b->id ); ?>
							<input type="hidden" name="action" value="mtyou_cancel">
							<input type="hidden" name="booking_id" value="<?php echo esc_attr( $b->id ); ?>">
							<label class="mtyou-check"><input type="checkbox" name="notify" value="1" checked> <?php esc_html_e( 'Email customer', 'mobile-to-you-booking' ); ?></label>
							<button type="submit" class="mtyou-btn mtyou-btn-danger-ghost"><?php esc_html_e( 'Cancel', 'mobile-to-you-booking' ); ?></button>
						</form>
					</div>
					<div class="mtyou-rs" id="mtyou-rs-<?php echo esc_attr( $b->id ); ?>" data-booking="<?php echo esc_attr( $b->id ); ?>" hidden>
						<div class="mtyou-rs-row">
							<label class="mtyou-label" for="mtyou-rs-date-<?php echo esc_attr( $b->id ); ?>"><?php esc_html_e( 'New date', 'mobile-to-you-booking' ); ?></label>
							<input type="date" id="mtyou-rs-date-<?php echo esc_attr( $b->id ); ?>" class="mtyou-input mtyou-rs-date" value="<?php echo esc_attr( substr( $b->start_at, 0, 10 ) ); ?>">
							<button type="button" class="mtyou-btn mtyou-btn-ghost mtyou-rs-load"><?php esc_html_e( 'Show times that fit', 'mobile-to-you-booking' ); ?></button>
						</div>
						<div class="mtyou-rs-slots" aria-live="polite"></div>
						<div class="mtyou-rs-row">
							<label class="mtyou-check"><input type="checkbox" class="mtyou-rs-force"> <?php esc_html_e( 'Any time (skip drive time checks):', 'mobile-to-you-booking' ); ?></label>
							<input type="time" class="mtyou-input mtyou-rs-time" step="300" aria-label="<?php esc_attr_e( 'Any time', 'mobile-to-you-booking' ); ?>">
						</div>
						<div class="mtyou-rs-row">
							<label class="mtyou-check"><input type="checkbox" class="mtyou-rs-notify" checked> <?php esc_html_e( 'Email the customer the new time', 'mobile-to-you-booking' ); ?></label>
							<button type="button" class="mtyou-btn mtyou-rs-save"><?php esc_html_e( 'Save new time', 'mobile-to-you-booking' ); ?></button>
						</div>
						<p class="mtyou-rs-msg" role="status"></p>
					</div>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
		</div>
		<?php
		self::pagination( $total, $per, $paged );
		self::close();
	}

	/**
	 * Simple pagination.
	 *
	 * @param int $total Total rows.
	 * @param int $per   Per page.
	 * @param int $paged Current page.
	 */
	private static function pagination( $total, $per, $paged ) {
		$pages = (int) ceil( $total / $per );
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $paged,
				'total'   => $pages,
			)
		);
		echo '<nav class="mtyou-pages">' . wp_kses_post( $links ) . '</nav>';
	}

	/**
	 * Cancel a booking from the admin.
	 */
	public static function cancel_booking() {
		$id = isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0;
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'mobile-to-you-booking' ) );
		}
		check_admin_referer( 'mtyou_cancel_' . $id );
		$booking = MTYOU_Bookings::get( $id );
		if ( $booking && 'confirmed' === $booking->status ) {
			MTYOU_Bookings::cancel( $booking );
			if ( ! empty( $_POST['notify'] ) ) {
				MTYOU_Emails::send( 'cancelled', $id, array( 'customer' ) );
			}
		}
		wp_safe_redirect( self::url( 'mobile-to-you-bookings', array( 'mtyou_msg' => 'cancelled' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------
	 * Customers
	 * ------------------------------------------------------------------ */

	/**
	 * Customers page.
	 */
	public static function page_customers() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$edit   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		if ( $edit ) {
			self::customer_form( $edit );
			return;
		}

		$per = 25;
		list( $rows, $total ) = MTYOU_Bookings::customer_list( $search, $paged, $per );

		self::open( 'customers' );
		self::header( 'mobile-to-you-customers', __( 'Customers', 'mobile-to-you-booking' ), __( 'Everyone who has booked, with their saved address.', 'mobile-to-you-booking' ) );
		?>
		<div class="mtyou-toolbar">
			<form method="get" class="mtyou-search" role="search">
				<input type="hidden" name="page" value="mobile-to-you-customers">
				<label class="screen-reader-text" for="mtyou-s"><?php esc_html_e( 'Search customers', 'mobile-to-you-booking' ); ?></label>
				<input type="search" id="mtyou-s" name="s" class="mtyou-input" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone or ZIP', 'mobile-to-you-booking' ); ?>">
				<button type="submit" class="mtyou-btn"><?php esc_html_e( 'Search', 'mobile-to-you-booking' ); ?></button>
			</form>
			<p class="mtyou-count">
				<?php
				/* translators: %d: number of customers */
				echo esc_html( sprintf( _n( '%d customer', '%d customers', $total, 'mobile-to-you-booking' ), $total ) );
				?>
			</p>
		</div>

		<?php if ( empty( $rows ) ) : ?>
			<div class="mtyou-card mtyou-empty">
				<h2><?php echo '' !== $search ? esc_html__( 'No matches', 'mobile-to-you-booking' ) : esc_html__( 'No customers yet', 'mobile-to-you-booking' ); ?></h2>
				<p><?php echo '' !== $search ? esc_html__( 'Try a different name, email, phone number or ZIP code.', 'mobile-to-you-booking' ) : esc_html__( 'Customers appear here after their first booking.', 'mobile-to-you-booking' ); ?></p>
			</div>
		<?php else : ?>
			<div class="mtyou-card mtyou-table-card">
				<table class="mtyou-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Customer', 'mobile-to-you-booking' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Saved address', 'mobile-to-you-booking' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Visits', 'mobile-to-you-booking' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last visit', 'mobile-to-you-booking' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Edit', 'mobile-to-you-booking' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $c ) : ?>
						<tr>
							<td>
								<div class="mtyou-person">
									<span class="mtyou-avatar" aria-hidden="true"><?php echo esc_html( self::initials( $c->name ) ); ?></span>
									<div>
										<strong><?php echo esc_html( $c->name ); ?></strong>
										<span class="mtyou-contact"><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $c->phone ) ); ?>"><?php echo esc_html( $c->phone ); ?></a> <a href="<?php echo esc_url( 'mailto:' . $c->email ); ?>"><?php echo esc_html( $c->email ); ?></a></span>
									</div>
								</div>
							</td>
							<td><?php echo esc_html( trim( $c->address . ( '' !== $c->zip && false === strpos( $c->address, $c->zip ) ? ' ' . $c->zip : '' ) ) ); ?></td>
							<td><span class="mtyou-badge"><?php echo esc_html( (int) $c->bookings ); ?></span></td>
							<td><?php echo $c->last_visit ? esc_html( MTYOU_Scheduler::date_label( $c->last_visit, __( 'M j, Y', 'mobile-to-you-booking' ) ) ) : esc_html__( 'None yet', 'mobile-to-you-booking' ); ?></td>
							<td class="mtyou-right"><a class="mtyou-btn mtyou-btn-ghost mtyou-btn-sm" href="<?php echo esc_url( self::url( 'mobile-to-you-customers', array( 'edit' => $c->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'mobile-to-you-booking' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<?php
		self::pagination( $total, $per, $paged );
		self::close();
	}

	/**
	 * Edit one customer.
	 *
	 * @param int $id Customer ID.
	 */
	private static function customer_form( $id ) {
		$c = MTYOU_Bookings::customer( $id );
		self::open( 'customers' );
		if ( ! $c ) {
			self::header( 'mobile-to-you-customers', __( 'Customer not found', 'mobile-to-you-booking' ) );
			self::close();
			return;
		}
		self::header( 'mobile-to-you-customers', $c->name, __( 'Changes apply to future bookings. Existing bookings keep the address they were booked with.', 'mobile-to-you-booking' ) );
		?>
		<p><a class="mtyou-back" href="<?php echo esc_url( self::url( 'mobile-to-you-customers' ) ); ?>">&larr; <?php esc_html_e( 'All customers', 'mobile-to-you-booking' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mtyou_customer_' . $c->id ); ?>
			<input type="hidden" name="action" value="mtyou_save_customer">
			<input type="hidden" name="customer_id" value="<?php echo esc_attr( $c->id ); ?>">
			<section class="mtyou-card mtyou-section">
				<div class="mtyou-section-head">
					<h2><?php esc_html_e( 'Contact details', 'mobile-to-you-booking' ); ?></h2>
				</div>
				<div class="mtyou-fields">
					<?php
					self::text_row( 'c-name', 'name', __( 'Name', 'mobile-to-you-booking' ), $c->name, 'text', 'is-wide' );
					self::text_row( 'c-email', 'email', __( 'Email', 'mobile-to-you-booking' ), $c->email, 'email', 'is-wide' );
					self::text_row( 'c-phone', 'phone', __( 'Phone', 'mobile-to-you-booking' ), $c->phone, 'tel', 'is-mid' );
					self::text_row( 'c-address', 'address', __( 'Street address', 'mobile-to-you-booking' ), $c->address, 'text', 'is-wide' );
					self::text_row( 'c-zip', 'zip', __( 'ZIP code', 'mobile-to-you-booking' ), $c->zip, 'text', 'is-zip' );
					?>
				</div>
			</section>
			<div class="mtyou-savebar"><button type="submit" class="mtyou-btn" id="submit"><?php esc_html_e( 'Save customer', 'mobile-to-you-booking' ); ?></button></div>
		</form>
		<?php
		self::close();
	}

	/**
	 * Save a customer.
	 */
	public static function save_customer() {
		$id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'mobile-to-you-booking' ) );
		}
		check_admin_referer( 'mtyou_customer_' . $id );
		$current = MTYOU_Bookings::customer( $id );
		if ( $current ) {
			$fields = array(
				'name'    => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : $current->name,
				'email'   => isset( $_POST['email'] ) && is_email( sanitize_email( wp_unslash( $_POST['email'] ) ) ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : $current->email,
				'phone'   => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : $current->phone,
				'address' => isset( $_POST['address'] ) ? sanitize_text_field( wp_unslash( $_POST['address'] ) ) : $current->address,
				'zip'     => isset( $_POST['zip'] ) ? MTYOU_Geo::clean_zip( sanitize_text_field( wp_unslash( $_POST['zip'] ) ) ) : $current->zip,
			);
			if ( $fields['address'] !== $current->address || $fields['zip'] !== $current->zip ) {
				$center        = MTYOU_Geo::zip_point( $fields['zip'] );
				$fields['lat'] = $center ? $center[0] : null;
				$fields['lng'] = $center ? $center[1] : null;
			}
			MTYOU_Bookings::update_customer( $id, $fields );
		}
		wp_safe_redirect( self::url( 'mobile-to-you-customers', array( 'mtyou_msg' => 'customer' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------
	 * Form building blocks
	 * ------------------------------------------------------------------ */

	/**
	 * One labelled text field row.
	 *
	 * @param string $id    Input ID.
	 * @param string $name  Input name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $type  Input type.
	 * @param string $size  Width class: is-zip, is-num, is-mid, is-wide.
	 * @param string $help  Optional help text.
	 * @param array  $attrs Extra attributes.
	 * @param string $after Text after the input, such as a unit.
	 */
	private static function text_row( $id, $name, $label, $value, $type = 'text', $size = 'is-wide', $help = '', $attrs = array(), $after = '' ) {
		if ( 'is-zip' === $size ) {
			$attrs = array_merge(
				array(
					'maxlength' => '5',
					'inputmode' => 'numeric',
				),
				$attrs
			);
		}
		?>
		<div class="mtyou-row">
			<label class="mtyou-row-label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="mtyou-row-control">
				<div class="mtyou-inline">
					<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" class="mtyou-input <?php echo esc_attr( $size ); ?>"
					<?php
					foreach ( $attrs as $k => $v ) {
						echo ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
					}
					?>
					>
					<?php if ( '' !== $after ) : ?>
						<span class="mtyou-unit"><?php echo esc_html( $after ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( '' !== $help ) : ?>
					<p class="mtyou-help"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * A switch toggle (a styled checkbox).
	 *
	 * @param string $name    Input name.
	 * @param bool   $checked Whether on.
	 * @param string $label   Label text.
	 * @param string $id      Optional ID.
	 */
	private static function switch_input( $name, $checked, $label, $id = '' ) {
		?>
		<label class="mtyou-switch"<?php echo '' !== $id ? ' for="' . esc_attr( $id ) . '"' : ''; ?>>
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?><?php echo '' !== $id ? ' id="' . esc_attr( $id ) . '"' : ''; ?>>
			<span class="mtyou-switch-ui" aria-hidden="true"></span>
			<span class="mtyou-switch-label"><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	/**
	 * Section card opening.
	 *
	 * @param string $title Title.
	 * @param string $desc  Description.
	 */
	private static function section_open( $title, $desc = '' ) {
		?>
		<section class="mtyou-card mtyou-section">
			<div class="mtyou-section-head">
				<h2><?php echo esc_html( $title ); ?></h2>
				<?php if ( '' !== $desc ) : ?>
					<p><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
			<div class="mtyou-fields">
		<?php
	}

	/**
	 * Section card closing.
	 */
	private static function section_close() {
		echo '</div></section>';
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	/**
	 * Settings tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'setup'    => __( 'Setup', 'mobile-to-you-booking' ),
			'services' => __( 'Services', 'mobile-to-you-booking' ),
			'area'     => __( 'Service area', 'mobile-to-you-booking' ),
			'google'   => __( 'Google Maps', 'mobile-to-you-booking' ),
		);
	}

	/**
	 * Settings page.
	 */
	public static function page_settings() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'setup'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = self::tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'setup';
		}
		$s = MTYOU_Settings::get();

		self::open( 'settings' );
		self::header( 'mobile-to-you-settings', __( 'Settings', 'mobile-to-you-booking' ), __( 'Set it once. The calendar handles the driving math from here.', 'mobile-to-you-booking' ) );
		?>
		<div class="mtyou-toolbar">
			<nav class="mtyou-segment" aria-label="<?php esc_attr_e( 'Settings sections', 'mobile-to-you-booking' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( 'mobile-to-you-settings', array( 'tab' => $key ) ) ); ?>" class="<?php echo $key === $tab ? 'is-on' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mtyou-settings">
			<?php wp_nonce_field( 'mtyou_settings_' . $tab ); ?>
			<input type="hidden" name="action" value="mtyou_save_settings">
			<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php
			switch ( $tab ) {
				case 'services':
					self::tab_services( $s );
					break;
				case 'area':
					self::tab_area( $s );
					break;
				case 'google':
					self::tab_google( $s );
					break;
				default:
					self::tab_setup( $s );
			}
			?>
			<div class="mtyou-savebar"><button type="submit" class="mtyou-btn" id="submit"><?php esc_html_e( 'Save changes', 'mobile-to-you-booking' ); ?></button></div>
		</form>
		<?php
		self::close();
	}

	/**
	 * Setup tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_setup( $s ) {
		$google = MTYOU_Settings::google_enabled();

		self::section_open( __( 'Your business', 'mobile-to-you-booking' ), __( 'Shown in emails and at the top of the booking form.', 'mobile-to-you-booking' ) );
		self::text_row( 'business_name', 'business_name', __( 'Business name', 'mobile-to-you-booking' ), $s['business_name'], 'text', 'is-wide' );
		self::text_row( 'notify_email', 'notify_email', __( 'Send new bookings to', 'mobile-to-you-booking' ), $s['notify_email'], 'email', 'is-wide' );
		self::section_close();

		self::section_open( __( 'Home base', 'mobile-to-you-booking' ), __( 'Where your day starts. Drive time to your first visit is measured from here.', 'mobile-to-you-booking' ) );
		self::text_row( 'home_zip', 'home_zip', __( 'Home base ZIP code', 'mobile-to-you-booking' ), $s['home_zip'], 'text', 'is-zip', '', array( 'required' => 'required' ) );
		if ( $google ) :
			?>
			<div class="mtyou-row">
				<label class="mtyou-row-label" for="home_address"><?php esc_html_e( 'Home base address', 'mobile-to-you-booking' ); ?> <span class="mtyou-optional"><?php esc_html_e( 'Optional', 'mobile-to-you-booking' ); ?></span></label>
				<div class="mtyou-row-control">
					<div class="mtyou-places" data-prefix="home"></div>
					<input type="text" class="mtyou-input is-wide mtyou-place-text" id="home_address" name="home_address" value="<?php echo esc_attr( $s['home_address'] ); ?>" data-prefix="home">
					<input type="hidden" name="home_lat" value="<?php echo esc_attr( $s['home_lat'] ); ?>" class="mtyou-lat" data-prefix="home">
					<input type="hidden" name="home_lng" value="<?php echo esc_attr( $s['home_lng'] ); ?>" class="mtyou-lng" data-prefix="home">
					<p class="mtyou-help"><?php esc_html_e( 'Pick your address from the Google suggestions for exact drive times from home. Never shown to customers.', 'mobile-to-you-booking' ); ?></p>
				</div>
			</div>
			<?php
		endif;
		self::section_close();

		self::section_open( __( 'Shop visits', 'mobile-to-you-booking' ), __( 'If customers can also come to you. Shop visits and house calls share one calendar, with drive times between them.', 'mobile-to-you-booking' ) );
		?>
		<div class="mtyou-row">
			<span class="mtyou-row-label"><?php esc_html_e( 'Shop visits', 'mobile-to-you-booking' ); ?></span>
			<div class="mtyou-row-control"><?php self::switch_input( 'shop_enabled', ! empty( $s['shop_enabled'] ), __( 'Customers can book visits at my shop', 'mobile-to-you-booking' ) ); ?></div>
		</div>
		<div class="mtyou-row">
			<label class="mtyou-row-label" for="shop_address"><?php esc_html_e( 'Shop street address', 'mobile-to-you-booking' ); ?></label>
			<div class="mtyou-row-control">
				<?php if ( $google ) : ?>
					<div class="mtyou-places" data-prefix="shop"></div>
				<?php endif; ?>
				<input type="text" class="mtyou-input is-wide mtyou-place-text" id="shop_address" name="shop_address" value="<?php echo esc_attr( $s['shop_address'] ); ?>" data-prefix="shop">
				<input type="hidden" name="shop_lat" value="<?php echo esc_attr( $s['shop_lat'] ); ?>" class="mtyou-lat" data-prefix="shop">
				<input type="hidden" name="shop_lng" value="<?php echo esc_attr( $s['shop_lng'] ); ?>" class="mtyou-lng" data-prefix="shop">
				<p class="mtyou-help"><?php esc_html_e( 'Shown to customers who book a shop visit.', 'mobile-to-you-booking' ); ?></p>
			</div>
		</div>
		<?php
		self::text_row( 'shop_zip', 'shop_zip', __( 'Shop ZIP code', 'mobile-to-you-booking' ), $s['shop_zip'], 'text', 'is-zip' );
		self::section_close();

		self::section_open( __( 'Working days and hours', 'mobile-to-you-booking' ), __( 'Your day starts when you leave home base. Visits must end by your end time.', 'mobile-to-you-booking' ) );
		?>
		<div class="mtyou-hours">
			<?php foreach ( MTYOU_Settings::weekdays() as $code => $label ) : ?>
				<?php
				$d = isset( $s['hours'][ $code ] ) ? $s['hours'][ $code ] : array(
					'on'    => 0,
					'start' => '08:00',
					'end'   => '17:00',
				);
				?>
				<div class="mtyou-hours-row">
					<?php self::switch_input( 'hours[' . $code . '][on]', ! empty( $d['on'] ), $label ); ?>
					<div class="mtyou-hours-times">
						<input type="time" class="mtyou-input" name="hours[<?php echo esc_attr( $code ); ?>][start]" value="<?php echo esc_attr( $d['start'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: weekday */ __( '%s start', 'mobile-to-you-booking' ), $label ) ); ?>">
						<span><?php esc_html_e( 'to', 'mobile-to-you-booking' ); ?></span>
						<input type="time" class="mtyou-input" name="hours[<?php echo esc_attr( $code ); ?>][end]" value="<?php echo esc_attr( $d['end'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: weekday */ __( '%s end', 'mobile-to-you-booking' ), $label ) ); ?>">
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		self::section_close();

		self::section_open( __( 'Driving', 'mobile-to-you-booking' ), __( 'How drive times are estimated when no Google key is set.', 'mobile-to-you-booking' ) );
		self::text_row(
			'speed_mph',
			'speed_mph',
			__( 'Average driving speed', 'mobile-to-you-booking' ),
			$s['speed_mph'],
			'number',
			'is-num',
			__( '30 mph suits most towns and suburbs.', 'mobile-to-you-booking' ),
			array(
				'min'  => '5',
				'max'  => '80',
				'step' => '1',
			),
			__( 'mph', 'mobile-to-you-booking' )
		);
		self::text_row(
			'road_factor',
			'road_factor',
			__( 'Road factor', 'mobile-to-you-booking' ),
			$s['road_factor'],
			'number',
			'is-num',
			__( 'Roads are longer than a straight line. 1.3 means a 10 mile straight line counts as 13 miles of driving.', 'mobile-to-you-booking' ),
			array(
				'min'  => '1',
				'max'  => '2.5',
				'step' => '0.05',
			)
		);
		self::text_row(
			'wrapup_min',
			'wrapup_min',
			__( 'Wrap-up time after each visit', 'mobile-to-you-booking' ),
			$s['wrapup_min'],
			'number',
			'is-num',
			__( 'Time to pack up before driving on. Skipped when the next visit is at the same address.', 'mobile-to-you-booking' ),
			array(
				'min'  => '0',
				'max'  => '120',
				'step' => '1',
			),
			__( 'minutes', 'mobile-to-you-booking' )
		);
		self::section_close();

		self::section_open( __( 'Booking rules', 'mobile-to-you-booking' ) );
		self::text_row(
			'notice_hours',
			'notice_hours',
			__( 'Minimum notice', 'mobile-to-you-booking' ),
			$s['notice_hours'],
			'number',
			'is-num',
			__( 'Also the cutoff for customers to change or cancel online.', 'mobile-to-you-booking' ),
			array(
				'min'  => '0',
				'max'  => '168',
				'step' => '0.5',
			),
			__( 'hours', 'mobile-to-you-booking' )
		);
		self::text_row(
			'days_ahead',
			'days_ahead',
			__( 'Book up to', 'mobile-to-you-booking' ),
			$s['days_ahead'],
			'number',
			'is-num',
			'',
			array(
				'min'  => '1',
				'max'  => '365',
				'step' => '1',
			),
			__( 'days ahead', 'mobile-to-you-booking' )
		);
		?>
		<div class="mtyou-row">
			<label class="mtyou-row-label" for="slot_step"><?php esc_html_e( 'Offer start times every', 'mobile-to-you-booking' ); ?></label>
			<div class="mtyou-row-control">
				<select id="slot_step" name="slot_step" class="mtyou-input is-mid">
					<?php foreach ( array( 10, 15, 20, 30, 45, 60 ) as $m ) : ?>
						<option value="<?php echo esc_attr( $m ); ?>" <?php selected( (int) $s['slot_step'], $m ); ?>><?php echo esc_html( sprintf( /* translators: %d: minutes */ __( '%d minutes', 'mobile-to-you-booking' ), $m ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<?php
		self::section_close();

		self::section_open( __( 'Route map', 'mobile-to-you-booking' ), __( 'Off by default. When on, the map on Today\'s route loads its images from OpenStreetMap (tile.openstreetmap.org), which receives your IP address and the map area you view. With a Google key, Google maps are used instead.', 'mobile-to-you-booking' ) );
		?>
		<div class="mtyou-row">
			<span class="mtyou-row-label"><?php esc_html_e( 'OpenStreetMap', 'mobile-to-you-booking' ); ?></span>
			<div class="mtyou-row-control"><?php self::switch_input( 'osm_map', ! empty( $s['osm_map'] ), __( 'Show my route on an OpenStreetMap map', 'mobile-to-you-booking' ) ); ?></div>
		</div>
		<?php
		self::section_close();

		self::section_open( __( 'When deleting the plugin', 'mobile-to-you-booking' ) );
		?>
		<div class="mtyou-row">
			<span class="mtyou-row-label"><?php esc_html_e( 'Your data', 'mobile-to-you-booking' ); ?></span>
			<div class="mtyou-row-control"><?php self::switch_input( 'delete_data', ! empty( $s['delete_data'] ), __( 'Delete all bookings, customers and settings when I delete the plugin', 'mobile-to-you-booking' ) ); ?></div>
		</div>
		<?php
		self::section_close();
	}

	/**
	 * Services tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_services( $s ) {
		$services = (array) $s['services'];
		$where    = array(
			'house' => __( 'House call', 'mobile-to-you-booking' ),
			'shop'  => __( 'At the shop', 'mobile-to-you-booking' ),
			'both'  => __( 'Either', 'mobile-to-you-booking' ),
		);
		$desc     = __( 'The price is shown to customers as you type it, for example "$65" or "From $65". No payment is taken.', 'mobile-to-you-booking' );
		if ( empty( $s['shop_enabled'] ) ) {
			$desc .= ' ' . __( 'Shop visits are off in Setup, so only house calls are offered.', 'mobile-to-you-booking' );
		}
		?>
		<section class="mtyou-card mtyou-section">
			<div class="mtyou-section-head">
				<h2><?php esc_html_e( 'Services', 'mobile-to-you-booking' ); ?></h2>
				<p><?php echo esc_html( $desc ); ?></p>
			</div>
			<div class="mtyou-repeat mtyou-services">
				<?php foreach ( $services as $i => $svc ) : ?>
					<?php self::service_row( $i, $svc, $where ); ?>
				<?php endforeach; ?>
			</div>
			<button type="button" class="mtyou-btn mtyou-btn-ghost mtyou-add-row" data-target=".mtyou-services" data-template="mtyou-service-template">+ <?php esc_html_e( 'Add a service', 'mobile-to-you-booking' ); ?></button>
		</section>
		<template id="mtyou-service-template">
			<?php
			self::service_row(
				'__i__',
				array(
					'id'       => 0,
					'name'     => '',
					'duration' => 60,
					'price'    => '',
					'where'    => 'house',
					'active'   => 1,
				),
				$where
			);
			?>
		</template>
		<?php
	}

	/**
	 * One service row.
	 *
	 * @param int|string $i     Row index.
	 * @param array      $svc   Service.
	 * @param array      $where Where options.
	 */
	private static function service_row( $i, $svc, $where ) {
		$n   = 'services[' . $i . ']';
		$uid = 'svc-' . $i;
		?>
		<div class="mtyou-repeat-item mtyou-service-row">
			<input type="hidden" name="<?php echo esc_attr( $n ); ?>[id]" value="<?php echo esc_attr( $svc['id'] ); ?>">
			<div class="mtyou-cell is-grow">
				<label class="mtyou-label" for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Service name', 'mobile-to-you-booking' ); ?></label>
				<input type="text" class="mtyou-input" id="<?php echo esc_attr( $uid ); ?>-name" name="<?php echo esc_attr( $n ); ?>[name]" value="<?php echo esc_attr( $svc['name'] ); ?>">
			</div>
			<div class="mtyou-cell">
				<label class="mtyou-label" for="<?php echo esc_attr( $uid ); ?>-len"><?php esc_html_e( 'Minutes', 'mobile-to-you-booking' ); ?></label>
				<input type="number" class="mtyou-input is-num" id="<?php echo esc_attr( $uid ); ?>-len" min="5" max="720" step="5" name="<?php echo esc_attr( $n ); ?>[duration]" value="<?php echo esc_attr( $svc['duration'] ); ?>">
			</div>
			<div class="mtyou-cell">
				<label class="mtyou-label" for="<?php echo esc_attr( $uid ); ?>-price"><?php esc_html_e( 'Price shown', 'mobile-to-you-booking' ); ?></label>
				<input type="text" class="mtyou-input is-price" id="<?php echo esc_attr( $uid ); ?>-price" name="<?php echo esc_attr( $n ); ?>[price]" value="<?php echo esc_attr( $svc['price'] ); ?>">
			</div>
			<div class="mtyou-cell">
				<label class="mtyou-label" for="<?php echo esc_attr( $uid ); ?>-where"><?php esc_html_e( 'Where', 'mobile-to-you-booking' ); ?></label>
				<select class="mtyou-input" id="<?php echo esc_attr( $uid ); ?>-where" name="<?php echo esc_attr( $n ); ?>[where]">
					<?php foreach ( $where as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $svc['where'], $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="mtyou-cell is-end">
				<?php self::switch_input( $n . '[active]', ! empty( $svc['active'] ), __( 'Bookable', 'mobile-to-you-booking' ) ); ?>
				<button type="button" class="mtyou-remove-row" aria-label="<?php esc_attr_e( 'Remove this service', 'mobile-to-you-booking' ); ?>"><?php esc_html_e( 'Remove', 'mobile-to-you-booking' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Service area tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_area( $s ) {
		?>
		<div class="mtyou-callout">
			<?php esc_html_e( 'Use any combination. A customer is inside your area if a radius or the ZIP list covers them. Area days add places you only visit on certain days, and on an area day, house calls are only offered inside that day\'s areas. If all three are off, you accept house calls anywhere.', 'mobile-to-you-booking' ); ?>
		</div>

		<section class="mtyou-card mtyou-section">
			<div class="mtyou-section-head mtyou-section-head-switch">
				<div>
					<h2><?php esc_html_e( 'Radius around home base', 'mobile-to-you-booking' ); ?></h2>
					<p><?php esc_html_e( 'The simplest setup: everyone within a set distance.', 'mobile-to-you-booking' ); ?></p>
				</div>
				<?php self::switch_input( 'radius_on', ! empty( $s['radius_on'] ), __( 'Use this', 'mobile-to-you-booking' ) ); ?>
			</div>
			<div class="mtyou-fields">
				<?php
				self::text_row(
					'radius_miles',
					'radius_miles',
					__( 'Visit customers within', 'mobile-to-you-booking' ),
					$s['radius_miles'],
					'number',
					'is-num',
					__( 'Measured in a straight line from your home base.', 'mobile-to-you-booking' ),
					array(
						'min'  => '1',
						'max'  => '500',
						'step' => '1',
					),
					__( 'miles', 'mobile-to-you-booking' )
				);
				?>
			</div>
		</section>

		<section class="mtyou-card mtyou-section">
			<div class="mtyou-section-head mtyou-section-head-switch">
				<div>
					<h2><?php esc_html_e( 'ZIP code list', 'mobile-to-you-booking' ); ?></h2>
					<p><?php esc_html_e( 'Exactly the ZIP codes you serve. Separate with commas, spaces or new lines.', 'mobile-to-you-booking' ); ?></p>
				</div>
				<?php self::switch_input( 'ziplist_on', ! empty( $s['ziplist_on'] ), __( 'Use this', 'mobile-to-you-booking' ) ); ?>
			</div>
			<div class="mtyou-fields">
				<label class="screen-reader-text" for="ziplist"><?php esc_html_e( 'ZIP codes', 'mobile-to-you-booking' ); ?></label>
				<textarea id="ziplist" name="ziplist" rows="3" class="mtyou-input mtyou-textarea" placeholder="85201, 85202, 85203"><?php echo esc_textarea( implode( ', ', (array) $s['ziplist'] ) ); ?></textarea>
			</div>
		</section>

		<section class="mtyou-card mtyou-section">
			<div class="mtyou-section-head mtyou-section-head-switch">
				<div>
					<h2><?php esc_html_e( 'Area days', 'mobile-to-you-booking' ); ?></h2>
					<p><?php esc_html_e( 'For example, Tuesdays in Gilbert. Name each area the way customers know it, then list its ZIP codes, a radius around a ZIP code, or both.', 'mobile-to-you-booking' ); ?></p>
				</div>
				<?php self::switch_input( 'areadays_on', ! empty( $s['areadays_on'] ), __( 'Use this', 'mobile-to-you-booking' ) ); ?>
			</div>
			<div class="mtyou-repeat mtyou-areadays">
				<?php foreach ( (array) $s['areadays'] as $i => $rule ) : ?>
					<?php self::areaday_row( $i, $rule ); ?>
				<?php endforeach; ?>
			</div>
			<button type="button" class="mtyou-btn mtyou-btn-ghost mtyou-add-row" data-target=".mtyou-areadays" data-template="mtyou-areaday-template">+ <?php esc_html_e( 'Add an area day', 'mobile-to-you-booking' ); ?></button>
		</section>
		<template id="mtyou-areaday-template">
			<?php
			self::areaday_row(
				'__i__',
				array(
					'day'        => 'tue',
					'label'      => '',
					'zips'       => array(),
					'center_zip' => '',
					'radius'     => '',
				)
			);
			?>
		</template>
		<?php
	}

	/**
	 * One area day row.
	 *
	 * @param int|string $i    Row index.
	 * @param array      $rule Rule.
	 */
	private static function areaday_row( $i, $rule ) {
		$n   = 'areadays[' . $i . ']';
		$uid = 'ad-' . $i;
		?>
		<div class="mtyou-repeat-item mtyou-areaday-row">
			<div class="mtyou-cell">
				<label class="mtyou-label" for="<?php echo esc_attr( $uid ); ?>-day"><?php esc_html_e( 'Day', 'mobile-to-you-booking' ); ?></label>
				<select class="mtyou-input" id="<?php echo esc_attr( $uid ); ?>-day" name="<?php echo esc_attr( $n ); ?>[day]">
					<?php foreach ( MTYOU_Settings::weekdays() as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $rule['day'], $code ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="mtyou-cell">
				<label class="mtyou-label" for="<?php echo esc_attr( $uid ); ?>-label"><?php esc_html_e( 'Area name', 'mobile-to-you-booking' ); ?></label>
				<input type="text" class="mtyou-input" id="<?php echo esc_attr( $uid ); ?>-label" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $rule['label'] ); ?>" placeholder="<?php esc_attr_e( 'Gilbert', 'mobile-to-you-booking' ); ?>">
			</div>
			<div class="mtyou-cell is-grow">
				<label class="mtyou-label" for="<?php echo esc_attr( $uid ); ?>-zips"><?php esc_html_e( 'ZIP codes', 'mobile-to-you-booking' ); ?></label>
				<input type="text" class="mtyou-input" id="<?php echo esc_attr( $uid ); ?>-zips" name="<?php echo esc_attr( $n ); ?>[zips]" value="<?php echo esc_attr( implode( ', ', (array) $rule['zips'] ) ); ?>">
			</div>
			<div class="mtyou-cell">
				<span class="mtyou-label"><?php esc_html_e( 'And/or within', 'mobile-to-you-booking' ); ?></span>
				<div class="mtyou-inline">
					<input type="number" class="mtyou-input is-num" min="0" max="200" step="1" name="<?php echo esc_attr( $n ); ?>[radius]" value="<?php echo esc_attr( $rule['radius'] ); ?>" aria-label="<?php esc_attr_e( 'Miles', 'mobile-to-you-booking' ); ?>">
					<span class="mtyou-unit"><?php esc_html_e( 'mi of', 'mobile-to-you-booking' ); ?></span>
					<input type="text" class="mtyou-input is-zip" maxlength="5" inputmode="numeric" name="<?php echo esc_attr( $n ); ?>[center_zip]" value="<?php echo esc_attr( $rule['center_zip'] ); ?>" placeholder="<?php esc_attr_e( 'ZIP', 'mobile-to-you-booking' ); ?>" aria-label="<?php esc_attr_e( 'Center ZIP code', 'mobile-to-you-booking' ); ?>">
				</div>
			</div>
			<div class="mtyou-cell is-end">
				<button type="button" class="mtyou-remove-row" aria-label="<?php esc_attr_e( 'Remove this area day', 'mobile-to-you-booking' ); ?>"><?php esc_html_e( 'Remove', 'mobile-to-you-booking' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Google tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_google( $s ) {
		$error = get_option( 'mtyou_google_error' );
		?>
		<section class="mtyou-card mtyou-section mtyou-google-intro">
			<div class="mtyou-section-head">
				<h2><?php esc_html_e( 'Optional: exact drive times with Google', 'mobile-to-you-booking' ); ?></h2>
				<p><?php esc_html_e( 'Mobile to You works without Google: drive times are estimated from bundled US ZIP code data, and maps use OpenStreetMap. Add your own Google key and you get:', 'mobile-to-you-booking' ); ?></p>
			</div>
			<ul class="mtyou-perks">
				<li><strong><?php esc_html_e( 'Exact drive times', 'mobile-to-you-booking' ); ?></strong><span><?php esc_html_e( 'Real roads and traffic, from the Routes API.', 'mobile-to-you-booking' ); ?></span></li>
				<li><strong><?php esc_html_e( 'Address autocomplete', 'mobile-to-you-booking' ); ?></strong><span><?php esc_html_e( 'Customers pick their address as they type.', 'mobile-to-you-booking' ); ?></span></li>
				<li><strong><?php esc_html_e( 'Google maps', 'mobile-to-you-booking' ); ?></strong><span><?php esc_html_e( "Your day's route on a Google map.", 'mobile-to-you-booking' ); ?></span></li>
			</ul>
			<p class="mtyou-help"><?php esc_html_e( 'You pay Google directly for what you use.', 'mobile-to-you-booking' ); ?></p>
		</section>

		<?php self::section_open( __( 'Your keys', 'mobile-to-you-booking' ) ); ?>
		<?php
		self::text_row(
			'google_key',
			'google_key',
			__( 'Google Maps API key', 'mobile-to-you-booking' ),
			$s['google_key'],
			'text',
			'is-wide is-code',
			__( 'Used in the browser for address autocomplete and maps. Restrict it to your website.', 'mobile-to-you-booking' ),
			array(
				'autocomplete' => 'off',
				'spellcheck'   => 'false',
			)
		);
		self::text_row(
			'google_server_key',
			'google_server_key',
			__( 'Server key for drive times', 'mobile-to-you-booking' ),
			$s['google_server_key'],
			'text',
			'is-wide is-code',
			__( 'Used by your site to ask the Routes API for drive times. If your browser key is restricted to your website (recommended), drive times need this separate key. Leave blank to use the browser key.', 'mobile-to-you-booking' ),
			array(
				'autocomplete' => 'off',
				'spellcheck'   => 'false',
			)
		);
		?>
		<?php if ( is_array( $error ) && ! empty( $error['message'] ) ) : ?>
			<div class="mtyou-callout is-warn">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: date and time, 2: error message */
						__( 'Last Google error (%1$s): %2$s. Booking keeps working with estimated drive times until this is fixed.', 'mobile-to-you-booking' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $error['time'] ),
						$error['message']
					)
				);
				?>
			</div>
		<?php endif; ?>
		<?php if ( '' !== MTYOU_Settings::google_server_key() ) : ?>
			<div class="mtyou-row">
				<label class="mtyou-row-label" for="mtyou-test-zip"><?php esc_html_e( 'Test drive times', 'mobile-to-you-booking' ); ?></label>
				<div class="mtyou-row-control">
					<div class="mtyou-inline">
						<input type="text" id="mtyou-test-zip" class="mtyou-input is-zip" maxlength="5" inputmode="numeric" placeholder="<?php esc_attr_e( 'ZIP', 'mobile-to-you-booking' ); ?>">
						<button type="button" class="mtyou-btn mtyou-btn-ghost" id="mtyou-test-btn"><?php esc_html_e( 'Test', 'mobile-to-you-booking' ); ?></button>
					</div>
					<p class="mtyou-help" id="mtyou-test-msg" role="status"><?php esc_html_e( 'Checks the drive from your home base to this ZIP code.', 'mobile-to-you-booking' ); ?></p>
				</div>
			</div>
		<?php endif; ?>
		<?php self::section_close(); ?>

		<section class="mtyou-card mtyou-section">
			<div class="mtyou-section-head">
				<h2><?php esc_html_e( 'How to get and restrict your keys', 'mobile-to-you-booking' ); ?></h2>
			</div>
			<ol class="mtyou-steps">
				<li><?php esc_html_e( 'Go to console.cloud.google.com and sign in with your Google account.', 'mobile-to-you-booking' ); ?></li>
				<li><?php esc_html_e( 'Create a project, for example "My booking site". Google asks you to add a billing account before Maps can be used. Google includes a free monthly allowance for each API; check Google Maps Platform pricing for the current amounts.', 'mobile-to-you-booking' ); ?></li>
				<li><?php esc_html_e( 'Open APIs & Services > Library and enable these three: Maps JavaScript API, Places API (New), and Routes API.', 'mobile-to-you-booking' ); ?></li>
				<li><?php esc_html_e( 'Open APIs & Services > Credentials, click Create credentials > API key. This is your browser key.', 'mobile-to-you-booking' ); ?></li>
				<li><?php esc_html_e( 'Edit the browser key. Under Application restrictions choose Websites, and add your site, for example https://example.com/* and https://www.example.com/*. Under API restrictions choose Restrict key and tick Maps JavaScript API and Places API (New). Save, then paste it into "Google Maps API key" above.', 'mobile-to-you-booking' ); ?></li>
				<li><?php esc_html_e( 'Create a second API key for drive times. Under Application restrictions choose IP addresses if your host gives you a fixed server IP, otherwise leave it at None. Under API restrictions choose Restrict key and tick only Routes API. Save, then paste it into "Server key for drive times" above.', 'mobile-to-you-booking' ); ?></li>
				<li><?php esc_html_e( 'Optional but smart: in Billing > Budgets & alerts, set a monthly budget with email alerts, and in APIs & Services you can lower each API\'s daily quota.', 'mobile-to-you-booking' ); ?></li>
				<li><?php esc_html_e( 'Save these settings, then use "Test drive times" above to confirm it works.', 'mobile-to-you-booking' ); ?></li>
			</ol>
		</section>
		<?php
	}


	/**
	 * Save a settings tab.
	 */
	public static function save_settings() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'mobile-to-you-booking' ) );
		}
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'setup';
		check_admin_referer( 'mtyou_settings_' . $tab );

		$msg = 'saved';
		$new = array();

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
		if ( 'setup' === $tab ) {
			$new['business_name'] = isset( $_POST['business_name'] ) ? sanitize_text_field( wp_unslash( $_POST['business_name'] ) ) : '';
			$email                = isset( $_POST['notify_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : '';
			$new['notify_email']  = is_email( $email ) ? $email : get_option( 'admin_email' );

			$new['home_zip']     = isset( $_POST['home_zip'] ) ? MTYOU_Geo::clean_zip( sanitize_text_field( wp_unslash( $_POST['home_zip'] ) ) ) : '';
			$new['home_address'] = isset( $_POST['home_address'] ) ? sanitize_text_field( wp_unslash( $_POST['home_address'] ) ) : MTYOU_Settings::get( 'home_address' );
			$new['home_lat']     = self::coord( isset( $_POST['home_lat'] ) ? wp_unslash( $_POST['home_lat'] ) : '' );
			$new['home_lng']     = self::coord( isset( $_POST['home_lng'] ) ? wp_unslash( $_POST['home_lng'] ) : '' );
			if ( '' === $new['home_address'] ) {
				$new['home_lat'] = '';
				$new['home_lng'] = '';
			}

			$new['shop_enabled'] = empty( $_POST['shop_enabled'] ) ? 0 : 1;
			$new['shop_address'] = isset( $_POST['shop_address'] ) ? sanitize_text_field( wp_unslash( $_POST['shop_address'] ) ) : '';
			$new['shop_zip']     = isset( $_POST['shop_zip'] ) ? MTYOU_Geo::clean_zip( sanitize_text_field( wp_unslash( $_POST['shop_zip'] ) ) ) : '';
			$new['shop_lat']     = self::coord( isset( $_POST['shop_lat'] ) ? wp_unslash( $_POST['shop_lat'] ) : '' );
			$new['shop_lng']     = self::coord( isset( $_POST['shop_lng'] ) ? wp_unslash( $_POST['shop_lng'] ) : '' );
			if ( ! MTYOU_Settings::google_enabled() ) {
				$new['shop_lat'] = '';
				$new['shop_lng'] = '';
			}

			$hours = array();
			$raw   = isset( $_POST['hours'] ) && is_array( $_POST['hours'] ) ? wp_unslash( $_POST['hours'] ) : array();
			foreach ( array_keys( MTYOU_Settings::weekdays() ) as $day ) {
				$row            = isset( $raw[ $day ] ) && is_array( $raw[ $day ] ) ? $raw[ $day ] : array();
				$hours[ $day ] = array(
					'on'    => empty( $row['on'] ) ? 0 : 1,
					'start' => self::hhmm( isset( $row['start'] ) ? $row['start'] : '', '08:00' ),
					'end'   => self::hhmm( isset( $row['end'] ) ? $row['end'] : '', '17:00' ),
				);
			}
			$new['hours'] = $hours;

			$new['speed_mph']    = self::num( isset( $_POST['speed_mph'] ) ? wp_unslash( $_POST['speed_mph'] ) : 30, 5, 80, 30 );
			$new['road_factor']  = self::num( isset( $_POST['road_factor'] ) ? wp_unslash( $_POST['road_factor'] ) : 1.3, 1, 2.5, 1.3 );
			$new['wrapup_min']   = (int) self::num( isset( $_POST['wrapup_min'] ) ? wp_unslash( $_POST['wrapup_min'] ) : 10, 0, 120, 10 );
			$new['notice_hours'] = self::num( isset( $_POST['notice_hours'] ) ? wp_unslash( $_POST['notice_hours'] ) : 2, 0, 168, 2 );
			$new['days_ahead']   = (int) self::num( isset( $_POST['days_ahead'] ) ? wp_unslash( $_POST['days_ahead'] ) : 60, 1, 365, 60 );
			$step                = isset( $_POST['slot_step'] ) ? absint( $_POST['slot_step'] ) : 30;
			$new['slot_step']    = in_array( $step, array( 10, 15, 20, 30, 45, 60 ), true ) ? $step : 30;
			$new['delete_data']  = empty( $_POST['delete_data'] ) ? 0 : 1;
			$new['osm_map']      = empty( $_POST['osm_map'] ) ? 0 : 1;

			if ( '' === $new['home_zip'] || ! MTYOU_Geo::zip_point( $new['home_zip'] ) ) {
				$msg = 'badzip';
			} elseif ( $new['shop_enabled'] && '' === $new['shop_lat'] && ! MTYOU_Geo::zip_point( $new['shop_zip'] ) ) {
				$msg = 'badshop';
			}
		} elseif ( 'services' === $tab ) {
			$next     = (int) MTYOU_Settings::get( 'next_service_id' );
			$services = array();
			$raw      = isset( $_POST['services'] ) && is_array( $_POST['services'] ) ? wp_unslash( $_POST['services'] ) : array();
			foreach ( $raw as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
				if ( '' === $name ) {
					continue;
				}
				$id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
				if ( ! $id ) {
					$id = $next++;
				}
				$where      = isset( $row['where'] ) ? sanitize_key( $row['where'] ) : 'house';
				$services[] = array(
					'id'       => $id,
					'name'     => $name,
					'duration' => (int) self::num( isset( $row['duration'] ) ? $row['duration'] : 60, 5, 720, 60 ),
					'price'    => isset( $row['price'] ) ? sanitize_text_field( $row['price'] ) : '',
					'where'    => in_array( $where, array( 'house', 'shop', 'both' ), true ) ? $where : 'house',
					'active'   => empty( $row['active'] ) ? 0 : 1,
				);
			}
			$new['services']        = $services;
			$new['next_service_id'] = $next;
		} elseif ( 'area' === $tab ) {
			$new['radius_on']    = empty( $_POST['radius_on'] ) ? 0 : 1;
			$new['radius_miles'] = self::num( isset( $_POST['radius_miles'] ) ? wp_unslash( $_POST['radius_miles'] ) : 25, 1, 500, 25 );
			$new['ziplist_on']   = empty( $_POST['ziplist_on'] ) ? 0 : 1;
			$new['ziplist']      = self::zips( isset( $_POST['ziplist'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ziplist'] ) ) : '' );
			$new['areadays_on']  = empty( $_POST['areadays_on'] ) ? 0 : 1;

			$rules = array();
			$raw   = isset( $_POST['areadays'] ) && is_array( $_POST['areadays'] ) ? wp_unslash( $_POST['areadays'] ) : array();
			$days  = array_keys( MTYOU_Settings::weekdays() );
			foreach ( $raw as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$day    = isset( $row['day'] ) ? sanitize_key( $row['day'] ) : '';
				$label  = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
				$zips   = self::zips( isset( $row['zips'] ) ? sanitize_textarea_field( $row['zips'] ) : '' );
				$center = MTYOU_Geo::clean_zip( isset( $row['center_zip'] ) ? sanitize_text_field( $row['center_zip'] ) : '' );
				$radius = self::num( isset( $row['radius'] ) ? $row['radius'] : 0, 0, 200, 0 );
				if ( ! in_array( $day, $days, true ) || ( empty( $zips ) && ( '' === $center || $radius <= 0 ) ) ) {
					continue;
				}
				$rules[] = array(
					'day'        => $day,
					'label'      => '' !== $label ? $label : implode( ', ', array_slice( $zips, 0, 3 ) ),
					'zips'       => $zips,
					'center_zip' => $center,
					'radius'     => $radius > 0 ? $radius : '',
				);
			}
			$new['areadays'] = $rules;
		} elseif ( 'google' === $tab ) {
			$new['google_key']        = isset( $_POST['google_key'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_POST['google_key'] ) ) ) : '';
			$new['google_server_key'] = isset( $_POST['google_server_key'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_POST['google_server_key'] ) ) ) : '';
			if ( '' === $new['google_key'] ) {
				// Without a browser key, saved coordinates from autocomplete no longer apply.
				$new['home_lat'] = '';
				$new['home_lng'] = '';
				$new['shop_lat'] = '';
				$new['shop_lng'] = '';
			}
			delete_option( 'mtyou_google_error' );
			delete_transient( 'mtyou_google_pause' );
		}
		// phpcs:enable

		MTYOU_Settings::update( $new );

		wp_safe_redirect(
			self::url(
				'mobile-to-you-settings',
				array(
					'tab'       => $tab,
					'mtyou_msg' => $msg,
				)
			)
		);
		exit;
	}

	/**
	 * Clean a coordinate.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function coord( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return is_numeric( $value ) && abs( (float) $value ) <= 180 ? (string) round( (float) $value, 6 ) : '';
	}

	/**
	 * Clean a HH:MM time.
	 *
	 * @param mixed  $value   Value.
	 * @param string $default Fallback.
	 * @return string
	 */
	private static function hhmm( $value, $default ) {
		$value = is_scalar( $value ) ? substr( trim( (string) $value ), 0, 5 ) : '';
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $default;
	}

	/**
	 * Clamp a number.
	 *
	 * @param mixed $value   Value.
	 * @param float $min     Minimum.
	 * @param float $max     Maximum.
	 * @param float $default Fallback.
	 * @return float|int
	 */
	private static function num( $value, $min, $max, $default ) {
		if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return $default;
		}
		$n = min( $max, max( $min, (float) $value ) );
		return floor( $n ) === $n ? (int) $n : round( $n, 2 );
	}

	/**
	 * Parse a list of ZIP codes.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	private static function zips( $text ) {
		preg_match_all( '/\b\d{5}\b/', (string) $text, $m );
		return array_values( array_unique( $m[0] ) );
	}
}
