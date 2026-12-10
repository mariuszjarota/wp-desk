<?php
/**
 * Ticket model. A ticket is a private post (wpdesk_ticket); every message in its
 * conversation is a child post (wpdesk_msg) with a direction: in, out or note.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wpdesk_statuses() {
	return array(
		'new'     => __( 'New', 'wp-desk' ),
		'open'    => __( 'Open', 'wp-desk' ),
		'pending' => __( 'Pending', 'wp-desk' ),
		'solved'  => __( 'Solved', 'wp-desk' ),
	);
}

add_action(
	'init',
	function () {
		foreach ( array( 'wpdesk_ticket', 'wpdesk_msg' ) as $type ) {
			if ( post_type_exists( $type ) ) {
				continue;
			}
			register_post_type(
				$type,
				array(
					'labels'            => array( 'name' => 'wpdesk_ticket' === $type ? __( 'Tickets', 'wp-desk' ) : __( 'Messages', 'wp-desk' ) ),
					'public'            => false,
					'show_ui'           => false,
					'show_in_menu'      => false,
					'show_in_rest'      => false,
					'rewrite'           => false,
					'query_var'         => false,
					'supports'          => array( 'title', 'editor' ),
					'can_export'        => true,
				)
			);
		}
	}
);

function wpdesk_next_number() {
	$n = (int) get_option( 'wpdesk_seq', 1000 ) + 1;
	update_option( 'wpdesk_seq', $n );
	return $n;
}

/**
 * Creates a ticket with its first (incoming) message.
 *
 * @param array $d name, email, phone, subject, message, source, form, page, fields (label => value),
 *                 ref (dedupe key), status, time (unix), silent (no notifications).
 * @return int Ticket ID, the existing ID when $d['ref'] was already imported, or 0 on failure.
 */
