<?php
/**
 * Plugin Name:       Scout Social Center
 * Description:       The Social center: a private page for each client on Scout's site, /social/<client>/, that opens on what needs them. Click through to say yes to each social post and each month's plan, see them on a calendar by week, by month or one by one, read how last month went, send photos and videos, and ask for a post. Each person signs in with the link and a code sent to their email, so every answer is logged under their name. Comes with The Whole System.
 * Version:           0.2.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Scout Media & Consulting
 * Author URI:        https://scoutraleigh.com
 * License:           GPL-2.0-or-later
 * Text Domain:       scout-social
 * Update URI:        https://github.com/Scout-Media-Raleigh/Scout-Plugins/scout-social
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SCOUT_SOCIAL_VERSION', '0.2.0' );
define( 'SCOUT_SOCIAL_FILE', __FILE__ );
define( 'SCOUT_SOCIAL_URL', plugin_dir_url( __FILE__ ) );

// Self-updating from the Scout Plugins releases (see includes/class-scout-plugin-updater.php).
add_action(
	'plugins_loaded',
	static function () {
		require_once __DIR__ . '/includes/class-scout-plugin-updater.php';
		Scout_Plugin_Updater::boot( __DIR__ . '/scout-social.php', 'scout-social' );
	},
	0
);

require_once __DIR__ . '/includes/class-scout-admin-ui.php';
require_once __DIR__ . '/includes/clients.php';
require_once __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/strip.php';
require_once __DIR__ . '/includes/plan.php';
require_once __DIR__ . '/includes/report.php';
require_once __DIR__ . '/includes/inbox.php';
require_once __DIR__ . '/includes/access.php';
require_once __DIR__ . '/includes/page.php';
require_once __DIR__ . '/includes/admin.php';

register_activation_hook(
	__FILE__,
	static function () {
		scout_social_register_type();
		scout_social_rules();
		flush_rewrite_rules( false );
		if ( ! wp_next_scheduled( 'scout_social_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'scout_social_daily' );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'scout_social_daily' );
		wp_clear_scheduled_hook( 'scout_social_mail' );
		flush_rewrite_rules( false );
	}
);
