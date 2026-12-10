<?php
// php tests/run.php — no WordPress needed.
require __DIR__ . '/stubs.php';

$fails = 0;
function ok( $cond, $msg ) {
	global $fails;
	echo ( $cond ? 'OK   ' : 'FAIL ' ) . $msg . "\n";
	if ( ! $cond ) { $fails++; }
}

$root = dirname( __DIR__ );
require $root . '/wp-desk.php';
do_action( 'init' );

/* ---------- Plugin header ---------- */
$head = file_get_contents( $root . '/wp-desk.php' );
ok( (bool) preg_match( '/^ \* Author: Mariusz Jarota$/m', $head ), 'header: Author is Mariusz Jarota' );
ok( (bool) preg_match( '/^ \* Version: \d+\.\d+\.\d+$/m', $head ), 'header: Version line present' );
ok( (bool) preg_match( '/^ \* License: GPL-2\.0-or-later$/m', $head ), 'header: GPL-2.0-or-later' );
ok( (bool) preg_match( '/^ \* Text Domain: wp-desk$/m', $head ), 'header: text domain' );
ok( post_type_exists( 'wpdesk_ticket' ) && post_type_exists( 'wpdesk_msg' ), 'both post types registered' );
ok( false === $GLOBALS['types']['wpdesk_ticket']['public'], 'tickets are not public' );

/* ---------- Independence from the de-* family ---------- */
$src = '';
foreach ( glob( $root . '/{*.php,includes/*.php}', GLOB_BRACE ) as $f ) { $src .= file_get_contents( $f ); }
ok( 0 === preg_match( '/require(_once)?[^;]*de-(formularz|biuro|oferty|opinie|cennik)/', $src ), 'no require of any de-* plugin' );
ok( 0 === preg_match( '/function_exists\(\s*[\'"]de_(?!fz_create)/', $src ), 'only the optional de-formularz adapter probes de_* functions' );

/* ---------- WP-Store compatibility (https://github.com/mariuszjarota/wp-store) ---------- */
$man = json_decode( file_get_contents( $root . '/wp-store.json' ), true );
ok( is_array( $man ) && 'plugin' === $man['type'] && 'wp-desk' === $man['slug'] && is_string( $man['name'] ), 'wp-store.json: valid, type plugin, slug wp-desk' );
ok( filesize( $root . '/wp-store.json' ) < 65536, 'wp-store.json is under the 64 KB limit' );
ok( ! isset( $man['version'] ), 'wp-store.json carries no version (CI owns the version, so it cannot drift)' );
ok( is_file( $root . '/wp-desk.php' ), 'main file wp-desk.php at the package root' );
ok( (bool) preg_match( '/^ \* Plugin Name: .+$/m', $head ) && (bool) preg_match( '/^ \* Version: \d+\.\d+\.\d+$/m', $head ), 'header: Plugin Name and strict SemVer Version' );
$ga = file_get_contents( $root . '/.gitattributes' );
$leak = true;
foreach ( array( 'tests', 'docs', '.github', 'CLAUDE.md' ) as $dev ) { if ( false === strpos( $ga, '/' . $dev ) ) { $leak = false; } }
ok( $leak, '.gitattributes keeps tests, docs, .github and CLAUDE.md out of the GitHub source archive' );

/* ---------- Field normalizer ---------- */
$n = wpdesk_normalize( array(
	array( 'key' => 'your-name', 'label' => 'Your name', 'value' => 'Anna Nowak' ),
	array( 'key' => 'your-email', 'label' => 'E-mail', 'value' => 'anna@example.com' ),
	array( 'key' => 'tel-1', 'label' => 'Telefon', 'value' => '600 100 200' ),
	array( 'key' => 'your-subject', 'label' => 'Temat', 'value' => 'Wycena' ),
	array( 'key' => 'msg', 'label' => 'Wiadomość', 'value' => 'Dzień dobry' ),
	array( 'key' => 'city', 'label' => 'City', 'value' => 'Poznań' ),
	array( 'key' => 'empty', 'label' => 'Empty', 'value' => '  ' ),
	array( 'key' => 'multi', 'label' => 'Services', 'value' => array( 'A', 'B' ) ),
) );
ok( 'Anna Nowak' === $n['name'] && 'anna@example.com' === $n['email'] && '600 100 200' === $n['phone'], 'normalize: name, email, phone' );
ok( 'Wycena' === $n['subject'] && 'Dzień dobry' === $n['message'], 'normalize: subject and message (also Polish labels)' );
ok( $n['fields'] === array( 'City' => 'Poznań', 'Services' => 'A, B' ), 'normalize: leftovers kept, empty skipped, arrays joined' );
$n2 = wpdesk_normalize( array( array( 'label' => 'Anything', 'value' => 'x@y.pl' ), array( 'label' => 'Notes', 'type' => 'textarea', 'value' => 'hi' ) ) );
ok( 'x@y.pl' === $n2['email'] && 'hi' === $n2['message'], 'normalize: e-mail by value, message by type' );

