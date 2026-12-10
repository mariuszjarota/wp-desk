<?php
/**
 * Shared helpers: capability, settings, request reading, URLs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Capability needed to use the desk. Filterable. */
function wpdesk_cap() {
	return apply_filters( 'wpdesk_capability', 'manage_options' );
}

function wpdesk_defaults() {
	return array(
		'sources'     => array(),
		'sources_set' => 0,
		'from_name'   => '',
		'from_email'  => '',
		'reply_to'    => '',
		'signature'   => '',
		'notify'      => 1,
		'notify_to'   => '',
		'after_reply' => 'pending',
		'ack'         => 0,
		'ack_text'    => "Hi {name},\n\nthanks for getting in touch. We received your message (ticket #{number}) and will get back to you soon.",
	);
}

function wpdesk_settings() {
	$s = get_option( 'wpdesk_settings', array() );
	return wp_parse_args( is_array( $s ) ? $s : array(), wpdesk_defaults() );
}

/** A single-line string with no control characters (safe for mail headers). */
function wpdesk_line( $s ) {
	return trim( preg_replace( '/[\r\n\t]+/', ' ', wp_strip_all_tags( (string) $s ) ) );
}

/** Reads one sanitized value from the query string. */
function wpdesk_req( $key, $default = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
}

/** Reads one sanitized value from the POST body (callers verify the nonce first). */
function wpdesk_post( $key, $default = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default;
}

function wpdesk_post_text( $key ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	return isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
}

function wpdesk_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'wp-desk' ), $args ), admin_url( 'admin.php' ) );
}

function wpdesk_initials( $name ) {
	$name  = trim( (string) $name );
	$parts = preg_split( '/\s+/', $name );
	$out   = '';
	foreach ( array_slice( (array) $parts, 0, 2 ) as $p ) {
		$out .= function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $p, 0, 1 ) ) : strtoupper( substr( $p, 0, 1 ) );
	}
	return '' !== $out ? $out : '?';
}

/** A stable hue (0–359) for an avatar, derived from a string. */
function wpdesk_hue( $seed ) {
	return hexdec( substr( md5( (string) $seed ), 0, 4 ) ) % 360;
}
