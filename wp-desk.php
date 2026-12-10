<?php
/**
 * Plugin Name: WP Desk
 * Description: A shared inbox for your website forms. Collect submissions from any form plugin, reply from inside WordPress and keep the whole conversation in one place.
 * Version: 0.2.0
 * Author: Mariusz Jarota
 * Author URI: https://www.mariuszjarota.pl
 * Requires at least: 6.5
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-desk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPDESK_FILE', __FILE__ );
define( 'WPDESK_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPDESK_URL', plugin_dir_url( __FILE__ ) );

require_once WPDESK_PATH . 'includes/helpers.php';
require_once WPDESK_PATH . 'includes/tickets.php';
require_once WPDESK_PATH . 'includes/mail.php';
require_once WPDESK_PATH . 'includes/sources.php';
require_once WPDESK_PATH . 'includes/settings.php';
require_once WPDESK_PATH . 'includes/admin.php';

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'wp-desk', false, dirname( plugin_basename( WPDESK_FILE ) ) . '/languages' );
	}
);
