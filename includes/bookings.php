<?php
/**
 * Booking storage and the available times.
 *
 * @package EzzClinicBooking
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'ezzbk_register_post_type' );
add_action( 'ezzbk_cleanup', 'ezzbk_delete_old' );

/**
 * Registers a private post type for bookings.
 * Every capability maps to one of our own, so editors and authors cannot read patient details.
 */
function ezzbk_register_post_type() {
	$caps = array_fill_keys(
		array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts' ),
		EZZBK_CAP
	);

	register_post_type(
		EZZBK_POST_TYPE,
		array(
			'labels'              => array(
				'name'               => __( 'Bookings', 'ezz-clinic-booking' ),
				'singular_name'      => __( 'Booking', 'ezz-clinic-booking' ),
				'edit_item'          => __( 'Booking', 'ezz-clinic-booking' ),
				'search_items'       => __( 'Search by name', 'ezz-clinic-booking' ),
				'not_found'          => __( 'No bookings yet.', 'ezz-clinic-booking' ),
				'not_found_in_trash' => __( 'No bookings in the trash.', 'ezz-clinic-booking' ),
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'can_export'          => false,
			'supports'            => false,
			'menu_icon'           => 'dashicons-calendar-alt',
			'map_meta_cap'        => false,
			'capabilities'        => $caps + array( 'create_posts' => 'do_not_allow' ),
		)
	);
}

/**
 * Booking statuses: key => label.
 *
 * @return array
 */
function ezzbk_statuses() {
	return array(
		'new'       => __( 'New', 'ezz-clinic-booking' ),
		'confirmed' => __( 'Confirmed', 'ezz-clinic-booking' ),
		'done'      => __( 'Completed', 'ezz-clinic-booking' ),
		'cancelled' => __( 'Cancelled', 'ezz-clinic-booking' ),
	);
}

/**
 * Checks a Y-m-d date and returns it as a date object in the site time zone.
 *
 * @param mixed $date Value.
 * @return DateTimeImmutable|null
 */
function ezzbk_parse_date( $date ) {
	if ( ! is_string( $date ) ) {
		return null;
	}
	$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
	return $parsed && $parsed->format( 'Y-m-d' ) === $date ? $parsed : null;
}

/**
 * The times already taken on a date. Cancelled and trashed bookings do not count.
 *
 * @param string $date    Date as Y-m-d.
 * @param int    $exclude Booking ID to ignore.
 * @return array[] Each with start and length, in minutes.
 */
function ezzbk_taken( $date, $exclude = 0 ) {
	$ids   = get_posts(
		array(
			'post_type'        => EZZBK_POST_TYPE,
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'numberposts'      => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'cache_results'    => false,
			'meta_key'         => '_ezzbk_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'       => $date, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	$taken = array();
	foreach ( $ids as $id ) {
		if ( (int) $id !== (int) $exclude && 'cancelled' !== get_post_meta( $id, '_ezzbk_status', true ) ) {
			$taken[] = array(
				'start'  => ezzbk_minutes( get_post_meta( $id, '_ezzbk_time', true ) ),
				'length' => (int) get_post_meta( $id, '_ezzbk_length', true ),
			);
		}
	}
	return $taken;
}

/**
 * The times a visitor can still book on a date.
 *
 * @param string $date Date as Y-m-d.
 * @return string[] Times as H:i.
 */
function ezzbk_available( $date ) {
	$day      = ezzbk_parse_date( $date );
	$settings = ezzbk_settings();
	$now      = current_datetime();
	$today    = $now->setTime( 0, 0 );

	if ( ! $day || $day < $today || $day > $today->modify( '+' . (int) $settings['days_ahead'] . ' days' ) ) {
		return array();
	}
	if ( ! in_array( (int) $day->format( 'w' ), array_map( 'intval', $settings['days'] ), true ) ) {
		return array();
	}
	if ( in_array( $date, explode( "\n", $settings['closed'] ), true ) ) {
		return array();
	}

	$taken  = ezzbk_taken( $date );
	$length = max( 5, (int) $settings['duration'] );
	$end    = ezzbk_minutes( $settings['end'] );
	$times  = array();

	for ( $minute = ezzbk_minutes( $settings['start'] ); $minute + $length <= $end; $minute += $length ) {
		$time = sprintf( '%02d:%02d', intdiv( $minute, 60 ), $minute % 60 );
		if ( $day->setTime( intdiv( $minute, 60 ), $minute % 60 ) <= $now ) {
			continue;
		}
		if ( ! ezzbk_overlaps( $minute, $length, $taken ) ) {
			$times[] = $time;
		}
	}

	/**
	 * Filters the times offered on a date.
	 *
	 * @param string[] $times Times as H:i.
	 * @param string   $date  Date as Y-m-d.
	 */
	return array_values( (array) apply_filters( 'ezzbk_available_times', $times, $date ) );
}

/**
 * Whether an appointment would run into a taken one.
 * Each booking keeps its own length, so this still holds after the length is changed in the settings.
 *
 * @param int     $minute Start, in minutes after midnight.
 * @param int     $length Length in minutes.
 * @param array[] $taken  Taken times from ezzbk_taken().
 * @return bool
 */
function ezzbk_overlaps( $minute, $length, $taken ) {
	foreach ( $taken as $other ) {
		if ( $minute < $other['start'] + $other['length'] && $other['start'] < $minute + $length ) {
			return true;
		}
	}
	return false;
}

/**
 * Converts H:i to minutes after midnight.
 *
 * @param string $time Time.
 * @return int
 */
function ezzbk_minutes( $time ) {
	return 60 * (int) substr( $time, 0, 2 ) + (int) substr( $time, 3, 2 );
}

/**
 * Takes a short lock on a date, so two people cannot book the same time at once.
 *
 * @param string $date Date as Y-m-d.
 * @return bool
 */
function ezzbk_lock( $date ) {
	global $wpdb;
	$name = 'ezzbk_lock_' . $date;
	// Clear a lock left behind by a request that crashed.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", $name, time() - 30 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	for ( $try = 0; $try < 20; $try++ ) {
		$added = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $added ) {
			return true;
		}
		usleep( 100000 );
	}
	return false;
}

/**
 * Releases the lock on a date.
 *
 * @param string $date Date as Y-m-d.
 */
function ezzbk_unlock( $date ) {
	global $wpdb;
	$wpdb->delete( $wpdb->options, array( 'option_name' => 'ezzbk_lock_' . $date ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Saves a booking if the time is still free.
 *
 * @param array $data Clean values: name, phone, service, date, time, notes.
 * @return int|WP_Error Booking ID.
 */
function ezzbk_create( $data ) {
	if ( ! ezzbk_lock( $data['date'] ) ) {
		return new WP_Error( 'busy', 'Please try again.', array( 'status' => 503 ) );
	}

	if ( ! in_array( $data['time'], ezzbk_available( $data['date'] ), true ) ) {
		ezzbk_unlock( $data['date'] );
		return new WP_Error( 'taken', 'This time is not available.', array( 'status' => 409 ) );
	}

	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'   => EZZBK_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $data['name'],
				'meta_input'  => array(
					'_ezzbk_phone'   => $data['phone'],
					'_ezzbk_service' => $data['service'],
					'_ezzbk_date'    => $data['date'],
					'_ezzbk_time'    => $data['time'],
					'_ezzbk_length'  => (int) ezzbk_settings()['duration'],
					'_ezzbk_notes'   => $data['notes'],
					'_ezzbk_status'  => 'new',
				),
			)
		),
		true
	);
	ezzbk_unlock( $data['date'] );

	if ( ! is_wp_error( $id ) ) {
		ezzbk_notify( $id );

		/**
		 * Runs after a booking is saved. Use it to send an SMS, for example.
		 *
		 * @param int   $id   Booking ID.
		 * @param array $data Booking values.
		 */
		do_action( 'ezzbk_created', $id, $data );
	}
	return $id;
}

/**
 * Emails the clinic about a new booking, without patient details.
 *
 * @param int $id Booking ID.
 */
function ezzbk_notify( $id ) {
	$email = ezzbk_settings()['email'];
	if ( '' === $email ) {
		return;
	}
	/* translators: %s: date and time */
	$subject = sprintf( __( 'New booking: %s', 'ezz-clinic-booking' ), ezzbk_when( $id ) );
	$body    = __( 'A new booking request has arrived. Open it here:', 'ezz-clinic-booking' ) . "\n" . admin_url( 'post.php?action=edit&post=' . $id );
	wp_mail( $email, $subject, $body );
}

/**
 * The date and time of a booking in the site's format.
 *
 * @param int $id Booking ID.
 * @return string
 */
function ezzbk_when( $id ) {
	$day = ezzbk_parse_date( get_post_meta( $id, '_ezzbk_date', true ) );
	if ( ! $day ) {
		return '';
	}
	$minutes = ezzbk_minutes( get_post_meta( $id, '_ezzbk_time', true ) );
	$when    = $day->setTime( intdiv( $minutes, 60 ), $minutes % 60 );
	return wp_date( 'l ' . get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $when->getTimestamp() );
}

/** Permanently deletes bookings older than the number of days in the settings. */
function ezzbk_delete_old() {
	$days = (int) ezzbk_settings()['keep_days'];
	if ( $days < 1 ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'   => EZZBK_POST_TYPE,
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
			'numberposts' => 200,
			'fields'      => 'ids',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => '_ezzbk_date',
					'value'   => current_datetime()->modify( '-' . $days . ' days' )->format( 'Y-m-d' ),
					'compare' => '<',
				),
			),
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}
