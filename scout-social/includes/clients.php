<?php
/**
 * Clients: one Social center per client, all on the site that runs this plugin (Scout's own).
 *
 * Joy, 2026-12-03: "this will live on scout's site and each client will have a / client - name
 * whatever slug". Each client has a name, an address (/social/<address>/), a logo, campaign
 * goals and an on switch. Their people sign in with an emailed code (access.php).
 *
 * Every post, plan, request and photo carries its client in `_ss_client`. While a client is
 * chosen (the page for /social/<address>/, or the setup screen for one client), every query on
 * those types is narrowed to that client, and anything read by its id is checked with
 * scout_social_mine(). Nothing one client sends or sees can reach another client's page.
 * With no client chosen (Scout's daily clean-up, the email to Scout), queries see everything.
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_CLIENTS = 'scout_social_clients';

/** The first part of every client's address: /social/<address>/. A site can change it with SCOUT_SOCIAL_BASE. */
function scout_social_base(): string {
	$base = defined( 'SCOUT_SOCIAL_BASE' ) ? sanitize_title( (string) SCOUT_SOCIAL_BASE ) : '';
	return '' !== $base ? $base : 'social';
}

/** Post types that belong to one client. */
function scout_social_client_types(): array {
	return array( 'scout_social_post', 'scout_social_plan', 'scout_social_ask', 'scout_social_file' );
}

/** address => name, logo (attachment id), on, campaigns, updated_at, created. */
function scout_social_clients(): array {
	$c = get_option( SCOUT_SOCIAL_CLIENTS, array() );
	return is_array( $c ) ? $c : array();
}

/** One client's record, with every field present, or null. */
function scout_social_client_row( string $slug = '' ): ?array {
	$slug = '' !== $slug ? $slug : scout_social_client();
	$all  = scout_social_clients();
	if ( '' === $slug || ! isset( $all[ $slug ] ) || ! is_array( $all[ $slug ] ) ) {
		return null;
	}
	$r = $all[ $slug ];
	return array(
		'slug'       => $slug,
		'name'       => (string) ( $r['name'] ?? $slug ),
		'logo'       => (int) ( $r['logo'] ?? 0 ),
		'on'         => ! empty( $r['on'] ),
		'campaigns'  => isset( $r['campaigns'] ) && is_array( $r['campaigns'] ) ? $r['campaigns'] : array(),
		'updated_at' => (int) ( $r['updated_at'] ?? 0 ),
		'created'    => (int) ( $r['created'] ?? 0 ),
	);
}

/** A clean address from what Scout typed: lowercase letters, numbers and dashes. */
function scout_social_clean_slug( string $text ): string {
	return substr( trim( (string) preg_replace( '/-+/', '-', sanitize_title( remove_accents( $text ) ) ), '-' ), 0, 40 );
}

/**
 * Add a client. Returns its address, or an error in words.
 *
 * @return array{slug:string,err:string}
 */
function scout_social_client_add( string $name, string $slug = '' ): array {
	$name = trim( substr( sanitize_text_field( $name ), 0, 80 ) );
	$slug = scout_social_clean_slug( '' !== trim( $slug ) ? $slug : $name );
	if ( '' === $name || '' === $slug ) {
		return array( 'slug' => '', 'err' => 'Add the client’s name.' );
	}
	$all = scout_social_clients();
	if ( isset( $all[ $slug ] ) ) {
		return array( 'slug' => '', 'err' => sprintf( 'The address /%1$s/%2$s/ is taken. Type a different one.', scout_social_base(), $slug ) );
	}
	$all[ $slug ] = array(
		'name'       => $name,
		'logo'       => 0,
		'on'         => false,
		'campaigns'  => array(),
		'updated_at' => 0,
		'created'    => time(),
	);
	update_option( SCOUT_SOCIAL_CLIENTS, $all, false );
	return array( 'slug' => $slug, 'err' => '' );
}

