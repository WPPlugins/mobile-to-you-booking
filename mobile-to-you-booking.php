<?php
/**
 * Plugin Name:       Mobile to You – Booking for Businesses That Come to You
 * Description:       Booking for mobile businesses. Customers enter their address first and only see times you can actually drive to.
 * Version:           1.0.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Dmitry Alexander
 * Author URI:        https://oiopublisher.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mobile-to-you-booking
 *
 * @package MobileToYou
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MTYOU_VERSION', '1.0.4' );
define( 'MTYOU_DB_VERSION', '2' );
define( 'MTYOU_FILE', __FILE__ );
define( 'MTYOU_DIR', plugin_dir_path( __FILE__ ) );
define( 'MTYOU_URL', plugin_dir_url( __FILE__ ) );

require_once MTYOU_DIR . 'includes/class-mtyou-settings.php';
require_once MTYOU_DIR . 'includes/class-mtyou-install.php';
require_once MTYOU_DIR . 'includes/class-mtyou-geo.php';
require_once MTYOU_DIR . 'includes/class-mtyou-bookings.php';
require_once MTYOU_DIR . 'includes/class-mtyou-scheduler.php';
require_once MTYOU_DIR . 'includes/class-mtyou-emails.php';
require_once MTYOU_DIR . 'includes/class-mtyou-rest.php';
require_once MTYOU_DIR . 'includes/class-mtyou-frontend.php';
require_once MTYOU_DIR . 'includes/class-mtyou-admin.php';

register_activation_hook( __FILE__, array( 'MTYOU_Install', 'activate' ) );

add_action( 'plugins_loaded', array( 'MTYOU_Install', 'maybe_upgrade' ) );
add_action( 'rest_api_init', array( 'MTYOU_Rest', 'register_routes' ) );
add_action( 'init', array( 'MTYOU_Frontend', 'init' ) );

if ( is_admin() ) {
	MTYOU_Admin::init();
}
