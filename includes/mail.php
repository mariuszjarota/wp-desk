<?php
/**
 * Outgoing mail: replies to customers, new-ticket notification, auto-acknowledgement.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wpdesk_from_email() {
	$s = wpdesk_settings();
	$e = is_email( $s['from_email'] ) ? $s['from_email'] : '';
	return '' !== $e ? $e : (string) get_option( 'admin_email' );
}

function wpdesk_mail_headers() {
	$s       = wpdesk_settings();
	$name    = '' !== wpdesk_line( $s['from_name'] ) ? wpdesk_line( $s['from_name'] ) : wpdesk_line( get_bloginfo( 'name' ) );
	$name    = str_replace( array( '"', '<', '>' ), '', $name );
	$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
	$headers[] = sprintf( 'From: %s <%s>', $name, wpdesk_from_email() );
	if ( is_email( $s['reply_to'] ) ) {
		$headers[] = 'Reply-To: ' . $s['reply_to'];
	}
	return $headers;
}

/** The subject of mails about a ticket. The number in brackets lets a reply be matched back to its ticket. */
function wpdesk_mail_subject( $ticket ) {
	return wpdesk_line( 'Re: ' . $ticket['subject'] ) . ' [#' . (int) $ticket['number'] . ']';
}

/** Sends mail without ever throwing. Returns true when wp_mail accepted it. */
function wpdesk_safe_mail( $to, $subject, $body, $headers ) {
	try {
		return (bool) wp_mail( $to, $subject, $body, $headers );
	} catch ( \Throwable $e ) {
		return false;
	}
}

/**
 * Sends a reply to the customer and records it in the conversation.
 * The message is saved first, so a mail failure never loses what was written.
 *
 * @return array{id:int,sent:bool}
 */
function wpdesk_send_reply( $ticket_id, $body, $after = '' ) {
	$t = wpdesk_ticket( $ticket_id );
	$r = array(
		'id'   => 0,
		'sent' => false,
	);
	$body = trim( (string) $body );
	if ( ! $t || '' === $body ) {
		return $r;
	}
	$s   = wpdesk_settings();
	$out = $body;
	if ( '' !== trim( $s['signature'] ) ) {
		$out .= "\n\n-- \n" . trim( $s['signature'] );
	}
	$sent = is_email( $t['email'] ) && wpdesk_safe_mail( $t['email'], wpdesk_mail_subject( $t ), $out, wpdesk_mail_headers() );

	$r['id']   = wpdesk_add_message(
		$ticket_id,
		'out',
		$body,
		array(
			'author' => get_current_user_id(),
			'sent'   => $sent,
		)
	);
	$r['sent'] = $sent;
	update_post_meta( $ticket_id, '_wd_unread', 0 );

	$after = '' !== $after ? $after : $s['after_reply'];
	if ( $sent && isset( wpdesk_statuses()[ $after ] ) ) {
		wpdesk_set_status( $ticket_id, $after );
	} elseif ( 'new' === $t['status'] ) {
		wpdesk_set_status( $ticket_id, 'open' );
	}
	do_action( 'wpdesk_reply_sent', (int) $ticket_id, $r );
	return $r;
}

function wpdesk_notify_new( $ticket_id ) {
	$s = wpdesk_settings();
	if ( empty( $s['notify'] ) ) {
		return false;
	}
	$t = wpdesk_ticket( $ticket_id );
	if ( ! $t ) {
		return false;
	}
	$to = is_email( $s['notify_to'] ) ? $s['notify_to'] : (string) get_option( 'admin_email' );
	$m  = wpdesk_messages( $ticket_id );
	$b  = $m ? $m[0]['body'] : '';
	/* translators: 1: ticket number, 2: subject */
	$subject = sprintf( __( '[Desk] New ticket #%1$d: %2$s', 'wp-desk' ), $t['number'], $t['subject'] );
	$text    = $t['name'] . ( '' !== $t['email'] ? ' <' . $t['email'] . '>' : '' ) . "\n\n" . $b . "\n\n" . wpdesk_url( array( 'ticket' => $t['id'] ) );
	// The visitor's address is never used as From/Reply-To here: it is untrusted input.
	return wpdesk_safe_mail( $to, wpdesk_line( $subject ), $text, array( 'Content-Type: text/plain; charset=UTF-8' ) );
}

function wpdesk_send_ack( $ticket_id ) {
	$s = wpdesk_settings();
	$t = wpdesk_ticket( $ticket_id );
	if ( empty( $s['ack'] ) || ! $t || ! is_email( $t['email'] ) ) {
		return false;
	}
	$text = strtr(
		$s['ack_text'],
		array(
			'{name}'   => $t['name'],
			'{number}' => (string) $t['number'],
		)
	);
	if ( '' !== trim( $s['signature'] ) ) {
		$text .= "\n\n-- \n" . trim( $s['signature'] );
	}
	$ok = wpdesk_safe_mail( $t['email'], wpdesk_mail_subject( $t ), $text, wpdesk_mail_headers() );
	if ( $ok ) {
		wpdesk_add_message( $ticket_id, 'out', $text, array( 'sent' => true ) );
	}
	return $ok;
}
