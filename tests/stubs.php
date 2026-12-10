<?php
// Minimal WordPress stand-ins so the plugin can be tested without a real WordPress.
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['posts']   = array();
$GLOBALS['meta']    = array();
$GLOBALS['mails']   = array();
$GLOBALS['hooks']   = array();
$GLOBALS['filters'] = array();
$GLOBALS['opt']     = array( 'admin_email' => 'owner@example.com' );
$GLOBALS['seq']     = 0;
$GLOBALS['types']   = array();
$GLOBALS['can']     = true;
$GLOBALS['menus']   = array();

class RedirectEx extends Exception {}

function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_dir_url( $f ) { return 'https://x.test/wp-content/plugins/wp-desk/'; }
function plugin_basename( $f ) { return 'wp-desk/wp-desk.php'; }
function load_plugin_textdomain() {}
function __( $s, $d = '' ) { return $s; }
function esc_html__( $s, $d = '' ) { return htmlspecialchars( $s ); }
function esc_attr__( $s, $d = '' ) { return htmlspecialchars( $s ); }
function esc_html_e( $s, $d = '' ) { echo htmlspecialchars( $s ); }
function esc_attr_e( $s, $d = '' ) { echo htmlspecialchars( $s ); }

function add_action( $t, $f, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $t ][] = $f; }
function do_action( $t, ...$a ) { foreach ( $GLOBALS['hooks'][ $t ] ?? array() as $f ) { $f( ...$a ); } }
function add_filter( $t, $f, $p = 10, $a = 1 ) { $GLOBALS['filters'][ $t ][] = $f; }
function apply_filters( $t, $v, ...$a ) { foreach ( $GLOBALS['filters'][ $t ] ?? array() as $f ) { $v = $f( $v, ...$a ); } return $v; }
function has_action( $t ) { return ! empty( $GLOBALS['hooks'][ $t ] ); }

function register_post_type( $t, $a = array() ) { $GLOBALS['types'][ $t ] = $a; }
function post_type_exists( $t ) { return isset( $GLOBALS['types'][ $t ] ); }

function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opt'][ $k ] = $v; return true; }

function wp_insert_post( $a ) {
	if ( ! empty( $GLOBALS['insert_fail'] ) ) { return 0; }
	$id = ++$GLOBALS['seq'];
	$GLOBALS['posts'][ $id ] = (object) array(
		'ID'           => $id,
		'post_type'    => $a['post_type'],
		'post_title'   => $a['post_title'] ?? '',
		'post_content' => stripslashes( $a['post_content'] ?? '' ),
		'post_parent'  => $a['post_parent'] ?? 0,
		'post_status'  => $a['post_status'] ?? 'publish',
		'ts'           => 1700000000 + $id,
	);
	return $id;
}
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ $id ], $GLOBALS['meta'][ $id ] ); return true; }
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function get_post_meta( $id, $k, $single = true ) { return $GLOBALS['meta'][ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ $id ][ $k ] = $v; return true; }
function get_post_time( $f, $gmt, $id ) { return $GLOBALS['posts'][ $id ]->ts; }

function get_posts( $a ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $p ) {
		if ( isset( $a['post_type'] ) && $p->post_type !== $a['post_type'] ) { continue; }
		if ( isset( $a['post_parent'] ) && (int) $p->post_parent !== (int) $a['post_parent'] ) { continue; }
		if ( isset( $a['meta_value'] ) && isset( $a['meta_key'] ) && (string) ( $GLOBALS['meta'][ $p->ID ][ $a['meta_key'] ] ?? '' ) !== (string) $a['meta_value'] ) { continue; }
		foreach ( $a['meta_query'] ?? array() as $mq ) {
			$v = $GLOBALS['meta'][ $p->ID ][ $mq['key'] ] ?? '';
			if ( 'IN' === ( $mq['compare'] ?? '=' ) ) {
				if ( ! in_array( $v, $mq['value'], true ) ) { continue 2; }
			} elseif ( (string) $v !== (string) $mq['value'] ) {
				continue 2;
			}
		}
		$out[] = $p;
	}
	if ( isset( $a['orderby'] ) && isset( $a['meta_key'] ) ) {
		$key = $a['meta_key'];
		$dir = ( $a['order'] ?? 'DESC' ) === 'ASC' ? 1 : -1;
		usort( $out, function ( $x, $y ) use ( $key, $dir ) {
			$vx = (int) ( $GLOBALS['meta'][ $x->ID ][ $key ] ?? 0 );
			$vy = (int) ( $GLOBALS['meta'][ $y->ID ][ $key ] ?? 0 );
			return $vx === $vy ? $dir * ( $x->ID <=> $y->ID ) : $dir * ( $vx <=> $vy );
		} );
	}
	if ( ! empty( $a['numberposts'] ) && $a['numberposts'] > 0 ) { $out = array_slice( $out, 0, $a['numberposts'] ); }
	if ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) { return array_map( function ( $p ) { return $p->ID; }, $out ); }
	return $out;
}