function wpdesk_create_ticket( $d ) {
	$d = is_array( $d ) ? $d : array();

	$ref = isset( $d['ref'] ) ? wpdesk_line( $d['ref'] ) : '';
	if ( '' !== $ref ) {
		$found = wpdesk_find_ref( $ref );
		if ( $found ) {
			return $found;
		}
	}

	$name    = isset( $d['name'] ) ? wpdesk_line( $d['name'] ) : '';
	$email   = isset( $d['email'] ) ? sanitize_email( $d['email'] ) : '';
	$phone   = isset( $d['phone'] ) ? wpdesk_line( $d['phone'] ) : '';
	$message = isset( $d['message'] ) ? sanitize_textarea_field( $d['message'] ) : '';
	$subject = isset( $d['subject'] ) ? wpdesk_line( $d['subject'] ) : '';
	$form    = isset( $d['form'] ) ? wpdesk_line( $d['form'] ) : '';
	if ( '' === $name && '' !== $email ) {
		$name = strstr( $email, '@', true );
	}
	if ( '' === $name ) {
		$name = __( 'Unknown sender', 'wp-desk' );
	}
	if ( '' === $subject ) {
		/* translators: %s: sender name */
		$subject = '' !== $form ? $form : sprintf( __( 'Message from %s', 'wp-desk' ), $name );
	}

	$status = isset( $d['status'] ) && isset( wpdesk_statuses()[ $d['status'] ] ) ? $d['status'] : 'new';
	$time   = ! empty( $d['time'] ) ? (int) $d['time'] : time();

	$id = wp_insert_post(
		array(
			'post_type'   => 'wpdesk_ticket',
			'post_status' => 'private',
			'post_title'  => $subject,
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}

	$extra = array();
	if ( ! empty( $d['fields'] ) && is_array( $d['fields'] ) ) {
		foreach ( $d['fields'] as $label => $value ) {
			$label = wpdesk_line( $label );
			$value = is_array( $value ) ? implode( ', ', array_map( 'wpdesk_line', $value ) ) : sanitize_textarea_field( $value );
			if ( '' !== $label && '' !== $value ) {
				$extra[ $label ] = $value;
			}
		}
	}

	$number = wpdesk_next_number();
	update_post_meta( $id, '_wd_number', $number );
	update_post_meta( $id, '_wd_status', $status );
	update_post_meta( $id, '_wd_name', $name );
	update_post_meta( $id, '_wd_email', $email );
	update_post_meta( $id, '_wd_phone', $phone );
	update_post_meta( $id, '_wd_source', isset( $d['source'] ) ? sanitize_key( $d['source'] ) : 'api' );
	update_post_meta( $id, '_wd_form', $form );
	update_post_meta( $id, '_wd_page', isset( $d['page'] ) ? esc_url_raw( $d['page'] ) : '' );
	update_post_meta( $id, '_wd_fields', $extra );
	update_post_meta( $id, '_wd_ref', $ref );
	update_post_meta( $id, '_wd_last', $time );
	update_post_meta( $id, '_wd_unread', 'new' === $status ? 1 : 0 );

	wpdesk_add_message( $id, 'in', $message, array( 'time' => $time ) );

	do_action( 'wpdesk_ticket_created', $id, $d );
	if ( empty( $d['silent'] ) ) {
		wpdesk_notify_new( $id );
		wpdesk_send_ack( $id );
	}
	return (int) $id;
}

function wpdesk_find_ref( $ref ) {
	$ids = get_posts(
		array(
			'post_type'   => 'wpdesk_ticket',
			'post_status' => 'any',
			'meta_key'    => '_wd_ref',
			'meta_value'  => $ref,
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Adds a message to a ticket's conversation.
 *
 * @param string $dir  in (from the customer), out (reply sent) or note (internal).
 * @param array  $meta time, author (user ID), sent (bool, out only).
 */
function wpdesk_add_message( $ticket_id, $dir, $body, $meta = array() ) {
	$dir  = in_array( $dir, array( 'in', 'out', 'note' ), true ) ? $dir : 'note';
	$time = ! empty( $meta['time'] ) ? (int) $meta['time'] : time();
	$id   = wp_insert_post(
		array(
			'post_type'    => 'wpdesk_msg',
			'post_status'  => 'private',
			'post_parent'  => (int) $ticket_id,
			'post_title'   => '#' . (int) $ticket_id,
			'post_content' => wp_slash( (string) $body ),
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, '_wd_dir', $dir );
	update_post_meta( $id, '_wd_time', $time );
	update_post_meta( $id, '_wd_author', isset( $meta['author'] ) ? (int) $meta['author'] : 0 );
	update_post_meta( $id, '_wd_sent', isset( $meta['sent'] ) ? ( $meta['sent'] ? 1 : 0 ) : 1 );
	if ( $time >= (int) get_post_meta( $ticket_id, '_wd_last', true ) ) {
		update_post_meta( $ticket_id, '_wd_last', $time );
	}
	return (int) $id;
}

/** Messages of a ticket, oldest first. */
function wpdesk_messages( $ticket_id ) {
	$out = array();
	$ps  = get_posts(
		array(
			'post_type'   => 'wpdesk_msg',
			'post_status' => 'any',
			'post_parent' => (int) $ticket_id,
			'numberposts' => -1,
			'meta_key'    => '_wd_time',
			'orderby'     => 'meta_value_num ID',
			'order'       => 'ASC',
		)
	);
	foreach ( $ps as $p ) {
		$out[] = array(
			'id'     => (int) $p->ID,
			'body'   => (string) $p->post_content,
			'dir'    => (string) get_post_meta( $p->ID, '_wd_dir', true ),
			'time'   => (int) get_post_meta( $p->ID, '_wd_time', true ),
			'author' => (int) get_post_meta( $p->ID, '_wd_author', true ),
			'sent'   => (bool) get_post_meta( $p->ID, '_wd_sent', true ),
		);
	}
	return $out;
}

/** A ticket as a plain array, or null when $id is not a ticket. */
function wpdesk_ticket( $id ) {
	$p = get_post( (int) $id );
	if ( ! $p || 'wpdesk_ticket' !== $p->post_type ) {
		return null;
	}
	$status = (string) get_post_meta( $p->ID, '_wd_status', true );
	$fields = get_post_meta( $p->ID, '_wd_fields', true );
	return array(
		'id'      => (int) $p->ID,
		'number'  => (int) get_post_meta( $p->ID, '_wd_number', true ),
		'subject' => (string) $p->post_title,
		'status'  => isset( wpdesk_statuses()[ $status ] ) ? $status : 'open',
		'name'    => (string) get_post_meta( $p->ID, '_wd_name', true ),
		'email'   => (string) get_post_meta( $p->ID, '_wd_email', true ),
		'phone'   => (string) get_post_meta( $p->ID, '_wd_phone', true ),
		'source'  => (string) get_post_meta( $p->ID, '_wd_source', true ),
		'form'    => (string) get_post_meta( $p->ID, '_wd_form', true ),
		'page'    => (string) get_post_meta( $p->ID, '_wd_page', true ),
		'fields'  => is_array( $fields ) ? $fields : array(),
		'last'    => (int) get_post_meta( $p->ID, '_wd_last', true ),
		'unread'  => (bool) get_post_meta( $p->ID, '_wd_unread', true ),
	);
}

function wpdesk_set_status( $id, $status ) {
	if ( ! isset( wpdesk_statuses()[ $status ] ) || ! wpdesk_ticket( $id ) ) {
		return false;
	}
	update_post_meta( $id, '_wd_status', $status );
	do_action( 'wpdesk_status_changed', (int) $id, $status );
	return true;
}

/** Ticket IDs for a view (new, open, pending, solved, all) and optional search text, newest activity first. */
function wpdesk_ticket_ids( $view = 'all', $search = '' ) {
	$args = array(
		'post_type'   => 'wpdesk_ticket',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
		'meta_key'    => '_wd_last',
		'orderby'     => 'meta_value_num',
		'order'       => 'DESC',
	);
	if ( 'active' === $view ) {
		$args['meta_query'] = array(
			array(
				'key'     => '_wd_status',
				'value'   => array( 'new', 'open', 'pending' ),
				'compare' => 'IN',
			),
		);
	} elseif ( isset( wpdesk_statuses()[ $view ] ) ) {
		$args['meta_query'] = array(
			array(
				'key'   => '_wd_status',
				'value' => $view,
			),
		);
	}
	$ids = array_map( 'intval', get_posts( $args ) );

	$search = trim( (string) $search );
	if ( '' !== $search && $ids ) {
		$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );
		$keep   = array();
		foreach ( $ids as $id ) {
			$t    = wpdesk_ticket( $id );
			$hay  = $t['subject'] . ' ' . $t['name'] . ' ' . $t['email'] . ' ' . $t['phone'] . ' #' . $t['number'];
			foreach ( wpdesk_messages( $id ) as $m ) {
				$hay .= ' ' . $m['body'];
			}
			$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay ) : strtolower( $hay );
			if ( false !== strpos( $hay, $needle ) ) {
				$keep[] = $id;
			}
		}
		$ids = $keep;
	}
	return $ids;
}

function wpdesk_counts() {
	$c = array(
		'active' => 0,
		'all'    => 0,
	);
	foreach ( array_keys( wpdesk_statuses() ) as $s ) {
		$c[ $s ] = 0;
	}
	foreach ( wpdesk_ticket_ids( 'all' ) as $id ) {
		$s = (string) get_post_meta( $id, '_wd_status', true );
		$c['all']++;
		if ( isset( $c[ $s ] ) ) {
			$c[ $s ]++;
		}
		if ( in_array( $s, array( 'new', 'open', 'pending' ), true ) ) {
			$c['active']++;
		}
	}
	return $c;
}

function wpdesk_unread_count() {
	$n = 0;
	foreach ( wpdesk_ticket_ids( 'all' ) as $id ) {
		if ( get_post_meta( $id, '_wd_unread', true ) ) {
			$n++;
		}
	}
	return $n;
}

function wpdesk_delete_ticket( $id ) {
	if ( ! wpdesk_ticket( $id ) ) {
		return false;
	}
	foreach ( get_posts(
		array(
			'post_type'   => 'wpdesk_msg',
			'post_status' => 'any',
			'post_parent' => (int) $id,
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	) as $mid ) {
		wp_delete_post( $mid, true );
	}
	wp_delete_post( $id, true );
	return true;
}