/* ---------- Creating tickets ---------- */
$id = wpdesk_create_ticket( array( 'name' => 'Anna Nowak', 'email' => 'anna@example.com', 'subject' => 'Wycena', 'message' => 'Potrzebuję oferty', 'source' => 'cf7', 'ref' => 'r-1', 'fields' => array( 'City' => 'Poznań' ) ) );
$t  = wpdesk_ticket( $id );
ok( $id > 0 && 1001 === $t['number'] && 'new' === $t['status'] && $t['unread'], 'ticket created: number 1001, status new, unread' );
ok( 1 === count( wpdesk_messages( $id ) ) && 'in' === wpdesk_messages( $id )[0]['dir'], 'first message is incoming' );
ok( $id === wpdesk_create_ticket( array( 'name' => 'Again', 'message' => 'dup', 'ref' => 'r-1' ) ), 'same ref returns the existing ticket (no duplicate)' );
ok( 1 === count( wpdesk_ticket_ids( 'all' ) ), 'still one ticket after duplicate' );
ok( 1 === count( $GLOBALS['mails'] ) && 'owner@example.com' === $GLOBALS['mails'][0]['to'], 'owner notified about the new ticket' );
ok( false === strpos( implode( ' ', $GLOBALS['mails'][0]['h'] ), 'anna@example.com' ), 'notification does not put visitor input in headers' );
$bad = wpdesk_create_ticket( array( 'name' => "Eve\r\nBcc: evil@x.com", 'email' => 'eve@example.com', 'message' => 'x', 'subject' => "Hi\r\nBcc: evil@x.com" ) );
ok( false === strpos( wpdesk_ticket( $bad )['name'], "\n" ) && false === strpos( wpdesk_ticket( $bad )['subject'], "\n" ), 'line breaks stripped from name and subject' );
$GLOBALS['insert_fail'] = true;
ok( 0 === wpdesk_create_ticket( array( 'name' => 'Z', 'message' => 'x' ) ), 'insert failure returns 0' );
$GLOBALS['insert_fail'] = false;
$nm = wpdesk_create_ticket( array( 'email' => 'jan@example.com', 'message' => 'bez nazwy' ) );
ok( 'jan' === wpdesk_ticket( $nm )['name'], 'name falls back to the e-mail local part' );

/* ---------- Replies ---------- */
$GLOBALS['mails'] = array();
update_option( 'wpdesk_settings', wpdesk_sanitize_settings( array( 'signature' => 'Acme Support', 'from_name' => 'Acme', 'from_email' => 'help@example.com', 'reply_to' => 'inbox@example.com', 'after_reply' => 'pending', 'sources' => array( 'cf7' ) ) ) );
$r = wpdesk_send_reply( $id, 'Dziękujemy, odezwiemy się.' );
$m = $GLOBALS['mails'][0];
ok( $r['sent'] && 'anna@example.com' === $m['to'], 'reply is mailed to the customer' );
ok( 'Re: Wycena [#1001]' === $m['s'], 'subject carries the ticket number' );
ok( false !== strpos( $m['b'], "-- \nAcme Support" ), 'signature appended' );
ok( in_array( 'From: Acme <help@example.com>', $m['h'], true ) && in_array( 'Reply-To: inbox@example.com', $m['h'], true ), 'From and Reply-To headers set' );
ok( 'pending' === wpdesk_ticket( $id )['status'] && ! wpdesk_ticket( $id )['unread'], 'status moves to pending, ticket is read' );
$msgs = wpdesk_messages( $id );
ok( 2 === count( $msgs ) && 'out' === $msgs[1]['dir'] && 7 === $msgs[1]['author'], 'reply stored with its author, after the incoming message' );