function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s ); }
function esc_url_raw( $s ) { return preg_match( '#^https?://#i', (string) $s ) ? (string) $s : ''; }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_email( $m ) { return filter_var( $m, FILTER_VALIDATE_EMAIL ) ?: ''; }
function is_email( $m ) { return (bool) filter_var( $m, FILTER_VALIDATE_EMAIL ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_unslash( $s ) { return $s; }
function wp_slash( $s ) { return addslashes( $s ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( (array) $d, (array) $a ); }
function is_wp_error( $x ) { return false; }
function wp_trim_words( $t, $n = 55, $m = '…' ) { $w = preg_split( '/\s+/', trim( $t ) ); return count( $w ) > $n ? implode( ' ', array_slice( $w, 0, $n ) ) . $m : implode( ' ', $w ); }
function human_time_diff( $a, $b = 0 ) {
	$d = max( 60, $b - $a );
	if ( $d < 3600 ) { $n = (int) round( $d / 60 ); return $n . ( 1 === $n ? ' min' : ' mins' ); }
	if ( $d < 86400 ) { $n = (int) round( $d / 3600 ); return $n . ( 1 === $n ? ' hour' : ' hours' ); }
	$n = (int) round( $d / 86400 ); return $n . ( 1 === $n ? ' day' : ' days' );
}
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function get_bloginfo( $k = '' ) { return 'Acme Co'; }
function get_userdata( $id ) { return $id ? (object) array( 'display_name' => 'Agent ' . $id ) : false; }
function get_current_user_id() { return 7; }
function current_user_can( $c ) { return ! empty( $GLOBALS['can'] ); }
function admin_url( $p = '' ) { return 'https://x.test/wp-admin/' . $p; }
function add_query_arg( $a, $b = '' ) { return $b . ( false !== strpos( $b, '?' ) ? '&' : '?' ) . http_build_query( $a ); }
function wp_nonce_field( $a = '' ) { echo '<input type="hidden" name="_wpnonce" value="n">'; }
function check_admin_referer( $a = '' ) { if ( ! empty( $GLOBALS['badnonce'] ) ) { throw new Exception( 'nonce' ); } return true; }
function wp_die( $m = '', $t = '', $a = array() ) { throw new Exception( 'die:' . $m ); }
function wp_safe_redirect( $u ) { throw new RedirectEx( $u ); }
function selected( $a, $b ) { echo (string) $a === (string) $b ? 'selected' : ''; }
function checked( $a, $b = true ) { echo $a === $b ? 'checked' : ''; }
function wp_mail( $to, $s, $b, $h = array() ) {
	if ( ! empty( $GLOBALS['mail_throw'] ) ) { throw new RuntimeException( 'smtp' ); }
	if ( ! empty( $GLOBALS['mail_fail'] ) ) { return false; }
	$GLOBALS['mails'][] = compact( 'to', 's', 'b', 'h' );
	return true;
}
function add_menu_page( $pt, $mt, $cap, $slug, $cb = '', $icon = '', $pos = null ) { $GLOBALS['menus'][] = array( 'top', $slug, $cap ); }
function add_submenu_page( $parent, $pt, $mt, $cap, $slug, $cb = '' ) { $GLOBALS['menus'][] = array( $parent, $slug, $cap ); }
function wp_enqueue_style() {}
function wp_enqueue_script() {}
function submit_button() {}

function _n( $single, $plural, $n, $d = '' ) { return 1 === (int) $n ? $single : $plural; }
function wp_kses_post( $s ) { return $s; }
function get_user_meta( $u, $k, $single = true ) { return $GLOBALS['umeta'][ $u ][ $k ] ?? ''; }
function update_user_meta( $u, $k, $v ) { $GLOBALS['umeta'][ $u ][ $k ] = $v; return true; }
function wp_localize_script() {}
function wp_create_nonce( $a = '' ) { return 'n'; }
function check_ajax_referer( $a = '', $q = false ) { if ( ! empty( $GLOBALS['badnonce'] ) ) { throw new Exception( 'nonce' ); } return 1; }
class JsonEx extends Exception { public $ok; public $data; }
function wp_send_json_success( $d = null ) { $e = new JsonEx( 'json' ); $e->ok = true; $e->data = $d; throw $e; }
function wp_send_json_error( $d = null, $c = 0 ) { $e = new JsonEx( 'json' ); $e->ok = false; $e->data = $d; throw $e; }
function absint( $n ) { return abs( (int) $n ); }
