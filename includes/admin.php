<?php
/**
 * Admin: menu, inbox (list and board layouts), ticket page and form handlers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WPDESK_PER_PAGE = 25;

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
		wp_enqueue_style( 'wp-desk', WPDESK_URL . 'assets/admin.css', array(), '2' );
		wp_enqueue_script( 'wp-desk', WPDESK_URL . 'assets/admin.js', array(), '2', true );
		wp_localize_script(
			'wp-desk',
			'wpdesk',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'wpdesk_move' ),
				'error' => __( 'Could not move the ticket. Reload the page and try again.', 'wp-desk' ),
			)
		);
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
		'bulk'     => array( 'success', __( 'Tickets updated.', 'wp-desk' ) ),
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
		'active'  => __( 'Active', 'wp-desk' ),
		'new'     => $st['new'],
		'open'    => $st['open'],
		'pending' => $st['pending'],
		'solved'  => $st['solved'],
		'all'     => __( 'All', 'wp-desk' ),
	);
}

function wpdesk_source_label( $key ) {
	$srcs = wpdesk_sources();
	if ( isset( $srcs[ $key ] ) ) {
		return $srcs[ $key ]['label'];
	}
	return '' !== $key ? $key : __( 'API', 'wp-desk' );
}

function wpdesk_status_pill( $status ) {
	$all = wpdesk_statuses();
	$lbl = isset( $all[ $status ] ) ? $all[ $status ] : $status;
	return '<span class="wpd-state is-' . esc_attr( $status ) . '">' . esc_html( $lbl ) . '</span>';
}

function wpdesk_last_snippet( $id, $words = 14 ) {
	$msgs = wpdesk_messages( $id );
	$last = $msgs ? end( $msgs ) : array( 'body' => '' );
	return wp_trim_words( (string) $last['body'], $words, '…' );
}

/* ---------- Inbox ---------- */
function wpdesk_render_inbox() {
	if ( ! current_user_can( wpdesk_cap() ) ) {
		wp_die( esc_html__( 'You do not have permission to open the desk.', 'wp-desk' ) );
	}
	$open = (int) wpdesk_req( 'ticket' );
	$t    = $open ? wpdesk_ticket( $open ) : null;
	?>
	<div class="wrap wpd">
		<?php wpdesk_render_head( __( 'Desk', 'wp-desk' ), __( 'Every form submission, one conversation at a time.', 'wp-desk' ) ); ?>
		<?php wpdesk_render_notice(); ?>
		<?php
		if ( $t ) {
			wpdesk_render_ticket_page( $t );
		} else {
			wpdesk_render_inbox_main();
		}
		?>
	</div>
	<?php
}

function wpdesk_render_inbox_main() {
	$layout = wpdesk_layout();
	$views  = wpdesk_views();
	$view   = wpdesk_req( 'view', 'active' );
	$view   = isset( $views[ $view ] ) ? $view : 'active';
	$search = wpdesk_req( 's' );
	$counts = wpdesk_counts();
	$keep   = array(
		'view' => $view,
		's'    => $search,
	);
	?>
	<div class="wpd-toolbar">
		<?php if ( 'list' === $layout ) : ?>
			<nav class="wpd-tabs-nav" aria-label="<?php esc_attr_e( 'Views', 'wp-desk' ); ?>">
				<?php foreach ( $views as $k => $label ) : ?>
					<a class="<?php echo $k === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( wpdesk_url( array( 'view' => $k, 's' => $search ) ) ); ?>">
						<?php echo esc_html( $label ); ?> <b><?php echo (int) $counts[ $k ]; ?></b>
					</a>
				<?php endforeach; ?>
			</nav>
		<?php else : ?>
			<p class="wpd-board-note"><?php esc_html_e( 'Drag a card to another column to change its status.', 'wp-desk' ); ?></p>
		<?php endif; ?>
		<div class="wpd-tools">
			<form class="wpd-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="wp-desk">
				<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search tickets…', 'wp-desk' ); ?>" aria-label="<?php esc_attr_e( 'Search tickets', 'wp-desk' ); ?>">
			</form>
			<div class="wpd-layout" role="group" aria-label="<?php esc_attr_e( 'Layout', 'wp-desk' ); ?>">
				<a class="<?php echo 'list' === $layout ? 'is-active' : ''; ?>" href="<?php echo esc_url( wpdesk_url( $keep + array( 'layout' => 'list' ) ) ); ?>"><span class="dashicons dashicons-list-view" aria-hidden="true"></span> <?php esc_html_e( 'List', 'wp-desk' ); ?></a>
				<a class="<?php echo 'board' === $layout ? 'is-active' : ''; ?>" href="<?php echo esc_url( wpdesk_url( $keep + array( 'layout' => 'board' ) ) ); ?>"><span class="dashicons dashicons-columns" aria-hidden="true"></span> <?php esc_html_e( 'Board', 'wp-desk' ); ?></a>
			</div>
		</div>
	</div>
	<?php
	if ( 'board' === $layout ) {
		wpdesk_render_board( $search );
	} else {
		wpdesk_render_list( $view, $search );
	}
}