$GLOBALS['mail_fail'] = true;
$r2 = wpdesk_send_reply( $id, 'Druga odpowiedź' );
ok( ! $r2['sent'] && 3 === count( wpdesk_messages( $id ) ) && ! wpdesk_messages( $id )[2]['sent'], 'mail failure: message kept and marked not delivered' );
$GLOBALS['mail_fail'] = false;
$GLOBALS['mail_throw'] = true;
$r3 = wpdesk_send_reply( $id, 'Trzecia' );
ok( ! $r3['sent'] && 4 === count( wpdesk_messages( $id ) ), 'mail exception is contained' );
$GLOBALS['mail_throw'] = false;
ok( 0 === wpdesk_send_reply( $id, '   ' )['id'], 'empty reply is ignored' );
$noaddr = wpdesk_create_ticket( array( 'name' => 'Anon', 'message' => 'no e-mail', 'silent' => true ) );
$GLOBALS['mails'] = array();
$rn = wpdesk_send_reply( $noaddr, 'hej' );
ok( ! $rn['sent'] && ! $GLOBALS['mails'] && $rn['id'] > 0, 'ticket without an address: reply is kept, nothing is mailed' );

/* ---------- Statuses, counts, search ---------- */
ok( wpdesk_set_status( $id, 'solved' ) && ! wpdesk_set_status( $id, 'bogus' ) && ! wpdesk_set_status( 9999, 'open' ), 'status validation' );
$c = wpdesk_counts();
ok( $c['solved'] === 1 && $c['all'] === 4 && $c['active'] === 3, 'counts per status' ); // id solved, bad, nm, noaddr
ok( array( $id ) === wpdesk_ticket_ids( 'solved' ), 'view filter: solved' );
ok( array( $id ) === wpdesk_ticket_ids( 'all', 'anna@example' ), 'search by e-mail' );
ok( array( $id ) === wpdesk_ticket_ids( 'all', 'potrzebuję oferty' ), 'search by message text (case-insensitive, Unicode)' );
ok( array( $id ) === wpdesk_ticket_ids( 'all', '#1001' ), 'search by ticket number' );
ok( array() === wpdesk_ticket_ids( 'all', 'nonexistent-term' ), 'search without hits' );
ok( wpdesk_unread_count() >= 1, 'unread counter' );

/* ---------- Auto-reply ---------- */
$GLOBALS['mails'] = array();
update_option( 'wpdesk_settings', wpdesk_sanitize_settings( array( 'ack' => 1, 'notify' => 0, 'ack_text' => 'Hi {name}, ticket #{number}.' ) ) );
$a = wpdesk_create_ticket( array( 'name' => 'Ola', 'email' => 'ola@example.com', 'message' => 'm' ) );
ok( 1 === count( $GLOBALS['mails'] ) && 'ola@example.com' === $GLOBALS['mails'][0]['to'] && false !== strpos( $GLOBALS['mails'][0]['b'], 'Hi Ola, ticket #' . wpdesk_ticket( $a )['number'] ), 'auto-reply sent with placeholders, notification off' );
$GLOBALS['mails'] = array();
$s = wpdesk_create_ticket( array( 'name' => 'Silent', 'email' => 's@example.com', 'message' => 'm', 'silent' => true ) );
ok( ! $GLOBALS['mails'] && $s > 0, 'silent import sends nothing' );

/* ---------- Settings sanitizing and source switch ---------- */
$san = wpdesk_sanitize_settings( array( 'sources' => array( 'cf7', 'evil', 'cf7' ), 'from_email' => 'nope', 'after_reply' => 'hack', 'notify_to' => 'x@y.pl' ) );
ok( ! in_array( 'cf7', $san['sources_off'], true ) && in_array( 'wpforms', $san['sources_off'], true ) && '' === $san['from_email'] && 'pending' === $san['after_reply'] && 'x@y.pl' === $san['notify_to'], 'settings sanitized (unknown source, bad e-mail, bad status)' );
$GLOBALS['opt']['wpdesk_settings'] = array();
ok( wpdesk_source_enabled( 'cf7' ) && wpdesk_source_enabled( 'wpforms' ), 'before first save every source is on (new form plugins feed the desk automatically)' );
update_option( 'wpdesk_settings', wpdesk_sanitize_settings( array( 'sources' => array( 'wpforms' => '1', 'cf7' => '0' ), 'notify' => 0 ) ) );
ok( ! wpdesk_source_enabled( 'cf7' ) && wpdesk_source_enabled( 'wpforms' ) && ! wpdesk_source_enabled( 'gravity' ), 'switches: on only where posted as 1' );
$GLOBALS['opt']['wpdesk_settings'] = array( 'sources_set' => 1, 'sources' => array( 'ninja' ) );
ok( wpdesk_source_enabled( 'ninja' ) && ! wpdesk_source_enabled( 'cf7' ), 'settings saved by 0.1/0.2 are migrated to the switch model' );
update_option( 'wpdesk_settings', wpdesk_sanitize_settings( array( 'sources' => array_fill_keys( array_keys( wpdesk_sources() ), 1 ), 'notify' => 0 ) ) );
ok( array() === wpdesk_settings()['sources_off'], 'all switched on leaves the off list empty' );

