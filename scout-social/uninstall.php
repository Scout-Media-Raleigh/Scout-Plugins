<?php
/**
 * Deleting the plugin removes every post, plan, report, request, answer, reviewer, setting,
 * picture and sent photo or video it kept.
 *
 * @package Scout_Social
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$scout_social_ids = get_posts(
	array(
		'post_type'        => array( 'scout_social_post', 'scout_social_plan', 'scout_social_ask', 'scout_social_file' ),
		'post_status'      => 'any',
		'numberposts'      => -1,
		'fields'           => 'ids',
		'suppress_filters' => true,
	)
);
foreach ( $scout_social_ids as $scout_social_id ) {
	wp_delete_post( (int) $scout_social_id, true );
}

$scout_social_up  = wp_upload_dir( null, false );
$scout_social_dir = trailingslashit( $scout_social_up['basedir'] ) . 'scout-social';
if ( is_dir( $scout_social_dir ) ) {
	// The pictures, then the private folder of sent photos and videos (uploads/scout-social/in).
	foreach ( array( $scout_social_dir . '/in', $scout_social_dir ) as $scout_social_folder ) {
		foreach ( (array) scandir( $scout_social_folder ) as $scout_social_file ) {
			if ( is_file( $scout_social_folder . '/' . $scout_social_file ) ) {
				wp_delete_file( $scout_social_folder . '/' . $scout_social_file );
			}
		}
		@rmdir( $scout_social_folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}

foreach ( array( 'scout_social_settings', 'scout_social_reviewers', 'scout_social_routes', 'scout_social_events', 'scout_social_reports' ) as $scout_social_option ) {
	delete_option( $scout_social_option );
}
wp_clear_scheduled_hook( 'scout_social_daily' );
wp_clear_scheduled_hook( 'scout_social_mail' );
