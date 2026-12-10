<?php
/**
 * Admin: menu, inbox screen (views, ticket list, conversation, composer) and form handlers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Menu and assets ---------- */
add_action(
	'admin_menu',
	function () {
		$n     = wpdesk_unread_count();
		$title = esc_html__( 'Desk', 'wp-desk' ) . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' );
		add_menu_page( __( 'Desk', 'wp-desk' ), $title, wpdesk_cap(), 'wp-desk', 'wpdesk_render_inbox', 'dashicons-email-alt', 26 );
		add_submenu_page( 'wp-desk', __( 'Inbox', 'wp-desk' ), __( 'Inbox', 'wp-desk' ), wpdesk_cap(), 'wp-desk', 'wpdesk_render_inbox' );
		add_submenu_page( 'wp-desk', __( 'Settings', 'wp-desk' ), __( 'Settings', 'wp-desk' ), wpdesk_cap(), 'wp-desk-settings', 'wpdesk_render_settings' );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( false === strpos( (string) $hook, 'wp-desk' ) ) {
			return;
		}
		wp_enqueue_style( 'wp-desk', WPDESK_URL . 'assets/admin.css', array(), '1' );
		wp_enqueue_script( 'wp-desk', WPDESK_URL . 'assets/admin.js', array(), '1', true );
	}
);

/* ---------- Shared pieces ---------- */
function wpdesk_render_head( $title, $sub = '' ) {
	?>
	<header class="wpd-head">
		<img class="wpd-logo" src="<?php echo esc_url( WPDESK_URL . 'assets/wp-desk-icon.svg' ); ?>" alt="" width="44" height="44">
		<div>
			<h1><?php echo esc_html( $title ); ?></h1>
			<?php if ( '' !== $sub ) : ?>
				<p class="wpd-sub"><?php echo esc_html( $sub ); ?></p>
			<?php endif; ?>
		</div>
	</header>
	<?php
}

function wpdesk_notices() {
	return array(
		'sent'     => array( 'success', __( 'Reply sent.', 'wp-desk' ) ),
		'unsent'   => array( 'warning', __( 'The reply was saved, but the e-mail could not be sent. Check the customer’s address and your mail setup.', 'wp-desk' ) ),
		'note'     => array( 'success', __( 'Note added.', 'wp-desk' ) ),
		'logged'   => array( 'success', __( 'Customer reply logged.', 'wp-desk' ) ),
		'status'   => array( 'success', __( 'Status updated.', 'wp-desk' ) ),
		'deleted'  => array( 'success', __( 'Ticket deleted.', 'wp-desk' ) ),
		'saved'    => array( 'success', __( 'Settings saved.', 'wp-desk' ) ),
		'imported' => array( 'success', __( 'Import finished.', 'wp-desk' ) ),
		'empty'    => array( 'error', __( 'Write something first.', 'wp-desk' ) ),
	);
}

function wpdesk_render_notice() {
	$all = wpdesk_notices();
	$key = wpdesk_req( 'notice' );
	if ( ! isset( $all[ $key ] ) ) {
		return;
	}
	$count = wpdesk_req( 'n' );
	$text  = $all[ $key ][1];
	if ( 'imported' === $key && '' !== $count ) {
		/* translators: %d: number of imported tickets */
		$text = sprintf( __( 'Import finished: %d new tickets.', 'wp-desk' ), (int) $count );
	}
	printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $all[ $key ][0] ), esc_html( $text ) );
}

function wpdesk_when( $ts ) {
	if ( ! $ts ) {
		return '';
	}
	if ( time() - $ts < DAY_IN_SECONDS * 7 ) {
		/* translators: %s: time difference, e.g. "3 hours" */
		return sprintf( __( '%s ago', 'wp-desk' ), human_time_diff( $ts, time() ) );
	}
	return wp_date( 'j M Y', $ts );
}

function wpdesk_views() {
	$st = wpdesk_statuses();
	return array(
		'active'  => __( 'All active', 'wp-desk' ),
		'new'     => $st['new'],
		'open'    => $st['open'],
		'pending' => $st['pending'],
		'solved'  => $st['solved'],
		'all'     => __( 'Everything', 'wp-desk' ),
	);
}

