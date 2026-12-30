<?php
/**
 * The bookings list and the booking screen.
 *
 * @package EzzClinicBooking
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'manage_' . EZZBK_POST_TYPE . '_posts_columns', 'ezzbk_columns' );
add_action( 'manage_' . EZZBK_POST_TYPE . '_posts_custom_column', 'ezzbk_column', 10, 2 );
add_filter( 'manage_edit-' . EZZBK_POST_TYPE . '_sortable_columns', 'ezzbk_sortable' );
add_action( 'restrict_manage_posts', 'ezzbk_status_filter' );
add_action( 'pre_get_posts', 'ezzbk_admin_query' );
add_filter( 'post_row_actions', 'ezzbk_row_actions', 10, 2 );
add_filter( 'bulk_actions-edit-' . EZZBK_POST_TYPE, 'ezzbk_bulk_actions' );
add_action( 'add_meta_boxes_' . EZZBK_POST_TYPE, 'ezzbk_meta_boxes' );
add_action( 'save_post_' . EZZBK_POST_TYPE, 'ezzbk_save' );
add_filter( 'wp_untrash_post_status', 'ezzbk_untrash_status', 10, 3 );
add_action( 'untrashed_post', 'ezzbk_untrashed' );
add_action( 'admin_notices', 'ezzbk_notice' );

/**
 * Columns of the bookings list.
 *
 * @param array $columns Default columns.
 * @return array
 */
function ezzbk_columns( $columns ) {
	return array(
		'cb'            => $columns['cb'],
		'title'         => __( 'Name', 'ezz-clinic-booking' ),
		'ezzbk_when'    => __( 'Appointment', 'ezz-clinic-booking' ),
		'ezzbk_phone'   => __( 'Phone', 'ezz-clinic-booking' ),
		'ezzbk_service' => __( 'Service', 'ezz-clinic-booking' ),
		'ezzbk_status'  => __( 'Status', 'ezz-clinic-booking' ),
	);
}

/**
 * Prints one cell of the bookings list.
 *
 * @param string $column Column key.
 * @param int    $id     Booking ID.
 */
function ezzbk_column( $column, $id ) {
	if ( 'ezzbk_when' === $column ) {
		echo esc_html( ezzbk_when( $id ) );
	} elseif ( 'ezzbk_phone' === $column ) {
		ezzbk_phone_link( $id );
	} elseif ( 'ezzbk_service' === $column ) {
		echo esc_html( get_post_meta( $id, '_ezzbk_service', true ) );
	} elseif ( 'ezzbk_status' === $column ) {
		$statuses = ezzbk_statuses();
		$status   = get_post_meta( $id, '_ezzbk_status', true );
		echo esc_html( isset( $statuses[ $status ] ) ? $statuses[ $status ] : '' );
	}
}

/**
 * Prints the phone number as a link.
 *
 * @param int $id Booking ID.
 */
function ezzbk_phone_link( $id ) {
	$phone = get_post_meta( $id, '_ezzbk_phone', true );
	echo '<a dir="ltr" href="' . esc_url( 'tel:' . $phone, array( 'tel' ) ) . '">' . esc_html( $phone ) . '</a>';
}

/**
 * Lets the list be sorted by appointment.
 *
 * @param array $columns Sortable columns.
 * @return array
 */
function ezzbk_sortable( $columns ) {
	$columns['ezzbk_when'] = 'ezzbk_when';
	return $columns;
}

/**
 * The status chosen above the bookings list.
 *
 * @return string
 */