/* ---------- Adapters (payload shapes written from each plugin's documented hooks) ---------- */
$before = count( wpdesk_ticket_ids( 'all' ) );

// Generic action
do_action( 'wpdesk_submit', array( 'name' => 'Gen', 'email' => 'g@example.com', 'message' => 'via action', 'source' => 'my-form' ) );
ok( count( wpdesk_ticket_ids( 'all' ) ) === $before + 1, 'generic wpdesk_submit action creates a ticket' );

// Contact Form 7
class WPCF7_Submission {
	public static function get_instance() { return new self(); }
	public function get_posted_data() { return array( '_wpcf7' => '5', 'your-name' => 'Cee', 'your-email' => 'cee@example.com', 'your-message' => 'cf7 msg', 'your-subject' => 'CF7 subject' ); }
}
class WPCF7_ContactForm_Stub { public function title() { return 'Contact form 1'; } }
do_action( 'wpcf7_before_send_mail', new WPCF7_ContactForm_Stub() );
$last = wpdesk_ticket( wpdesk_ticket_ids( 'all' )[0] );
ok( 'cf7' === $last['source'] && 'cee@example.com' === $last['email'] && 'CF7 subject' === $last['subject'] && 'Contact form 1' === $last['form'], 'adapter CF7' );

// WPForms
do_action( 'wpforms_process_complete', array(
	array( 'name' => 'Name', 'type' => 'name', 'value' => 'Wanda Forms' ),
	array( 'name' => 'Email', 'type' => 'email', 'value' => 'wanda@example.com' ),
	array( 'name' => 'Comment or Message', 'type' => 'textarea', 'value' => 'wpforms msg' ),
), array(), array( 'settings' => array( 'form_title' => 'Simple Contact Form' ) ), 42 );
$last = wpdesk_ticket( wpdesk_ticket_ids( 'all' )[0] );
ok( 'wpforms' === $last['source'] && 'Wanda Forms' === $last['name'] && 'Simple Contact Form' === $last['subject'], 'adapter WPForms' );
$cnt = count( wpdesk_ticket_ids( 'all' ) );
do_action( 'wpforms_process_complete', array( array( 'name' => 'Email', 'type' => 'email', 'value' => 'wanda@example.com' ) ), array(), array(), 42 );
ok( count( wpdesk_ticket_ids( 'all' ) ) === $cnt, 'WPForms: same entry id is not imported twice' );

// Gravity Forms
$gf = array( 'title' => 'Quote', 'fields' => array(
	(object) array( 'id' => 1, 'label' => 'Name', 'type' => 'name' ),
	(object) array( 'id' => 2, 'label' => 'Email', 'type' => 'email' ),
	(object) array( 'id' => 3, 'label' => 'Message', 'type' => 'textarea' ),
) );
do_action( 'gform_after_submission', array( 'id' => 9, '1.3' => 'Greta', '1.6' => 'Gravity', '2' => 'greta@example.com', '3' => 'gf msg' ), $gf );
$last = wpdesk_ticket( wpdesk_ticket_ids( 'all' )[0] );
ok( 'gravity' === $last['source'] && 'Greta Gravity' === $last['name'] && 'greta@example.com' === $last['email'], 'adapter Gravity Forms (composite name field)' );

// Fluent Forms
do_action( 'fluentform/submission_inserted', 5, array( '_fluentform_1_fluentformnonce' => 'x', 'names' => 'Fela', 'email' => 'fela@example.com', 'message' => 'ff msg' ), (object) array( 'title' => 'Fluent contact' ) );
$last = wpdesk_ticket( wpdesk_ticket_ids( 'all' )[0] );
ok( 'fluent' === $last['source'] && 'fela@example.com' === $last['email'] && 'Fluent contact' === $last['form'], 'adapter Fluent Forms' );

// Ninja Forms
do_action( 'ninja_forms_after_submission', array( 'settings' => array( 'title' => 'Ninja contact' ), 'fields' => array(
	array( 'key' => 'name', 'label' => 'Name', 'type' => 'textbox', 'value' => 'Nina' ),
	array( 'key' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => 'nina@example.com' ),
	array( 'key' => 'message', 'label' => 'Message', 'type' => 'textarea', 'value' => 'nf msg' ),
	array( 'key' => 'submit', 'label' => 'Submit', 'type' => 'submit', 'value' => 'Submit' ),
) ) );
$last = wpdesk_ticket( wpdesk_ticket_ids( 'all' )[0] );
ok( 'ninja' === $last['source'] && 'Nina' === $last['name'] && ! isset( $last['fields']['Submit'] ), 'adapter Ninja Forms (submit button ignored)' );