/* ---------- Inbox ---------- */
function wpdesk_render_inbox() {
	if ( ! current_user_can( wpdesk_cap() ) ) {
		wp_die( esc_html__( 'You do not have permission to open the desk.', 'wp-desk' ) );
	}
	$views  = wpdesk_views();
	$view   = wpdesk_req( 'view', 'active' );
	$view   = isset( $views[ $view ] ) ? $view : 'active';
	$search = wpdesk_req( 's' );
	$open   = (int) wpdesk_req( 'ticket' );
	$ticket = $open ? wpdesk_ticket( $open ) : null;
	if ( $ticket && $ticket['unread'] ) {
		update_post_meta( $ticket['id'], '_wd_unread', 0 );
		$ticket['unread'] = false;
	}
	$counts = wpdesk_counts();
	$ids    = wpdesk_ticket_ids( $view, $search );
	?>
	<div class="wrap wpd">
		<?php wpdesk_render_head( __( 'Desk', 'wp-desk' ), __( 'Every form submission, one conversation at a time.', 'wp-desk' ) ); ?>
		<?php wpdesk_render_notice(); ?>

		<div class="wpd-shell">
			<nav class="wpd-nav" aria-label="<?php esc_attr_e( 'Views', 'wp-desk' ); ?>">
				<?php foreach ( $views as $k => $label ) : ?>
					<a class="wpd-nav-item <?php echo $k === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( wpdesk_url( array( 'view' => $k ) ) ); ?>">
						<span><?php echo esc_html( $label ); ?></span>
						<b><?php echo (int) $counts[ $k ]; ?></b>
					</a>
				<?php endforeach; ?>
			</nav>

			<section class="wpd-list" aria-label="<?php esc_attr_e( 'Tickets', 'wp-desk' ); ?>">
				<form class="wpd-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="wp-desk">
					<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, e-mail, subject, text…', 'wp-desk' ); ?>">
				</form>
				<?php if ( ! $ids ) : ?>
					<div class="wpd-empty">
						<p><strong><?php echo '' !== $search ? esc_html__( 'Nothing matches your search.', 'wp-desk' ) : esc_html__( 'Nothing here.', 'wp-desk' ); ?></strong></p>
						<p class="wpd-muted"><?php esc_html_e( 'New submissions from your forms show up here automatically.', 'wp-desk' ); ?></p>
					</div>
				<?php endif; ?>
				<ul>
					<?php
					foreach ( array_slice( $ids, 0, 200 ) as $id ) :
						$t = wpdesk_ticket( $id );
						if ( ! $t ) {
							continue;
						}
						$msgs    = wpdesk_messages( $id );
						$last    = $msgs ? end( $msgs ) : array( 'body' => '' );
						$snippet = wp_trim_words( (string) $last['body'], 14, '…' );
						?>
						<li>
							<a class="wpd-row <?php echo $id === $open ? 'is-current' : ''; ?> <?php echo $t['unread'] ? 'is-unread' : ''; ?>" href="<?php echo esc_url( wpdesk_url( array( 'view' => $view, 's' => $search, 'ticket' => $id ) ) ); ?>">
								<span class="wpd-avatar" style="--h:<?php echo (int) wpdesk_hue( $t['email'] . $t['name'] ); ?>"><?php echo esc_html( wpdesk_initials( $t['name'] ) ); ?></span>
								<span class="wpd-row-main">
									<span class="wpd-row-top"><strong><?php echo esc_html( $t['name'] ); ?></strong><time><?php echo esc_html( wpdesk_when( $t['last'] ) ); ?></time></span>
									<span class="wpd-row-subject"><?php echo esc_html( $t['subject'] ); ?></span>
									<span class="wpd-row-snippet"><?php echo esc_html( $snippet ); ?></span>
								</span>
								<span class="wpd-dot is-<?php echo esc_attr( $t['status'] ); ?>" title="<?php echo esc_attr( wpdesk_statuses()[ $t['status'] ] ); ?>"></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>

			<section class="wpd-detail">
				<?php
				if ( $ticket ) {
					wpdesk_render_ticket( $ticket, $view, $search );
				} else {
					?>
					<div class="wpd-empty wpd-empty-big">
						<img src="<?php echo esc_url( WPDESK_URL . 'assets/wp-desk-icon.svg' ); ?>" alt="" width="72" height="72">
						<p><strong><?php esc_html_e( 'Select a ticket', 'wp-desk' ); ?></strong></p>
						<p class="wpd-muted"><?php esc_html_e( 'Pick a conversation on the left to read it and reply.', 'wp-desk' ); ?></p>
					</div>
					<?php
				}
				?>
			</section>
		</div>
	</div>
	<?php
}