function wpdesk_render_list( $view, $search ) {
	$ids   = wpdesk_ticket_ids( $view, $search );
	$total = count( $ids );
	$pages = max( 1, (int) ceil( $total / WPDESK_PER_PAGE ) );
	$paged = min( $pages, max( 1, (int) wpdesk_req( 'paged', 1 ) ) );
	$slice = array_slice( $ids, ( $paged - 1 ) * WPDESK_PER_PAGE, WPDESK_PER_PAGE );
	?>
	<form class="wpd-listform" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm-delete="<?php esc_attr_e( 'Delete the selected tickets and their conversations?', 'wp-desk' ); ?>">
		<input type="hidden" name="action" value="wpdesk_bulk">
		<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
		<?php wp_nonce_field( 'wpdesk_bulk' ); ?>
		<div class="wpd-bulk">
			<select name="bulk" aria-label="<?php esc_attr_e( 'Bulk action', 'wp-desk' ); ?>">
				<option value=""><?php esc_html_e( 'Bulk actions', 'wp-desk' ); ?></option>
				<?php foreach ( wpdesk_statuses() as $k => $label ) : ?>
					<option value="status:<?php echo esc_attr( $k ); ?>"><?php echo esc_html( sprintf( /* translators: %s: status */ __( 'Mark as %s', 'wp-desk' ), $label ) ); ?></option>
				<?php endforeach; ?>
				<option value="delete"><?php esc_html_e( 'Delete', 'wp-desk' ); ?></option>
			</select>
			<button class="button"><?php esc_html_e( 'Apply', 'wp-desk' ); ?></button>
			<span class="wpd-muted">
				<?php
				/* translators: %d: number of tickets */
				echo esc_html( sprintf( _n( '%d ticket', '%d tickets', $total, 'wp-desk' ), $total ) );
				?>
			</span>
		</div>

		<div class="wpd-table-wrap">
			<table class="wpd-table">
				<thead>
					<tr>
						<th class="c-check"><input type="checkbox" data-select-all aria-label="<?php esc_attr_e( 'Select all', 'wp-desk' ); ?>"></th>
						<th class="c-num"><?php esc_html_e( 'Ticket', 'wp-desk' ); ?></th>
						<th class="c-subject"><?php esc_html_e( 'Subject', 'wp-desk' ); ?></th>
						<th class="c-from"><?php esc_html_e( 'From', 'wp-desk' ); ?></th>
						<th class="c-source"><?php esc_html_e( 'Source', 'wp-desk' ); ?></th>
						<th class="c-status"><?php esc_html_e( 'Status', 'wp-desk' ); ?></th>
						<th class="c-last"><?php esc_html_e( 'Last activity', 'wp-desk' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $slice ) : ?>
						<tr><td colspan="7" class="wpd-empty">
							<strong><?php echo '' !== $search ? esc_html__( 'Nothing matches your search.', 'wp-desk' ) : esc_html__( 'No tickets here.', 'wp-desk' ); ?></strong><br>
							<span class="wpd-muted"><?php esc_html_e( 'New submissions from your forms show up here automatically.', 'wp-desk' ); ?></span>
						</td></tr>
					<?php endif; ?>
					<?php
					foreach ( $slice as $id ) :
						$t = wpdesk_ticket( $id );
						if ( ! $t ) {
							continue;
						}
						?>
						<tr class="<?php echo $t['unread'] ? 'is-unread' : ''; ?>">
							<td class="c-check"><input type="checkbox" name="ids[]" value="<?php echo (int) $id; ?>" aria-label="<?php echo esc_attr( $t['subject'] ); ?>"></td>
							<td class="c-num">#<?php echo (int) $t['number']; ?></td>
							<td class="c-subject">
								<a class="wpd-subject" href="<?php echo esc_url( wpdesk_url( array( 'ticket' => $id, 'view' => $view, 's' => $search ) ) ); ?>"><?php echo esc_html( $t['subject'] ); ?></a>
								<span class="wpd-snippet"><?php echo esc_html( wpdesk_last_snippet( $id, 16 ) ); ?></span>
							</td>
							<td class="c-from">
								<span class="wpd-avatar" style="--h:<?php echo (int) wpdesk_hue( $t['email'] . $t['name'] ); ?>"><?php echo esc_html( wpdesk_initials( $t['name'] ) ); ?></span>
								<span class="wpd-from"><strong><?php echo esc_html( $t['name'] ); ?></strong><span class="wpd-muted"><?php echo esc_html( $t['email'] ); ?></span></span>
							</td>
							<td class="c-source"><span class="wpd-tag"><?php echo esc_html( wpdesk_source_label( $t['source'] ) ); ?></span></td>
							<td class="c-status"><?php echo wp_kses_post( wpdesk_status_pill( $t['status'] ) ); ?></td>
							<td class="c-last"><?php echo esc_html( wpdesk_when( $t['last'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</form>

	<?php if ( $pages > 1 ) : ?>
		<nav class="wpd-pager" aria-label="<?php esc_attr_e( 'Pages', 'wp-desk' ); ?>">
			<?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
				<a class="<?php echo $i === $paged ? 'is-active' : ''; ?>" href="<?php echo esc_url( wpdesk_url( array( 'view' => $view, 's' => $search, 'paged' => $i ) ) ); ?>"><?php echo (int) $i; ?></a>
			<?php endfor; ?>
		</nav>
	<?php endif; ?>
	<?php
}

function wpdesk_render_board( $search ) {
	$ids  = wpdesk_ticket_ids( 'all', $search );
	$cols = array();
	foreach ( array_keys( wpdesk_statuses() ) as $k ) {
		$cols[ $k ] = array();
	}
	foreach ( $ids as $id ) {
		$s = (string) get_post_meta( $id, '_wd_status', true );
		if ( isset( $cols[ $s ] ) ) {
			$cols[ $s ][] = $id;
		}
	}
	?>
	<div class="wpd-board">
		<?php foreach ( wpdesk_statuses() as $status => $label ) : ?>
			<?php
			$list = $cols[ $status ];
			$cap  = 'solved' === $status ? 20 : 100;
			?>
			<section class="wpd-col is-<?php echo esc_attr( $status ); ?>" data-status="<?php echo esc_attr( $status ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
				<header><span class="wpd-dot is-<?php echo esc_attr( $status ); ?>"></span> <strong><?php echo esc_html( $label ); ?></strong> <b data-count><?php echo (int) count( $list ); ?></b></header>
				<div class="wpd-cards">
					<?php
					foreach ( array_slice( $list, 0, $cap ) as $id ) :
						$t = wpdesk_ticket( $id );
						if ( ! $t ) {
							continue;
						}
						?>
						<a class="wpd-card-t <?php echo $t['unread'] ? 'is-unread' : ''; ?>" draggable="true" data-id="<?php echo (int) $id; ?>" href="<?php echo esc_url( wpdesk_url( array( 'ticket' => $id ) ) ); ?>">
							<span class="wpd-card-top"><span class="wpd-num">#<?php echo (int) $t['number']; ?></span><time><?php echo esc_html( wpdesk_when( $t['last'] ) ); ?></time></span>
							<strong class="wpd-card-subject"><?php echo esc_html( $t['subject'] ); ?></strong>
							<span class="wpd-snippet"><?php echo esc_html( wpdesk_last_snippet( $id, 12 ) ); ?></span>
							<span class="wpd-card-foot">
								<span class="wpd-avatar is-sm" style="--h:<?php echo (int) wpdesk_hue( $t['email'] . $t['name'] ); ?>"><?php echo esc_html( wpdesk_initials( $t['name'] ) ); ?></span>
								<span class="wpd-card-name"><?php echo esc_html( $t['name'] ); ?></span>
								<span class="wpd-tag"><?php echo esc_html( wpdesk_source_label( $t['source'] ) ); ?></span>
							</span>
						</a>
					<?php endforeach; ?>
					<?php if ( count( $list ) > $cap ) : ?>
						<p class="wpd-muted wpd-more">
							<?php
							/* translators: %d: number of cards shown */
							echo esc_html( sprintf( __( 'Showing the latest %d. Use the list view for the rest.', 'wp-desk' ), $cap ) );
							?>
						</p>
					<?php endif; ?>
				</div>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
}

/* ---------- Ticket page ---------- */
function wpdesk_render_ticket_page( $t ) {
	if ( $t['unread'] ) {
		update_post_meta( $t['id'], '_wd_unread', 0 );
	}
	$view   = wpdesk_req( 'view', 'active' );
	$view   = isset( wpdesk_views()[ $view ] ) ? $view : 'active';
	$search = wpdesk_req( 's' );
	$msgs   = wpdesk_messages( $t['id'] );
	$s      = wpdesk_settings();
	?>
	<p class="wpd-back"><a href="<?php echo esc_url( wpdesk_url( array( 'view' => $view, 's' => $search ) ) ); ?>">← <?php esc_html_e( 'Back to the inbox', 'wp-desk' ); ?></a></p>

	<div class="wpd-ticket">
		<header class="wpd-ticket-head">
			<div>
				<h2><?php echo esc_html( $t['subject'] ); ?></h2>
				<p class="wpd-muted">#<?php echo (int) $t['number']; ?> · <?php echo esc_html( $t['name'] ); ?><?php echo '' !== $t['email'] ? ' &lt;' . esc_html( $t['email'] ) . '&gt;' : ''; ?> · <?php echo esc_html( wpdesk_when( $t['last'] ) ); ?></p>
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
			<div class="wpd-main">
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
			</div>

			<aside class="wpd-info">
				<h3><?php esc_html_e( 'Details', 'wp-desk' ); ?></h3>
				<dl>
					<dt><?php esc_html_e( 'Status', 'wp-desk' ); ?></dt><dd><?php echo wp_kses_post( wpdesk_status_pill( $t['status'] ) ); ?></dd>
					<dt><?php esc_html_e( 'Source', 'wp-desk' ); ?></dt><dd><?php echo esc_html( wpdesk_source_label( $t['source'] ) ); ?><?php echo '' !== $t['form'] ? ' · ' . esc_html( $t['form'] ) : ''; ?></dd>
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

/** Bulk action on the list: set a status or delete the ticked tickets. */
add_action(
	'admin_post_wpdesk_bulk',
	function () {
		wpdesk_guard( 'wpdesk_bulk' );
		$view = wpdesk_view_arg();
		$act  = wpdesk_post( 'bulk' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in wpdesk_guard().
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_unique( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) : array();
		$ok  = false;
		if ( $ids && 'delete' === $act ) {
			foreach ( $ids as $id ) {
				$ok = wpdesk_delete_ticket( $id ) || $ok;
			}
		} elseif ( $ids && 0 === strpos( $act, 'status:' ) && isset( wpdesk_statuses()[ substr( $act, 7 ) ] ) ) {
			foreach ( $ids as $id ) {
				$ok = wpdesk_set_status( $id, substr( $act, 7 ) ) || $ok;
			}
		}
		wpdesk_back( $ok ? array( 'view' => $view, 'notice' => 'bulk' ) : array( 'view' => $view ) );
	}
);

/** Board: a card was dropped on another column. */
add_action(
	'wp_ajax_wpdesk_move',
	function () {
		if ( ! current_user_can( wpdesk_cap() ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		check_ajax_referer( 'wpdesk_move', 'nonce' );
		$id     = (int) wpdesk_post( 'ticket' );
		$status = wpdesk_post( 'status' );
		if ( ! wpdesk_set_status( $id, $status ) ) {
			wp_send_json_error( array( 'message' => 'invalid' ), 400 );
		}
		update_post_meta( $id, '_wd_unread', 0 );
		wp_send_json_success( array( 'status' => $status ) );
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