// Elementor Pro
class Elementor_Record_Stub {
	public function get( $k ) { return array( 'name' => array( 'title' => 'Name', 'type' => 'text', 'value' => 'Ela' ), 'email' => array( 'title' => 'Email', 'type' => 'email', 'value' => 'ela@example.com' ), 'message' => array( 'title' => 'Message', 'type' => 'textarea', 'value' => 'el msg' ) ); }
	public function get_form_settings( $k ) { return 'Elementor contact'; }
}
do_action( 'elementor_pro/forms/new_record', new Elementor_Record_Stub() );
$last = wpdesk_ticket( wpdesk_ticket_ids( 'all' )[0] );
ok( 'elementor' === $last['source'] && 'Ela' === $last['name'] && 'Elementor contact' === $last['subject'], 'adapter Elementor Pro' );

// A switched-off source creates nothing
update_option( 'wpdesk_settings', wpdesk_sanitize_settings( array( 'sources' => array( 'ninja' => 1 ) ) ) );
$cnt = count( wpdesk_ticket_ids( 'all' ) );
do_action( 'wpforms_process_complete', array( array( 'name' => 'Email', 'type' => 'email', 'value' => 'off@example.com' ) ), array(), array(), 77 );
ok( count( wpdesk_ticket_ids( 'all' ) ) === $cnt, 'switched-off source creates nothing' );
update_option( 'wpdesk_settings', wpdesk_sanitize_settings( array( 'sources' => array_fill_keys( array_keys( wpdesk_sources() ), 1 ), 'notify' => 0 ) ) );

// de-formularz (CPT `zgloszenia`) hook + import
$GLOBALS['types']['zgloszenia'] = array();
$z = wp_insert_post( array( 'post_type' => 'zgloszenia', 'post_title' => 'Jan Kowalski', 'post_content' => 'Awaria prądu', 'post_status' => 'private' ) );
update_post_meta( $z, 'de_email', 'jan.k@example.com' );
update_post_meta( $z, 'de_phone', '500 500 500' );
update_post_meta( $z, 'de_address', 'Poznań, Dębiec' );
update_post_meta( $z, 'de_status', 'nowe' );
do_action( 'de_form_lead_saved', $z );
$tk = wpdesk_ticket( wpdesk_find_ref( 'dfz-' . $z ) );
ok( $tk && 'de-formularz' === $tk['source'] && 'Jan Kowalski' === $tk['name'] && '500 500 500' === $tk['phone'] && 'Poznań, Dębiec' === $tk['fields']['Address'], 'adapter de-formularz (hook)' );
$z2 = wp_insert_post( array( 'post_type' => 'zgloszenia', 'post_title' => 'Stary', 'post_content' => 'archiwum', 'post_status' => 'private' ) );
update_post_meta( $z2, 'de_status', 'zarchiwizowane' );
update_post_meta( $z2, 'de_email', 'stary@example.com' );
$GLOBALS['mails'] = array();
ok( 1 === wpdesk_import_dfz(), 'import: only the not-yet-imported submission is added' );
ok( 0 === wpdesk_import_dfz(), 'import is idempotent' );
ok( 'solved' === wpdesk_ticket( wpdesk_find_ref( 'dfz-' . $z2 ) )['status'] && ! $GLOBALS['mails'], 'import maps status and sends no mail' );

/* ---------- Admin screens ---------- */
$_GET = array( 'page' => 'wp-desk', 'view' => 'all' );
ob_start();
wpdesk_render_inbox();
$html = ob_get_clean();
$_GET = array();
ok( false !== strpos( $html, 'wpd-table' ) && false !== strpos( $html, 'Anna Nowak' ) && false !== strpos( $html, 'wpd-layout' ), 'inbox renders the list table and the layout switch' );

$xss = wpdesk_create_ticket( array( 'name' => '<script>alert(1)</script>', 'email' => 'x@example.com', 'subject' => '"><img src=x onerror=alert(2)>', 'message' => '<b>bold</b> & <script>bad()</script>', 'page' => 'javascript:alert(3)', 'fields' => array( '<i>k</i>' => '<u>v</u>' ), 'silent' => true ) );
$_GET = array( 'page' => 'wp-desk', 'ticket' => (string) $xss );
ob_start();
wpdesk_render_inbox();
$html = ob_get_clean();
ok( false === strpos( $html, '<script>alert' ) && false === strpos( $html, '<img src=x' ), 'ticket view: script and markup in submissions are escaped' );
ok( false === strpos( $html, 'javascript:alert' ), 'ticket view: non-http page URL dropped' );
ok( false !== strpos( $html, 'name="kind"' ) && false !== strpos( $html, 'admin-post.php' ), 'ticket view has the composer' );
ok( 0 === (int) wpdesk_ticket( $xss )['unread'], 'opening a ticket marks it read' );