function wpdesk_render_ticket( $t, $view, $search ) {
	$msgs   = wpdesk_messages( $t['id'] );
	$srcs   = wpdesk_sources();
	$source = isset( $srcs[ $t['source'] ] ) ? $srcs[ $t['source'] ]['label'] : ( '' !== $t['source'] ? $t['source'] : __( 'API', 'wp-desk' ) );
	$s      = wpdesk_settings();
	?>
	<header class="wpd-ticket-head">
		<div>
			<h2><?php echo esc_html( $t['subject'] ); ?></h2>
			<p class="wpd-muted">#<?php echo (int) $t['number']; ?> · <?php echo esc_html( $t['name'] ); ?><?php echo '' !== $t['email'] ? ' &lt;' . esc_html( $t['email'] ) . '&gt;' : ''; ?></p>
		</div>
		<form class="wpd-status" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wpdesk_status">
			<input type="hidden" name="ticket" value="<?php echo (int) $t['id']; ?>">
			<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
			<?php wp_nonce_field( 'wpdesk_status_' . $t['id'] ); ?>
			<select name="status" aria-label="<?php esc_attr_e( 'Status', 'wp-desk' ); ?>">
				<?php foreach ( wpdesk_statuses() as $k => $label ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $t['status'], $k ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button"><?php esc_html_e( 'Update', 'wp-desk' ); ?></button>
		</form>
	</header>

	<div class="wpd-ticket-body">
		<div class="wpd-thread">
			<?php foreach ( $msgs as $m ) : ?>
				<?php
				$who = __( 'Internal note', 'wp-desk' );
				if ( 'in' === $m['dir'] ) {
					$who = $t['name'];
				} elseif ( 'out' === $m['dir'] ) {
					$u   = $m['author'] ? get_userdata( $m['author'] ) : false;
					$who = $u ? $u->display_name : __( 'You', 'wp-desk' );
				}
				?>
				<article class="wpd-msg is-<?php echo esc_attr( $m['dir'] ); ?>">
					<header>
						<strong><?php echo esc_html( $who ); ?></strong>
						<time title="<?php echo esc_attr( wp_date( 'j M Y H:i', $m['time'] ) ); ?>"><?php echo esc_html( wpdesk_when( $m['time'] ) ); ?></time>
						<?php if ( 'out' === $m['dir'] && ! $m['sent'] ) : ?>
							<span class="wpd-pill is-bad"><?php esc_html_e( 'Not delivered', 'wp-desk' ); ?></span>
						<?php endif; ?>
					</header>
					<div class="wpd-msg-body"><?php echo nl2br( esc_html( $m['body'] ) ); ?></div>
				</article>
			<?php endforeach; ?>
		</div>

		<form class="wpd-composer" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wpdesk_reply">
			<input type="hidden" name="ticket" value="<?php echo (int) $t['id']; ?>">
			<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
			<?php wp_nonce_field( 'wpdesk_reply_' . $t['id'] ); ?>
			<div class="wpd-tabs" role="radiogroup">
				<label><input type="radio" name="kind" value="reply" checked> <span><?php esc_html_e( 'Reply', 'wp-desk' ); ?></span></label>
				<label><input type="radio" name="kind" value="note"> <span><?php esc_html_e( 'Internal note', 'wp-desk' ); ?></span></label>
				<label><input type="radio" name="kind" value="incoming"> <span><?php esc_html_e( 'Log customer reply', 'wp-desk' ); ?></span></label>
			</div>
			<textarea name="body" rows="6" required placeholder="<?php echo esc_attr( '' !== $t['email'] ? sprintf( /* translators: %s: e-mail address */ __( 'Write to %s…', 'wp-desk' ), $t['email'] ) : __( 'Write…', 'wp-desk' ) ); ?>"></textarea>
			<div class="wpd-composer-foot">
				<label class="wpd-after"><?php esc_html_e( 'After sending, set status to', 'wp-desk' ); ?>
					<select name="after">
						<?php foreach ( wpdesk_statuses() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['after_reply'], $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button class="button button-primary"><?php esc_html_e( 'Send', 'wp-desk' ); ?></button>
			</div>
			<?php if ( '' === $t['email'] ) : ?>
				<p class="wpd-muted"><?php esc_html_e( 'This ticket has no e-mail address, so a reply cannot be delivered. You can still add notes.', 'wp-desk' ); ?></p>
			<?php endif; ?>
		</form>

		<aside class="wpd-info">
			<h3><?php esc_html_e( 'Details', 'wp-desk' ); ?></h3>
			<dl>
				<dt><?php esc_html_e( 'Source', 'wp-desk' ); ?></dt><dd><?php echo esc_html( $source ); ?><?php echo '' !== $t['form'] ? ' · ' . esc_html( $t['form'] ) : ''; ?></dd>
				<?php if ( '' !== $t['email'] ) : ?><dt><?php esc_html_e( 'E-mail', 'wp-desk' ); ?></dt><dd><a href="mailto:<?php echo esc_attr( $t['email'] ); ?>"><?php echo esc_html( $t['email'] ); ?></a></dd><?php endif; ?>
				<?php if ( '' !== $t['phone'] ) : ?><dt><?php esc_html_e( 'Phone', 'wp-desk' ); ?></dt><dd><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $t['phone'] ) ); ?>"><?php echo esc_html( $t['phone'] ); ?></a></dd><?php endif; ?>
				<?php if ( '' !== $t['page'] ) : ?><dt><?php esc_html_e( 'Page', 'wp-desk' ); ?></dt><dd><a href="<?php echo esc_url( $t['page'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $t['page'] ); ?></a></dd><?php endif; ?>
				<?php foreach ( $t['fields'] as $label => $value ) : ?>
					<dt><?php echo esc_html( $label ); ?></dt><dd><?php echo nl2br( esc_html( $value ) ); ?></dd>
				<?php endforeach; ?>
			</dl>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Delete this ticket and its whole conversation?', 'wp-desk' ); ?>">
				<input type="hidden" name="action" value="wpdesk_delete">
				<input type="hidden" name="ticket" value="<?php echo (int) $t['id']; ?>">
				<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
				<?php wp_nonce_field( 'wpdesk_delete_' . $t['id'] ); ?>
				<button class="button-link wpd-danger"><?php esc_html_e( 'Delete ticket', 'wp-desk' ); ?></button>
			</form>
		</aside>
	</div>
	<?php
}

