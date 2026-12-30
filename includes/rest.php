<?php
/**
 * Public REST routes used by the booking form.
 *
 * They need no nonce: they act as a visitor, not as the logged-in user, and a nonce would break the form on cached pages.
 *
 * @package EzzClinicBooking
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'ezzbk_register_routes' );

/** Registers the routes. */
function ezzbk_register_routes() {
	register_rest_route(
		'ezz-clinic-booking/v1',
		'/times',
		array(
			'methods'             => 'GET',
			'callback'            => 'ezzbk_rest_times',
			'permission_callback' => '__return_true',
			'args'                => array( 'date' => array( 'required' => true ) ),
		)
	);
	register_rest_route(
		'ezz-clinic-booking/v1',
		'/bookings',
		array(
			'methods'             => 'POST',
			'callback'            => 'ezzbk_rest_create',
			'permission_callback' => '__return_true',
		)
	);
}

/**
 * Returns the free times on a date.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ezzbk_rest_times( $request ) {
	if ( ! ezzbk_parse_date( $request['date'] ) ) {
		return new WP_Error( 'date', 'Invalid date.', array( 'status' => 400 ) );
	}
	$response = rest_ensure_response( array( 'times' => ezzbk_available( $request['date'] ) ) );
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

/**
 * Reads one text value from the request.
 *
 * @param WP_REST_Request $request Request.
 * @param string          $key     Field.
 * @param int             $max     Longest length kept.
 * @return string
 */
function ezzbk_text( $request, $key, $max ) {
	$value = is_scalar( $request[ $key ] ) ? (string) $request[ $key ] : '';
	$value = 'notes' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	return mb_substr( $value, 0, $max );
}

/**
 * Turns a typed phone number into digits, with an optional leading plus.
 *
 * @param string $phone Raw number.
 * @return string Empty if it is not a possible phone number.
 */
function ezzbk_clean_phone( $phone ) {
	$phone  = str_replace( array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ), range( 0, 9 ), $phone );
	$digits = preg_replace( '/[\s().-]/', '', $phone );
	return preg_match( '/^\+?\d{8,15}$/', $digits ) ? $digits : '';
}

/**
 * Saves a booking sent by the form.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ezzbk_rest_create( $request ) {
	// Hidden field that people leave empty and simple bots fill in.
	if ( '' !== ezzbk_text( $request, 'website', 100 ) ) {
		return new WP_Error( 'invalid', 'The request was refused.', array( 'status' => 400 ) );
	}

	$data     = array(
		'name'    => ezzbk_text( $request, 'name', 100 ),
		'phone'   => ezzbk_clean_phone( ezzbk_text( $request, 'phone', 40 ) ),
		'service' => ezzbk_text( $request, 'service', 200 ),
		'date'    => ezzbk_text( $request, 'date', 10 ),
		'time'    => ezzbk_text( $request, 'time', 5 ),
		'notes'   => ezzbk_text( $request, 'notes', 1000 ),
	);
	$services = ezzbk_services();

	if ( '' === $data['name'] ) {
		return new WP_Error( 'name', 'A name is required.', array( 'status' => 400 ) );
	}
	if ( '' === $data['phone'] ) {
		return new WP_Error( 'phone', 'A valid phone number is required.', array( 'status' => 400 ) );
	}
	if ( $services && ! in_array( $data['service'], array_map( 'sanitize_text_field', $services ), true ) ) {
		return new WP_Error( 'service', 'Choose a service from the list.', array( 'status' => 400 ) );
	}
	if ( ! $services ) {
		$data['service'] = '';
	}
	if ( ! ezzbk_parse_date( $data['date'] ) || ! ezzbk_is_time( $data['time'] ) ) {
		return new WP_Error( 'time', 'Choose a date and a time.', array( 'status' => 400 ) );
	}

	/**
	 * Filters how many bookings one address can make in an hour. 0 turns the limit off.
	 * Turn it off or raise it if your server sees every visitor under one proxy address.
	 *
	 * @param int $limit Bookings per hour.
	 */
	$limit = (int) apply_filters( 'ezzbk_hourly_limit', 5 );
	$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key   = 'ezzbk_ip_' . substr( wp_hash( $ip ), 0, 20 );
	$count = (int) get_transient( $key );
	if ( $limit > 0 && $count >= $limit ) {
		return new WP_Error( 'limit', 'Too many bookings. Try again later.', array( 'status' => 429 ) );
	}

	$id = ezzbk_create( $data );
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	return new WP_REST_Response( array( 'ok' => true ), 201 );
}
