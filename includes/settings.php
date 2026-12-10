<?php
/**
 * Settings: which form sources create tickets, sender identity, notifications.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wpdesk_sanitize_settings( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$d   = wpdesk_defaults();
	$out = array();

	// The form posts one switch per source; a source that is not switched on is off.
	$sw  = isset( $in['sources'] ) && is_array( $in['sources'] ) ? $in['sources'] : array();
	$on  = array();
	foreach ( $sw as $k => $v ) {
		$on[] = is_int( $k ) ? sanitize_key( $v ) : ( ! empty( $v ) ? sanitize_key( $k ) : '' );
	}
	$out['sources_off'] = array();
	foreach ( array_keys( wpdesk_sources() ) as $k ) {
		if ( ! in_array( $k, $on, true ) ) {
			$out['sources_off'][] = $k;
		}
	}
	$out['from_name']   = isset( $in['from_name'] ) ? wpdesk_line( $in['from_name'] ) : '';
	$out['from_email']  = isset( $in['from_email'] ) && is_email( $in['from_email'] ) ? sanitize_email( $in['from_email'] ) : '';
	$out['reply_to']    = isset( $in['reply_to'] ) && is_email( $in['reply_to'] ) ? sanitize_email( $in['reply_to'] ) : '';
	$out['signature']   = isset( $in['signature'] ) ? sanitize_textarea_field( $in['signature'] ) : '';
	$out['notify']      = ! empty( $in['notify'] ) ? 1 : 0;
	$out['notify_to']   = isset( $in['notify_to'] ) && is_email( $in['notify_to'] ) ? sanitize_email( $in['notify_to'] ) : '';
	$out['after_reply'] = isset( $in['after_reply'] ) && isset( wpdesk_statuses()[ $in['after_reply'] ] ) ? $in['after_reply'] : $d['after_reply'];
	$out['ack']         = ! empty( $in['ack'] ) ? 1 : 0;
	$out['ack_text']    = isset( $in['ack_text'] ) && '' !== trim( $in['ack_text'] ) ? sanitize_textarea_field( $in['ack_text'] ) : $d['ack_text'];
	return $out;
}

function wpdesk_render_settings() {
	$s       = wpdesk_settings();
	$sources = wpdesk_sources();
	$forms   = wpdesk_detect_forms();
	$counts  = wpdesk_source_counts();
	?>
	<div class="wrap wpd wpd-settings">
		<?php wpdesk_render_head( __( 'Settings', 'wp-desk' ), __( 'Choose which forms feed the desk and how replies are sent.', 'wp-desk' ) ); ?>
		<?php wpdesk_render_notice(); ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wpdesk_save_settings">
			<?php wp_nonce_field( 'wpdesk_settings' ); ?>

			<div class="wpd-card">
				<h2><?php esc_html_e( 'Form sources', 'wp-desk' ); ?></h2>
				<p class="wpd-muted"><?php esc_html_e( 'WP Desk finds the form plugins installed on this site by itself. Every detected plugin starts sending submissions to the desk right away; switch one off to stop it. Existing tickets stay.', 'wp-desk' ); ?></p>
				<ul class="wpd-sources">
					<?php foreach ( $sources as $key => $src ) : ?>
						<?php
						$found = isset( $forms[ $key ] );
						$n     = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
						?>
						<li class="<?php echo $src['available'] ? 'is-detected' : 'is-missing'; ?>">
							<label class="wpd-switch">
								<input type="checkbox" name="s[sources][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( wpdesk_source_enabled( $key ) ); ?>>
								<span class="wpd-slider" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php echo esc_html( $src['label'] ); ?></span>
							</label>
							<div class="wpd-source-main">
								<strong><?php echo esc_html( $src['label'] ); ?></strong>
								<span class="wpd-muted">
									<?php
									if ( ! $src['available'] ) {
										esc_html_e( 'Not installed on this site', 'wp-desk' );
									} elseif ( $found && $forms[ $key ] ) {
										/* translators: 1: number of forms, 2: form titles */
										echo esc_html( sprintf( _n( '%1$d form: %2$s', '%1$d forms: %2$s', count( $forms[ $key ] ), 'wp-desk' ), count( $forms[ $key ] ), implode( ', ', array_slice( $forms[ $key ], 0, 4 ) ) . ( count( $forms[ $key ] ) > 4 ? '…' : '' ) ) );
									} else {
										esc_html_e( 'Detected. Forms appear here once they send their first submission.', 'wp-desk' );
									}
									?>
								</span>
							</div>
							<span class="wpd-pill <?php echo $src['available'] ? 'is-ok' : ''; ?>"><?php echo $src['available'] ? esc_html__( 'Detected', 'wp-desk' ) : esc_html__( 'Not installed', 'wp-desk' ); ?></span>
							<?php if ( $n ) : ?><span class="wpd-pill"><?php echo esc_html( sprintf( /* translators: %d: ticket count */ _n( '%d ticket', '%d tickets', $n, 'wp-desk' ), $n ) ); ?></span><?php endif; ?>
						</li>
					<?php endforeach; ?>
					<li class="is-detected">
						<label class="wpd-switch"><input type="checkbox" checked disabled><span class="wpd-slider" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Any other form', 'wp-desk' ); ?></span></label>
						<div class="wpd-source-main">
							<strong><?php esc_html_e( 'Any other form (PHP action)', 'wp-desk' ); ?></strong>
							<span class="wpd-muted"><code>do_action( 'wpdesk_submit', array( 'name' =&gt; '…', 'email' =&gt; '…', 'message' =&gt; '…' ) );</code></span>
						</div>
						<span class="wpd-pill is-ok"><?php esc_html_e( 'Always on', 'wp-desk' ); ?></span>
					</li>
				</ul>
			</div>

			<div class="wpd-card">
				<h2><?php esc_html_e( 'Replies', 'wp-desk' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="wpd_from_name"><?php esc_html_e( 'From name', 'wp-desk' ); ?></label></th>
						<td><input id="wpd_from_name" class="regular-text" type="text" name="s[from_name]" value="<?php echo esc_attr( $s['from_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></td></tr>
					<tr><th scope="row"><label for="wpd_from_email"><?php esc_html_e( 'From address', 'wp-desk' ); ?></label></th>
						<td><input id="wpd_from_email" class="regular-text" type="email" name="s[from_email]" value="<?php echo esc_attr( $s['from_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Use an address your mail setup is allowed to send from (see your SMTP plugin).', 'wp-desk' ); ?></p></td></tr>
					<tr><th scope="row"><label for="wpd_reply_to"><?php esc_html_e( 'Reply-To address', 'wp-desk' ); ?></label></th>
						<td><input id="wpd_reply_to" class="regular-text" type="email" name="s[reply_to]" value="<?php echo esc_attr( $s['reply_to'] ); ?>">
						<p class="description"><?php esc_html_e( 'Where customers’ answers should arrive. Replies by e-mail are not read back into the desk yet; use “Log customer reply” to add them to the conversation.', 'wp-desk' ); ?></p></td></tr>
					<tr><th scope="row"><label for="wpd_sig"><?php esc_html_e( 'Signature', 'wp-desk' ); ?></label></th>
						<td><textarea id="wpd_sig" class="large-text" rows="4" name="s[signature]"><?php echo esc_textarea( $s['signature'] ); ?></textarea></td></tr>
					<tr><th scope="row"><label for="wpd_after"><?php esc_html_e( 'Status after a reply', 'wp-desk' ); ?></label></th>
						<td><select id="wpd_after" name="s[after_reply]">
							<?php foreach ( wpdesk_statuses() as $k => $label ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['after_reply'], $k ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></td></tr>
				</table>
			</div>

			<div class="wpd-card">
				<h2><?php esc_html_e( 'Notifications', 'wp-desk' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'New ticket', 'wp-desk' ); ?></th>
						<td><label class="wpd-switch-row"><span class="wpd-switch"><input type="checkbox" name="s[notify]" value="1" <?php checked( ! empty( $s['notify'] ) ); ?>><span class="wpd-slider" aria-hidden="true"></span></span> <?php esc_html_e( 'E-mail me when a ticket arrives', 'wp-desk' ); ?></label><br>
						<input class="regular-text" type="email" name="s[notify_to]" value="<?php echo esc_attr( $s['notify_to'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Auto-reply', 'wp-desk' ); ?></th>
						<td><label class="wpd-switch-row"><span class="wpd-switch"><input type="checkbox" name="s[ack]" value="1" <?php checked( ! empty( $s['ack'] ) ); ?>><span class="wpd-slider" aria-hidden="true"></span></span> <?php esc_html_e( 'Send the customer a confirmation', 'wp-desk' ); ?></label>
						<textarea class="large-text" rows="5" name="s[ack_text]"><?php echo esc_textarea( $s['ack_text'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Placeholders: {name}, {number}.', 'wp-desk' ); ?></p></td></tr>
				</table>
			</div>

			<p><button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save settings', 'wp-desk' ); ?></button></p>
		</form>

		<?php if ( post_type_exists( 'zgloszenia' ) ) : ?>
			<div class="wpd-card">
				<h2><?php esc_html_e( 'Import existing submissions', 'wp-desk' ); ?></h2>
				<p class="wpd-muted"><?php esc_html_e( 'Found submissions saved by Dobry Elektryk: Formularz. Import them as tickets (no e-mails are sent, nothing is deleted, running it twice is safe).', 'wp-desk' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="wpdesk_import">
					<?php wp_nonce_field( 'wpdesk_import' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Import now', 'wp-desk' ); ?></button>
				</form>
			</div>
		<?php endif; ?>
	</div>
	<?php
}
