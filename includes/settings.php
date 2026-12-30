<?php
/**
 * Settings: services, working hours and notifications.
 *
 * @package EzzClinicBooking
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', 'ezzbk_register_settings' );
add_action( 'admin_menu', 'ezzbk_settings_menu' );

/**
 * Returns the saved settings merged with the defaults.
 *
 * @return array
 */
function ezzbk_settings() {
	$defaults = array(
		'services'   => '',
		'days'       => array( 0, 1, 2, 3, 4, 6 ), // 0 is Sunday. Friday is off.
		'start'      => '10:00',
		'end'        => '18:00',
		'duration'   => 30,
		'days_ahead' => 30,
		'closed'     => '',
		'email'      => '',
		'keep_days'  => 0,
	);
	return wp_parse_args( (array) get_option( 'ezzbk_settings', array() ), $defaults );
}

/**
 * The services offered, one per line in the settings.
 *
 * @return string[]
 */
function ezzbk_services() {
	return array_values( array_filter( array_map( 'trim', explode( "\n", ezzbk_settings()['services'] ) ), 'strlen' ) );
}

/** Registers the option. */
function ezzbk_register_settings() {
	register_setting(
		'ezzbk',
		'ezzbk_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'ezzbk_sanitize_settings',
		)
	);
}

/**
 * Cleans the submitted settings.
 *
 * @param mixed $input Raw input.
 * @return array
 */
function ezzbk_sanitize_settings( $input ) {
	$old   = ezzbk_settings();
	$input = wp_parse_args( (array) $input, array_merge( $old, array( 'days' => array() ) ) );
	$start = ezzbk_is_time( $input['start'] ) ? $input['start'] : $old['start'];
	$end   = ezzbk_is_time( $input['end'] ) ? $input['end'] : $old['end'];

	if ( $end <= $start ) {
		add_settings_error( 'ezzbk_settings', 'ezzbk_hours', __( 'The closing time must be after the opening time. The hours were not changed.', 'ezz-clinic-booking' ) );
		$start = $old['start'];
		$end   = $old['end'];
	}

	$email = sanitize_email( $input['email'] );
	if ( '' !== trim( $input['email'] ) && '' === $email ) {
		add_settings_error( 'ezzbk_settings', 'ezzbk_email', __( 'The email address is not valid, so it was not changed.', 'ezz-clinic-booking' ) );
		$email = $old['email'];
	}

	preg_match_all( '/\b\d{4}-\d{2}-\d{2}\b/', (string) $input['closed'], $closed );

	return array(
		'services'   => sanitize_textarea_field( $input['services'] ),
		'days'       => array_values( array_intersect( range( 0, 6 ), array_map( 'intval', (array) $input['days'] ) ) ),
		'start'      => $start,
		'end'        => $end,
		'duration'   => min( 240, max( 5, absint( $input['duration'] ) ) ),
		'days_ahead' => min( 365, max( 1, absint( $input['days_ahead'] ) ) ),
		'closed'     => implode( "\n", array_unique( $closed[0] ) ),
		'email'      => $email,
		'keep_days'  => absint( $input['keep_days'] ),
	);
}

/**
 * Whether a value is a time such as 09:30.
 *
 * @param mixed $time Value.
 * @return bool
 */
function ezzbk_is_time( $time ) {
	return is_string( $time ) && 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time );
}

/** Adds the settings page under Bookings. */
function ezzbk_settings_menu() {
	add_submenu_page(
		'edit.php?post_type=' . EZZBK_POST_TYPE,
		__( 'Booking settings', 'ezz-clinic-booking' ),
		__( 'Settings', 'ezz-clinic-booking' ),
		'manage_options',
		'ezzbk-settings',
		'ezzbk_settings_page'
	);
}

