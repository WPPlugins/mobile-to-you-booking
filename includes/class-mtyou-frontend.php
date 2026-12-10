<?php
/**
 * Booking form: block and shortcode.
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the booking block and shortcode and renders the form shell.
 */
class MTYOU_Frontend {

	/**
	 * Hook up.
	 */
	public static function init() {
		add_shortcode( 'mobile_to_you', array( __CLASS__, 'render' ) );
		register_block_type( MTYOU_DIR . 'blocks/booking', array( 'render_callback' => array( __CLASS__, 'render_block' ) ) );

		wp_register_style( 'mtyou-booking', MTYOU_URL . 'assets/css/booking.css', array(), MTYOU_VERSION );
		wp_register_script( 'mtyou-booking', MTYOU_URL . 'assets/js/booking.js', array( 'wp-i18n' ), MTYOU_VERSION, true );
		wp_set_script_translations( 'mtyou-booking', 'mobile-to-you-booking' );
	}

	/**
	 * Block render callback.
	 *
	 * @return string
	 */
	public static function render_block() {
		return self::render();
	}

	/**
	 * Render the booking form container. The form itself is built by booking.js.
	 *
	 * @return string
	 */
	public static function render() {
		if ( ! MTYOU_Settings::is_ready() ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<div class="mtyou-notice">' . esc_html__( 'Mobile to You: add your home base ZIP code and at least one service in Mobile to You > Settings to open booking. Only admins see this message.', 'mobile-to-you-booking' ) . '</div>';
			}
			return '<div class="mtyou-notice">' . esc_html__( 'Online booking is not open yet.', 'mobile-to-you-booking' ) . '</div>';
		}

		wp_enqueue_style( 'mtyou-booking' );
		wp_enqueue_script( 'mtyou-booking' );

		$google = MTYOU_Settings::google_enabled();
		if ( $google ) {
			self::enqueue_google( 'mtyou-booking' );
		}

		// Read-only check of the private link from the customer's email.
		$token = isset( $_GET['mtyou_manage'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_GET['mtyou_manage'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Remember the booking page, for the change or cancel link in emails.
		$page_id = is_singular() ? (int) get_queried_object_id() : 0;
		if ( $page_id && (int) get_option( 'mtyou_booking_page' ) !== $page_id ) {
			update_option( 'mtyou_booking_page', $page_id, false );
		}

		$config = array(
			'rest'     => esc_url_raw( rest_url( MTYOU_Rest::NS . '/' ) ),
			'pageId'   => $page_id,
			'google'   => $google,
			'shop'     => MTYOU_Settings::shop_enabled() && count( MTYOU_Settings::services( 'shop' ) ) > 0,
			'house'    => count( MTYOU_Settings::services( 'house' ) ) > 0,
			'shopText' => trim( MTYOU_Settings::get( 'shop_address' ) . ' ' . MTYOU_Settings::get( 'shop_zip' ) ),
			'business' => MTYOU_Settings::get( 'business_name' ),
			'token'    => strlen( $token ) === 32 ? $token : '',
		);

		return sprintf(
			'<div class="mtyou" data-mtyou="%s"><noscript>%s</noscript></div>',
			esc_attr( wp_json_encode( $config ) ),
			esc_html__( 'Please turn on JavaScript to book online.', 'mobile-to-you-booking' )
		);
	}

	/**
	 * Load the Google Maps JavaScript API with the owner's key.
	 *
	 * @param string $handle Script that defines the window.mtyouGoogleReady callback.
	 */
	public static function enqueue_google( $handle ) {
		$url = add_query_arg(
			array(
				'key'       => rawurlencode( trim( MTYOU_Settings::get( 'google_key' ) ) ),
				'v'         => 'weekly',
				'loading'   => 'async',
				'libraries' => 'places',
				'callback'  => 'mtyouGoogleReady',
			),
			'https://maps.googleapis.com/maps/api/js'
		);
		wp_enqueue_script(
			'mtyou-google-maps',
			$url,
			array( $handle ),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google serves its own versions.
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
	}
}