/* ---------- Handlers ---------- */
function wpdesk_guard( $action ) {
	if ( ! current_user_can( wpdesk_cap() ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'wp-desk' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( $action );
}

function wpdesk_back( $args = array() ) {
	wp_safe_redirect( wpdesk_url( $args ) );
	exit;
}

function wpdesk_view_arg() {
	$v = wpdesk_post( 'view', 'active' );
	return isset( wpdesk_views()[ $v ] ) ? $v : 'active';
}

add_action(
	'admin_post_wpdesk_reply',
	function () {
		$id = (int) wpdesk_post( 'ticket' );
		wpdesk_guard( 'wpdesk_reply_' . $id );
		$t    = wpdesk_ticket( $id );
		$body = trim( wpdesk_post_text( 'body' ) );
		$view = wpdesk_view_arg();
		if ( ! $t ) {
			wpdesk_back( array( 'view' => $view ) );
		}
		$args = array(
			'view'   => $view,
			'ticket' => $id,
		);
		if ( '' === $body ) {
			wpdesk_back( $args + array( 'notice' => 'empty' ) );
		}
		$kind = wpdesk_post( 'kind', 'reply' );
		if ( 'note' === $kind ) {
			wpdesk_add_message( $id, 'note', $body, array( 'author' => get_current_user_id() ) );
			wpdesk_back( $args + array( 'notice' => 'note' ) );
		}
		if ( 'incoming' === $kind ) {
			wpdesk_add_message( $id, 'in', $body );
			update_post_meta( $id, '_wd_unread', 0 );
			if ( in_array( $t['status'], array( 'pending', 'solved' ), true ) ) {
				wpdesk_set_status( $id, 'open' );
			}
			wpdesk_back( $args + array( 'notice' => 'logged' ) );
		}
		$after = wpdesk_post( 'after' );
		$r     = wpdesk_send_reply( $id, $body, isset( wpdesk_statuses()[ $after ] ) ? $after : '' );
		wpdesk_back( $args + array( 'notice' => $r['sent'] ? 'sent' : 'unsent' ) );
	}
);

add_action(
	'admin_post_wpdesk_status',
	function () {
		$id = (int) wpdesk_post( 'ticket' );
		wpdesk_guard( 'wpdesk_status_' . $id );
		wpdesk_set_status( $id, wpdesk_post( 'status' ) );
		wpdesk_back(
			array(
				'view'   => wpdesk_view_arg(),
				'ticket' => $id,
				'notice' => 'status',
			)
		);
	}
);

add_action(
	'admin_post_wpdesk_delete',
	function () {
		$id = (int) wpdesk_post( 'ticket' );
		wpdesk_guard( 'wpdesk_delete_' . $id );
		wpdesk_delete_ticket( $id );
		wpdesk_back(
			array(
				'view'   => wpdesk_view_arg(),
				'notice' => 'deleted',
			)
		);
	}
);

add_action(
	'admin_post_wpdesk_save_settings',
	function () {
		wpdesk_guard( 'wpdesk_settings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field in wpdesk_sanitize_settings().
		$raw = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array();
		update_option( 'wpdesk_settings', wpdesk_sanitize_settings( $raw ) );
		wp_safe_redirect( add_query_arg( array( 'page' => 'wp-desk-settings', 'notice' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}
);

add_action(
	'admin_post_wpdesk_import',
	function () {
		wpdesk_guard( 'wpdesk_import' );
		$n = wpdesk_import_dfz();
		wp_safe_redirect( add_query_arg( array( 'page' => 'wp-desk-settings', 'notice' => 'imported', 'n' => $n ), admin_url( 'admin.php' ) ) );
		exit;
	}
);
