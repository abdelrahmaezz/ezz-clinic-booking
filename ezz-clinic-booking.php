<?php
/**
 * Plugin Name:       Ezz Clinic Booking
 * Plugin URI:        https://github.com/abdelrahmaezz/ezz-clinic-booking
 * Description:       A simple appointment form for clinics. Requests are saved in the dashboard, and a booked time cannot be booked twice.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Abdelrahman Ezz
 * Author URI:        https://abdelrahman-ezz.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ezz-clinic-booking
 * Domain Path:       /languages
 *
 * @package EzzClinicBooking
 */

defined( 'ABSPATH' ) || exit;

define( 'EZZBK_VERSION', '1.0.0' );
define( 'EZZBK_FILE', __FILE__ );
define( 'EZZBK_POST_TYPE', 'ezz_booking' );
define( 'EZZBK_CAP', 'manage_ezz_bookings' );

require __DIR__ . '/includes/settings.php';
require __DIR__ . '/includes/bookings.php';
require __DIR__ . '/includes/rest.php';
require __DIR__ . '/includes/form.php';
require __DIR__ . '/includes/admin.php';

add_action( 'init', 'ezzbk_load_textdomain', 5 );
register_activation_hook( __FILE__, 'ezzbk_activate' );
register_deactivation_hook( __FILE__, 'ezzbk_deactivate' );

/** Loads the translations. */
function ezzbk_load_textdomain() {
	load_plugin_textdomain( 'ezz-clinic-booking', false, dirname( plugin_basename( EZZBK_FILE ) ) . '/languages' );
}

/** Lets administrators see bookings and schedules the clean-up of old ones. */
function ezzbk_activate() {
	$role = get_role( 'administrator' );
	if ( $role ) {
		$role->add_cap( EZZBK_CAP );
	}
	if ( ! wp_next_scheduled( 'ezzbk_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ezzbk_cleanup' );
	}
}

/** Stops the scheduled clean-up. */
function ezzbk_deactivate() {
	wp_clear_scheduled_hook( 'ezzbk_cleanup' );
}