$_GET = array( 'page' => 'wp-desk', 'view' => 'solved', 's' => '"><script>x</script>' );
ob_start();
wpdesk_render_inbox();
$html = ob_get_clean();
ok( false === strpos( $html, '<script>x</script>' ), 'search text is escaped' );
$_GET = array();

ob_start();
wpdesk_render_settings();
$html = ob_get_clean();
ok( false !== strpos( $html, 'Contact Form 7' ) && false !== strpos( $html, 'wpdesk_save_settings' ) && false !== strpos( $html, 'Import now' ), 'settings page: sources, form, import (zgloszenia present)' );
ok( substr_count( $html, 'wpd-switch' ) >= 9 && false !== strpos( $html, 'name="s[sources][cf7]"' ) && false !== strpos( $html, 'name="s[notify]"' ), 'settings use switches for sources, notifications and auto-reply' );
ok( false !== strpos( $html, 'Not installed on this site' ), 'undetected plugins are labelled' );

/* ---------- Handlers: capability, nonce, flow ---------- */
function run_handler( $action, $post ) {
	$_POST = $post;
	try {
		do_action( 'admin_post_' . $action );
	} catch ( RedirectEx $e ) {
		return $e->getMessage();
	} catch ( Exception $e ) {
		return 'EX:' . $e->getMessage();
	}
	return 'none';
}
$tid = wpdesk_create_ticket( array( 'name' => 'Hand', 'email' => 'hand@example.com', 'message' => 'm', 'silent' => true ) );

$GLOBALS['can'] = false;
ok( 0 === strpos( run_handler( 'wpdesk_reply', array( 'ticket' => $tid, 'body' => 'x', 'kind' => 'reply' ) ), 'EX:die' ), 'reply handler refuses without capability' );
ok( 0 === strpos( run_handler( 'wpdesk_delete', array( 'ticket' => $tid ) ), 'EX:die' ), 'delete handler refuses without capability' );
ok( 0 === strpos( run_handler( 'wpdesk_save_settings', array( 's' => array() ) ), 'EX:die' ), 'settings handler refuses without capability' );
ok( 0 === strpos( run_handler( 'wpdesk_import', array() ), 'EX:die' ), 'import handler refuses without capability' );
$GLOBALS['can'] = true;
$GLOBALS['badnonce'] = true;
ok( 'EX:nonce' === run_handler( 'wpdesk_reply', array( 'ticket' => $tid, 'body' => 'x', 'kind' => 'reply' ) ), 'reply handler rejects a bad nonce' );
ok( 'EX:nonce' === run_handler( 'wpdesk_status', array( 'ticket' => $tid, 'status' => 'solved' ) ), 'status handler rejects a bad nonce' );
$GLOBALS['badnonce'] = false;

$GLOBALS['mails'] = array();
$loc = run_handler( 'wpdesk_reply', array( 'ticket' => $tid, 'body' => 'Hello there', 'kind' => 'reply', 'after' => 'solved', 'view' => 'all' ) );
ok( false !== strpos( $loc, 'notice=sent' ) && 'solved' === wpdesk_ticket( $tid )['status'] && 1 === count( $GLOBALS['mails'] ), 'reply handler: sends, sets chosen status, redirects with notice' );
$GLOBALS['mails'] = array();
$loc = run_handler( 'wpdesk_reply', array( 'ticket' => $tid, 'body' => 'private remark', 'kind' => 'note' ) );
$all = wpdesk_messages( $tid );
ok( false !== strpos( $loc, 'notice=note' ) && ! $GLOBALS['mails'] && 'note' === end( $all )['dir'], 'note handler: stored, never mailed' );
$loc = run_handler( 'wpdesk_reply', array( 'ticket' => $tid, 'body' => 'They answered', 'kind' => 'incoming' ) );
ok( false !== strpos( $loc, 'notice=logged' ) && 'open' === wpdesk_ticket( $tid )['status'] && ! $GLOBALS['mails'], 'log-customer-reply handler: stored, reopens, no mail' );
ok( false !== strpos( run_handler( 'wpdesk_reply', array( 'ticket' => $tid, 'body' => '  ', 'kind' => 'reply' ) ), 'notice=empty' ), 'empty body is rejected with a notice' );
ok( false !== strpos( run_handler( 'wpdesk_status', array( 'ticket' => $tid, 'status' => 'pending', 'view' => 'nope' ) ), 'view=active' ) && 'pending' === wpdesk_ticket( $tid )['status'], 'status handler: updates, unknown view falls back' );
$GLOBALS['mail_fail'] = true;
$loc = run_handler( 'wpdesk_reply', array( 'ticket' => $tid, 'body' => 'will fail', 'kind' => 'reply' ) );
ok( false !== strpos( $loc, 'notice=unsent' ), 'failed delivery shows the warning notice' );
$GLOBALS['mail_fail'] = false;
run_handler( 'wpdesk_save_settings', array( 's' => array( 'sources' => array( 'cf7' => '1' ), 'signature' => 'Sig' ) ) );
ok( ! in_array( 'cf7', wpdesk_settings()['sources_off'], true ) && in_array( 'gravity', wpdesk_settings()['sources_off'], true ) && 'Sig' === wpdesk_settings()['signature'], 'settings handler saves sanitized values' );
$msgsBefore = count( $GLOBALS['posts'] );
run_handler( 'wpdesk_delete', array( 'ticket' => $tid ) );
ok( null === wpdesk_ticket( $tid ) && count( $GLOBALS['posts'] ) < $msgsBefore - 1, 'delete handler removes the ticket and its messages' );
ok( false === wpdesk_set_status( $z, 'open' ), 'foreign post types are not treated as tickets' );