/** Prints the settings page. */
function ezzbk_settings_page() {
	global $wp_locale;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = ezzbk_settings();
	settings_errors();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Booking settings', 'ezz-clinic-booking' ); ?></h1>
		<p><?php esc_html_e( 'Put this shortcode in any page to show the booking form:', 'ezz-clinic-booking' ); ?> <code dir="ltr">[ezz_booking]</code></p>
		<p>
			<?php
			/* translators: %s: time zone name */
			echo esc_html( sprintf( __( 'Times use the site time zone: %s.', 'ezz-clinic-booking' ), wp_timezone_string() ) );
			?>
			<a href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>"><?php esc_html_e( 'Change it', 'ezz-clinic-booking' ); ?></a>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'ezzbk' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ezzbk-services"><?php esc_html_e( 'Services', 'ezz-clinic-booking' ); ?></label></th>
					<td>
						<textarea class="large-text" rows="5" id="ezzbk-services" name="ezzbk_settings[services]"><?php echo esc_textarea( $s['services'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One per line. Leave it empty to hide this field from the form.', 'ezz-clinic-booking' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Working days', 'ezz-clinic-booking' ); ?></th>
					<td><fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Working days', 'ezz-clinic-booking' ); ?></legend>
						<?php foreach ( array( 6, 0, 1, 2, 3, 4, 5 ) as $day ) : ?>
							<label><input type="checkbox" name="ezzbk_settings[days][]" value="<?php echo (int) $day; ?>" <?php checked( in_array( $day, array_map( 'intval', $s['days'] ), true ) ); ?>> <?php echo esc_html( $wp_locale->get_weekday( $day ) ); ?></label><br>
						<?php endforeach; ?>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><label for="ezzbk-start"><?php esc_html_e( 'Opens at', 'ezz-clinic-booking' ); ?></label></th>
					<td><input type="time" id="ezzbk-start" name="ezzbk_settings[start]" value="<?php echo esc_attr( $s['start'] ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="ezzbk-end"><?php esc_html_e( 'Closes at', 'ezz-clinic-booking' ); ?></label></th>
					<td><input type="time" id="ezzbk-end" name="ezzbk_settings[end]" value="<?php echo esc_attr( $s['end'] ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="ezzbk-duration"><?php esc_html_e( 'Appointment length in minutes', 'ezz-clinic-booking' ); ?></label></th>
					<td><input type="number" min="5" max="240" class="small-text" id="ezzbk-duration" name="ezzbk_settings[duration]" value="<?php echo esc_attr( $s['duration'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ezzbk-days-ahead"><?php esc_html_e( 'Days open for booking', 'ezz-clinic-booking' ); ?></label></th>
					<td><input type="number" min="1" max="365" class="small-text" id="ezzbk-days-ahead" name="ezzbk_settings[days_ahead]" value="<?php echo esc_attr( $s['days_ahead'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ezzbk-closed"><?php esc_html_e( 'Closed dates', 'ezz-clinic-booking' ); ?></label></th>
					<td>
						<textarea dir="ltr" rows="3" cols="20" id="ezzbk-closed" name="ezzbk_settings[closed]"><?php echo esc_textarea( $s['closed'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Holidays, one per line, written like 2027-01-25.', 'ezz-clinic-booking' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ezzbk-email"><?php esc_html_e( 'Send new requests to', 'ezz-clinic-booking' ); ?></label></th>
					<td>
						<input type="email" dir="ltr" class="regular-text" id="ezzbk-email" name="ezzbk_settings[email]" value="<?php echo esc_attr( $s['email'] ); ?>">
						<p class="description"><?php esc_html_e( 'Leave it empty to send no emails. The email has the time and a link, without patient details.', 'ezz-clinic-booking' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ezzbk-keep-days"><?php esc_html_e( 'Delete old bookings after (days)', 'ezz-clinic-booking' ); ?></label></th>
					<td>
						<input type="number" min="0" class="small-text" id="ezzbk-keep-days" name="ezzbk_settings[keep_days]" value="<?php echo esc_attr( $s['keep_days'] ); ?>">
						<p class="description"><?php esc_html_e( 'Counted from the appointment date. Deletion is permanent. 0 keeps them forever.', 'ezz-clinic-booking' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