/** Change fields on one client's record. */
function scout_social_client_save( string $slug, array $fields ): void {
	$all = scout_social_clients();
	if ( ! isset( $all[ $slug ] ) ) {
		return;
	}
	$all[ $slug ] = array_merge( (array) $all[ $slug ], $fields );
	update_option( SCOUT_SOCIAL_CLIENTS, $all, false );
}

/** Remove a client and everything that belongs to them: posts, plans, reports, requests, photos, people. */
function scout_social_client_remove( string $slug ): void {
	$all = scout_social_clients();
	if ( ! isset( $all[ $slug ] ) ) {
		return;
	}
	$was = scout_social_client();
	scout_social_client( $slug );
	foreach ( get_posts( array( 'post_type' => scout_social_client_types(), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		$type = get_post_type( (int) $id );
		if ( 'scout_social_post' === $type ) {
			scout_social_delete( (int) $id );
		} elseif ( 'scout_social_plan' === $type ) {
			scout_social_plan_delete( (int) $id );
		} elseif ( 'scout_social_file' === $type ) {
			scout_social_file_delete( (int) $id );
		} else {
			scout_social_quiet( static fn() => wp_delete_post( (int) $id, true ) );
		}
	}
	foreach ( scout_social_reports() as $r ) {
		scout_social_report_drop_pictures( (array) $r );
	}
	delete_option( scout_social_opt( SCOUT_SOCIAL_REPORTS ) );
	foreach ( scout_social_people() as $pid => $p ) {
		scout_social_remove_person( (string) $pid );
	}
	scout_social_save_events( array_filter( scout_social_events(), static fn( $e ) => ( $e['client'] ?? '' ) !== $slug ) );
	scout_social_client( $was );
	unset( $all[ $slug ] );
	update_option( SCOUT_SOCIAL_CLIENTS, $all, false );
}

/**
 * The client everything is about right now. Pass an address to choose one, '' to choose none.
 * Returns the current address ('' when none is chosen).
 */
function scout_social_client( ?string $set = null ): string {
	static $current = '';
	if ( null !== $set ) {
		$current = ( '' === $set || isset( scout_social_clients()[ $set ] ) ) ? $set : '';
	}
	return $current;
}

/** An option name that belongs to the current client (reports): scout_social_reports__acme. */
function scout_social_opt( string $base ): string {
	$slug = scout_social_client();
	return '' !== $slug ? $base . '__' . $slug : $base;
}

/** Does this post, plan, request or photo belong to the current client? False when none is chosen. */
function scout_social_mine( int $id ): bool {
	$slug = scout_social_client();
	return '' !== $slug && $id > 0 && in_array( get_post_type( $id ), scout_social_client_types(), true )
		&& get_post_meta( $id, '_ss_client', true ) === $slug;
}

/** Narrow every query on the client's types to the current client. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		$slug = scout_social_client();
		if ( '' === $slug ) {
			return;
		}
		$types = (array) $q->get( 'post_type' );
		if ( ! $types || array_diff( $types, scout_social_client_types() ) ) {
			return;
		}
		$mine = array(
			'key'   => '_ss_client',
			'value' => $slug,
		);
		$mq   = $q->get( 'meta_query' );
		$q->set( 'meta_query', is_array( $mq ) && $mq ? array( 'relation' => 'AND', $mine, $mq ) : array( $mine ) );
	}
);

/** Stamp the current client on anything new of the client's types. */
add_action(
	'wp_insert_post',
	static function ( int $id, WP_Post $post, bool $update ) {
		$slug = scout_social_client();
		if ( $update || '' === $slug || ! in_array( $post->post_type, scout_social_client_types(), true ) ) {
			return;
		}
		update_post_meta( $id, '_ss_client', $slug );
	},
	10,
	3
);

/** The client's logo, or ''. */
function scout_social_client_logo( array $row ): string {
	return $row['logo'] ? (string) wp_get_attachment_image_url( $row['logo'], 'medium' ) : '';
}
