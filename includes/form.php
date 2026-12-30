<?php
/**
 * The [ezz_booking] shortcode.
 *
 * @package EzzClinicBooking
 */

defined( 'ABSPATH' ) || exit;

add_shortcode( 'ezz_booking', 'ezzbk_shortcode' );
add_action( 'wp_enqueue_scripts', 'ezzbk_register_assets' );

/** Registers the form's assets, and loads the stylesheet early where the shortcode is used. */
function ezzbk_register_assets() {
	wp_register_style( 'ezz-clinic-booking', plugins_url( 'assets/form.css', EZZBK_FILE ), array(), EZZBK_VERSION );
	wp_register_script( 'ezz-clinic-booking', plugins_url( 'assets/form.js', EZZBK_FILE ), array(), EZZBK_VERSION, true );
	$post = get_post();
	if ( is_singular() && $post && has_shortcode( $post->post_content, 'ezz_booking' ) ) {
		wp_enqueue_style( 'ezz-clinic-booking' );
	}
}

/** Passes the texts and addresses to the script. */
function ezzbk_script_data() {
	$data = array(
		'root'   => esc_url_raw( rest_url( 'ezz-clinic-booking/v1/' ) ),
		'locale' => str_replace( '_', '-', determine_locale() ),
		'texts'  => array(
			'loading' => __( 'Loading times…', 'ezz-clinic-booking' ),
			'none'    => __( 'No free times on this day. Choose another date.', 'ezz-clinic-booking' ),
			'sending' => __( 'Sending…', 'ezz-clinic-booking' ),
			'success' => __( 'Your request was sent. The clinic will contact you to confirm the appointment.', 'ezz-clinic-booking' ),
			'name'    => __( 'Write your name.', 'ezz-clinic-booking' ),
			'phone'   => __( 'Write a valid phone number.', 'ezz-clinic-booking' ),
			'service' => __( 'Choose a service.', 'ezz-clinic-booking' ),
			'time'    => __( 'Choose a date and a time.', 'ezz-clinic-booking' ),
			'taken'   => __( 'This time was just booked. Choose another one.', 'ezz-clinic-booking' ),
			'limit'   => __( 'You sent several requests. Try again in an hour or call the clinic.', 'ezz-clinic-booking' ),
			'error'   => __( 'The request was not sent. Check your connection and try again.', 'ezz-clinic-booking' ),
		),
	);
	wp_add_inline_script( 'ezz-clinic-booking', 'window.ezzbk = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
}

/**
 * Prints the booking form.
 *
 * @return string
 */
function ezzbk_shortcode() {
	static $printed = false;

	wp_enqueue_style( 'ezz-clinic-booking' );
	wp_enqueue_script( 'ezz-clinic-booking' );
	if ( ! $printed ) {
		ezzbk_script_data();
		$printed = true;
	}

	$services = ezzbk_services();
	$today    = current_datetime();
	$last     = $today->modify( '+' . (int) ezzbk_settings()['days_ahead'] . ' days' );
	$id       = wp_unique_id( 'ezzbk-' );
	$privacy  = get_privacy_policy_url();

	ob_start();
	?>
	<form class="ezzbk" novalidate>
		<p class="ezzbk__field">
			<label for="<?php echo esc_attr( $id ); ?>-name"><?php esc_html_e( 'Name', 'ezz-clinic-booking' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>-name" name="name" autocomplete="name" maxlength="100" required>
		</p>
		<p class="ezzbk__field">
			<label for="<?php echo esc_attr( $id ); ?>-phone"><?php esc_html_e( 'Phone', 'ezz-clinic-booking' ); ?></label>
			<input type="tel" id="<?php echo esc_attr( $id ); ?>-phone" name="phone" autocomplete="tel" maxlength="40" required>
		</p>
		<?php if ( $services ) : ?>
			<p class="ezzbk__field">
				<label for="<?php echo esc_attr( $id ); ?>-service"><?php esc_html_e( 'Service', 'ezz-clinic-booking' ); ?></label>
				<select id="<?php echo esc_attr( $id ); ?>-service" name="service" required>
					<option value=""><?php esc_html_e( 'Choose a service', 'ezz-clinic-booking' ); ?></option>
					<?php foreach ( $services as $service ) : ?>
						<option value="<?php echo esc_attr( $service ); ?>"><?php echo esc_html( $service ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endif; ?>
		<p class="ezzbk__field">
			<label for="<?php echo esc_attr( $id ); ?>-date"><?php esc_html_e( 'Date', 'ezz-clinic-booking' ); ?></label>
			<input type="date" id="<?php echo esc_attr( $id ); ?>-date" name="date" min="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>" max="<?php echo esc_attr( $last->format( 'Y-m-d' ) ); ?>" required>
		</p>
		<fieldset class="ezzbk__times" hidden>
			<legend><?php esc_html_e( 'Time', 'ezz-clinic-booking' ); ?></legend>
			<p class="ezzbk__hint" role="status"></p>
			<div class="ezzbk__slots"></div>
		</fieldset>
		<p class="ezzbk__field">
			<label for="<?php echo esc_attr( $id ); ?>-notes"><?php esc_html_e( 'Notes (optional)', 'ezz-clinic-booking' ); ?></label>
			<textarea id="<?php echo esc_attr( $id ); ?>-notes" name="notes" rows="3" maxlength="1000"></textarea>
		</p>
		<p class="ezzbk__trap" aria-hidden="true">
			<label for="<?php echo esc_attr( $id ); ?>-website">Website</label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>-website" name="website" tabindex="-1" autocomplete="off">
		</p>
		<?php if ( $privacy ) : ?>
			<p class="ezzbk__privacy"><?php esc_html_e( 'The clinic uses these details to arrange your appointment.', 'ezz-clinic-booking' ); ?> <a href="<?php echo esc_url( $privacy ); ?>"><?php esc_html_e( 'Privacy policy', 'ezz-clinic-booking' ); ?></a></p>
		<?php endif; ?>
		<button type="submit"><?php esc_html_e( 'Request appointment', 'ezz-clinic-booking' ); ?></button>
		<p class="ezzbk__message" role="alert" tabindex="-1"></p>
		<noscript><p><?php esc_html_e( 'Turn on JavaScript to book online, or call the clinic.', 'ezz-clinic-booking' ); ?></p></noscript>
	</form>
	<?php
	return ob_get_clean();
}
