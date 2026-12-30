<?php
/**
 * Removes the settings when the plugin is deleted. Bookings are kept, so patient requests are never lost by accident.
 *
 * @package EzzClinicBooking
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ezzbk_settings' );

$ezzbk_role = get_role( 'administrator' );
if ( $ezzbk_role ) {
	$ezzbk_role->remove_cap( 'manage_ezz_bookings' );
}