function ezzbk_chosen_status() {
	$status = isset( $_GET['ezzbk_status'] ) && is_string( $_GET['ezzbk_status'] ) ? sanitize_key( $_GET['ezzbk_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return array_key_exists( $status, ezzbk_statuses() ) ? $status : '';
}

/**
 * Prints the status filter.
 *
 * @param string $post_type Current post type.
 */
function ezzbk_status_filter( $post_type ) {
	if ( EZZBK_POST_TYPE !== $post_type ) {
		return;
	}
	echo '<select name="ezzbk_status" aria-label="' . esc_attr__( 'Status', 'ezz-clinic-booking' ) . '"><option value="">' . esc_html__( 'All statuses', 'ezz-clinic-booking' ) . '</option>';
	foreach ( ezzbk_statuses() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( ezzbk_chosen_status(), $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}

/**
 * Applies the status filter and the appointment order.
 *
 * @param WP_Query $query Query.
 */
function ezzbk_admin_query( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || EZZBK_POST_TYPE !== $query->get( 'post_type' ) ) {
		return;
	}
	$meta = array();
	if ( '' !== ezzbk_chosen_status() ) {
		$meta[] = array(
			'key'   => '_ezzbk_status',
			'value' => ezzbk_chosen_status(),
		);
	}
	if ( 'ezzbk_when' === $query->get( 'orderby' ) ) {
		$order              = 'desc' === strtolower( $query->get( 'order' ) ) ? 'DESC' : 'ASC';
		$meta['ezzbk_date'] = array( 'key' => '_ezzbk_date' );
		$meta['ezzbk_time'] = array( 'key' => '_ezzbk_time' );
		$query->set(
			'orderby',
			array(
				'ezzbk_date' => $order,
				'ezzbk_time' => $order,
			)
		);
	}
	if ( $meta ) {
		$query->set( 'meta_query', $meta );
	}
}

/**
 * Removes Quick Edit, which has nothing useful for bookings.
 *
 * @param array   $actions Row actions.
 * @param WP_Post $post    Row.
 * @return array
 */
function ezzbk_row_actions( $actions, $post ) {
	if ( EZZBK_POST_TYPE === $post->post_type ) {
		unset( $actions['inline hide-if-no-js'] );
	}
	return $actions;
}

/**
 * Removes bulk edit.
 *
 * @param array $actions Bulk actions.
 * @return array
 */
function ezzbk_bulk_actions( $actions ) {
	unset( $actions['edit'] );
	return $actions;
}

/** Replaces the publish box with the booking's own boxes. */
function ezzbk_meta_boxes() {
	remove_meta_box( 'submitdiv', EZZBK_POST_TYPE, 'side' );
	remove_meta_box( 'slugdiv', EZZBK_POST_TYPE, 'normal' );
	add_meta_box( 'ezzbk-details', __( 'Appointment', 'ezz-clinic-booking' ), 'ezzbk_details_box', EZZBK_POST_TYPE, 'normal', 'high' );
	add_meta_box( 'ezzbk-status', __( 'Status', 'ezz-clinic-booking' ), 'ezzbk_status_box', EZZBK_POST_TYPE, 'side', 'high' );
}

/**
 * Prints the booking details.
 *
 * @param WP_Post $post Booking.
 */
function ezzbk_details_box( $post ) {
	$rows = array(
		__( 'Name', 'ezz-clinic-booking' )        => $post->post_title,
		__( 'Appointment', 'ezz-clinic-booking' ) => ezzbk_when( $post->ID ),
		__( 'Service', 'ezz-clinic-booking' )     => get_post_meta( $post->ID, '_ezzbk_service', true ),
		__( 'Notes', 'ezz-clinic-booking' )       => get_post_meta( $post->ID, '_ezzbk_notes', true ),
	);
	echo '<table class="form-table" role="presentation">';
	foreach ( $rows as $label => $value ) {
		if ( '' !== $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
		}
	}
	echo '<tr><th scope="row">' . esc_html__( 'Phone', 'ezz-clinic-booking' ) . '</th><td>';
	ezzbk_phone_link( $post->ID );
	echo '</td></tr></table>';
}

/**
 * Prints the status box.
 *
 * @param WP_Post $post Booking.
 */
function ezzbk_status_box( $post ) {
	$current = get_post_meta( $post->ID, '_ezzbk_status', true );
	wp_nonce_field( 'ezzbk_save', 'ezzbk_nonce' );
	echo '<p><select name="ezzbk_new_status" class="widefat" aria-label="' . esc_attr__( 'Status', 'ezz-clinic-booking' ) . '">';
	foreach ( ezzbk_statuses() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></p><p class="description">' . esc_html__( 'Cancelling a booking opens its time again.', 'ezz-clinic-booking' ) . '</p>';
	submit_button( __( 'Save', 'ezz-clinic-booking' ), 'primary', 'save', false );
	echo ' <a class="submitdelete" href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">' . esc_html__( 'Move to trash', 'ezz-clinic-booking' ) . '</a>';
}

/**
 * Whether another active booking overlaps this one.
 *
 * @param int $id Booking ID.
 * @return bool
 */
function ezzbk_has_clash( $id ) {
	$minute = ezzbk_minutes( get_post_meta( $id, '_ezzbk_time', true ) );
	$length = (int) get_post_meta( $id, '_ezzbk_length', true );
	return ezzbk_overlaps( $minute, $length, ezzbk_taken( get_post_meta( $id, '_ezzbk_date', true ), $id ) );
}

/**
 * Saves the status. A cancelled booking cannot come back if its time was given to someone else.
 *
 * @param int $id Booking ID.
 */
function ezzbk_save( $id ) {
	if ( ! isset( $_POST['ezzbk_nonce'], $_POST['ezzbk_new_status'] ) || ! wp_verify_nonce( sanitize_key( $_POST['ezzbk_nonce'] ), 'ezzbk_save' ) || ! current_user_can( EZZBK_CAP ) ) {
		return;
	}
	$status  = sanitize_key( $_POST['ezzbk_new_status'] );
	$current = get_post_meta( $id, '_ezzbk_status', true );
	if ( ! array_key_exists( $status, ezzbk_statuses() ) || $status === $current ) {
		return;
	}
	if ( 'cancelled' !== $current ) {
		update_post_meta( $id, '_ezzbk_status', $status );
		return;
	}

	$date = get_post_meta( $id, '_ezzbk_date', true );
	$lock = ezzbk_lock( $date );
	if ( ! $lock || ezzbk_has_clash( $id ) ) {
		set_transient( 'ezzbk_clash_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	} else {
		update_post_meta( $id, '_ezzbk_status', $status );
	}
	if ( $lock ) {
		ezzbk_unlock( $date );
	}
}

/**
 * Restores a booking from the trash as it was, instead of as a draft.
 *
 * @param string $status   Status WordPress chose.
 * @param int    $id       Post ID.
 * @param string $previous Status before the trash.
 * @return string
 */
function ezzbk_untrash_status( $status, $id, $previous ) {
	return EZZBK_POST_TYPE === get_post_type( $id ) ? $previous : $status;
}

/**
 * Marks a restored booking as cancelled if its time was given to someone else.
 *
 * @param int $id Post ID.
 */
function ezzbk_untrashed( $id ) {
	if ( EZZBK_POST_TYPE === get_post_type( $id ) && 'cancelled' !== get_post_meta( $id, '_ezzbk_status', true ) && ezzbk_has_clash( $id ) ) {
		update_post_meta( $id, '_ezzbk_status', 'cancelled' );
		set_transient( 'ezzbk_clash_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	}
}

/** Explains why a booking stayed cancelled. */
function ezzbk_notice() {
	$key = 'ezzbk_clash_' . get_current_user_id();
	if ( current_user_can( EZZBK_CAP ) && get_transient( $key ) ) {
		delete_transient( $key );
		echo '<div class="notice notice-error"><p>' . esc_html__( 'This time is now booked by someone else, so the booking stays cancelled.', 'ezz-clinic-booking' ) . '</p></div>';
	}
}