/* ---------- Layouts: list, board, detection, bulk, drag & drop ---------- */
$GLOBALS['umeta'] = array();
$_GET = array();
ok( 'list' === wpdesk_layout(), 'default layout is the list' );
$_GET = array( 'layout' => 'board' );
ok( 'board' === wpdesk_layout(), 'layout=board switches' );
$_GET = array();
ok( 'board' === wpdesk_layout(), 'the layout choice is remembered per user' );
$_GET = array( 'layout' => 'evil' );
ok( 'board' === wpdesk_layout(), 'an unknown layout value is ignored' );

$_GET = array( 'page' => 'wp-desk' );
ob_start(); wpdesk_render_inbox(); $html = ob_get_clean();
ok( false !== strpos( $html, 'class="wpd-board"' ) && 4 === substr_count( $html, 'class="wpd-col is-' ), 'board layout: four status columns' );
ok( false !== strpos( $html, 'draggable="true"' ) && false !== strpos( $html, 'data-status="solved"' ), 'board cards are draggable, columns carry their status' );
$bx = wpdesk_create_ticket( array( 'name' => '<b>X</b>', 'email' => 'bx@example.com', 'subject' => '<img src=x onerror=1>', 'message' => 'm', 'silent' => true ) );
ob_start(); wpdesk_render_inbox(); $html = ob_get_clean();
ok( false === strpos( $html, '<img src=x' ) && false === strpos( $html, '<b>X</b>' ), 'board: card content is escaped' );
$_GET = array( 'page' => 'wp-desk', 'layout' => 'list' );
ob_start(); wpdesk_render_inbox(); $html = ob_get_clean();
ok( false !== strpos( $html, 'name="ids[]"' ) && false !== strpos( $html, 'value="status:solved"' ) && false !== strpos( $html, 'value="delete"' ), 'list: checkboxes and bulk actions' );
ok( false !== strpos( $html, 'wpd-state is-' ) && false !== strpos( $html, 'wpd-tag' ), 'list: status pill and source tag columns' );

// pagination
$GLOBALS['mails'] = array();
for ( $i = 0; $i < 30; $i++ ) { wpdesk_create_ticket( array( 'name' => 'Bulk ' . $i, 'email' => 'b' . $i . '@example.com', 'message' => 'x', 'silent' => true ) ); }
$_GET = array( 'page' => 'wp-desk', 'view' => 'all', 'paged' => '2' );
ob_start(); wpdesk_render_inbox(); $html = ob_get_clean();
ok( false !== strpos( $html, 'wpd-pager' ) && substr_count( $html, 'name="ids[]"' ) <= WPDESK_PER_PAGE, 'list is paginated' );
$_GET = array();

// bulk handler
$ids = array_slice( wpdesk_ticket_ids( 'new' ), 0, 3 );
$loc = run_handler( 'wpdesk_bulk', array( 'bulk' => 'status:solved', 'ids' => $ids, 'view' => 'all' ) );
$allsolved = true;
foreach ( $ids as $i ) { if ( 'solved' !== wpdesk_ticket( $i )['status'] ) { $allsolved = false; } }
ok( $allsolved && false !== strpos( $loc, 'notice=bulk' ), 'bulk: status applied to every ticked ticket' );
$before = count( wpdesk_ticket_ids( 'all' ) );
run_handler( 'wpdesk_bulk', array( 'bulk' => 'delete', 'ids' => array( $ids[0], 999999 ) ) );
ok( count( wpdesk_ticket_ids( 'all' ) ) === $before - 1, 'bulk: delete removes only real tickets' );
$st0 = wpdesk_ticket( $ids[1] )['status'];
run_handler( 'wpdesk_bulk', array( 'bulk' => 'status:bogus', 'ids' => array( $ids[1] ) ) );
ok( wpdesk_ticket( $ids[1] )['status'] === $st0, 'bulk: unknown status ignored' );
$GLOBALS['can'] = false;
ok( 0 === strpos( run_handler( 'wpdesk_bulk', array( 'bulk' => 'delete', 'ids' => array( $ids[1] ) ) ), 'EX:die' ) && null !== wpdesk_ticket( $ids[1] ), 'bulk refuses without capability' );
$GLOBALS['can'] = true;

// board drag & drop endpoint
function run_ajax( $post ) {
	$_POST = $post;
	try { do_action( 'wp_ajax_wpdesk_move' ); } catch ( JsonEx $e ) { return $e; } catch ( Exception $e ) { return $e->getMessage(); }
	return null;
}
$mv = wpdesk_create_ticket( array( 'name' => 'Mover', 'email' => 'mv@example.com', 'message' => 'm', 'silent' => true ) );
$r  = run_ajax( array( 'ticket' => $mv, 'status' => 'pending' ) );
ok( $r instanceof JsonEx && $r->ok && 'pending' === wpdesk_ticket( $mv )['status'] && ! wpdesk_ticket( $mv )['unread'], 'board move: status changed and ticket marked read' );
$r = run_ajax( array( 'ticket' => $mv, 'status' => 'nope' ) );
ok( $r instanceof JsonEx && ! $r->ok && 'pending' === wpdesk_ticket( $mv )['status'], 'board move: invalid status rejected' );
$GLOBALS['badnonce'] = true;
ok( 'nonce' === run_ajax( array( 'ticket' => $mv, 'status' => 'solved' ) ), 'board move: bad nonce rejected' );
$GLOBALS['badnonce'] = false;
$GLOBALS['can'] = false;
$r = run_ajax( array( 'ticket' => $mv, 'status' => 'solved' ) );
ok( $r instanceof JsonEx && ! $r->ok && 'pending' === wpdesk_ticket( $mv )['status'], 'board move: refused without capability' );
$GLOBALS['can'] = true;

// form detection
$GLOBALS['types']['wpcf7_contact_form'] = array();
wp_insert_post( array( 'post_type' => 'wpcf7_contact_form', 'post_title' => 'Contact form 1' ) );
wp_insert_post( array( 'post_type' => 'wpcf7_contact_form', 'post_title' => 'Quote form' ) );
eval( 'class WPCF7_ContactForm {}' );
if ( ! function_exists( 'de_fz_create' ) ) { eval( 'function de_fz_create() {}' ); }
$det = wpdesk_detect_forms();
ok( isset( $det['cf7'] ) && array( 'Contact form 1', 'Quote form' ) === $det['cf7'], 'detection: Contact Form 7 forms are listed by title' );
ok( isset( $det['de-formularz'] ), 'detection: de-formularz found by its function' );
ok( ! isset( $det['wpforms'] ) && ! isset( $det['gravity'] ), 'detection: missing plugins are not reported' );
add_filter( 'wpdesk_detected_forms', function ( $d ) { $d['custom'] = array( 'X' ); return $d; } );
ok( isset( wpdesk_detect_forms()['custom'] ), 'detection result is filterable' );
$cnt = wpdesk_source_counts();
ok( ! empty( $cnt['cf7'] ), 'tickets per source are counted' );
ob_start(); wpdesk_render_settings(); $html = ob_get_clean();
ok( false !== strpos( $html, '2 forms: Contact form 1, Quote form' ) && false !== strpos( $html, 'ticket' ), 'settings list the forms found and the ticket count per source' );

/* ---------- Menu ---------- */
do_action( 'admin_menu' );
ok( count( $GLOBALS['menus'] ) === 3 && 'wp-desk' === $GLOBALS['menus'][0][1], 'menu: top-level Desk with Inbox and Settings' );
$cap = apply_filters( 'wpdesk_capability', 'manage_options' );
ok( 'manage_options' === $cap && 'manage_options' === wpdesk_cap(), 'default capability is manage_options (filterable)' );

echo $fails ? "\nBŁĘDY: $fails\n" : "\nALL OK\n";
exit( $fails ? 1 : 0 );
