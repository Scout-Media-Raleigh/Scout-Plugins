<?php
/**
 * Who may see the Social center: reviewers with a private link, and Scout's operators.
 *
 * Each reviewer has a name, an email and a private link, /social-center/?k=<key>. Only a
 * hash of the key is stored, so a lost link can only be replaced, never shown again. The
 * page swaps the key for a cookie on the first visit and drops it from the address bar.
 * Making a new link changes the reviewer's "ver", which also signs out every browser that
 * used the old one.
 *
 * Nothing is read on a GET: the page is the same shell for everyone, safe for a host's page
 * cache, and the posts arrive by POST after the cookie is checked (POSTs are never cached).
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_REVIEWERS = 'scout_social_reviewers';
const SCOUT_SOCIAL_COOKIE    = 'scout_social_center';
/** How long a browser stays signed in to the page after its last visit. */
const SCOUT_SOCIAL_COOKIE_DAYS = 180;

/** id => name, email, hash, ver, created, seen. */
function scout_social_reviewers(): array {
	$r = get_option( SCOUT_SOCIAL_REVIEWERS, array() );
	return is_array( $r ) ? $r : array();
}

function scout_social_key_hash( string $key ): string {
	return hash_hmac( 'sha256', $key, wp_salt( 'auth' ) );
}

/**
 * Add a reviewer and return their link once.
 *
 * @return array{id:string,link:string}|null
 */
function scout_social_add_reviewer( string $name, string $email ): ?array {
	$name  = trim( substr( sanitize_text_field( $name ), 0, 80 ) );
	$email = sanitize_email( $email );
	if ( '' === $name || ! is_email( $email ) ) {
		return null;
	}
	$all        = scout_social_reviewers();
	$id         = bin2hex( random_bytes( 4 ) );
	$all[ $id ] = array(
		'name'    => $name,
		'email'   => $email,
		'hash'    => '',
		'ver'     => '',
		'created' => time(),
		'seen'    => 0,
	);
	update_option( SCOUT_SOCIAL_REVIEWERS, $all, false );
	return array( 'id' => $id, 'link' => (string) scout_social_new_link( $id ) );
}

/** Make a reviewer's new link. The old link and every browser signed in with it stop working. */
function scout_social_new_link( string $id ): ?string {
	$all = scout_social_reviewers();
	if ( ! isset( $all[ $id ] ) ) {
		return null;
	}
	$key                 = bin2hex( random_bytes( 16 ) );
	$all[ $id ]['hash']  = scout_social_key_hash( $key );
	$all[ $id ]['ver']   = bin2hex( random_bytes( 6 ) );
	update_option( SCOUT_SOCIAL_REVIEWERS, $all, false );
	return add_query_arg( 'k', $key, scout_social_page_url() );
}

function scout_social_remove_reviewer( string $id ): void {
	$all = scout_social_reviewers();
	unset( $all[ $id ] );
	update_option( SCOUT_SOCIAL_REVIEWERS, $all, false );
}

/** The reviewer a key belongs to, or ''. */
function scout_social_reviewer_for_key( string $key ): string {
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
		return '';
	}
	$hash = scout_social_key_hash( $key );
	foreach ( scout_social_reviewers() as $id => $r ) {
		if ( '' !== (string) $r['hash'] && hash_equals( (string) $r['hash'], $hash ) ) {
			return (string) $id;
		}
	}
	return '';
}

function scout_social_cookie_sig( string $id, string $ver ): string {
	return hash_hmac( 'sha256', $id . '|' . $ver, wp_salt( 'secure_auth' ) );
}

/** Sign this browser in as a reviewer: HttpOnly, SameSite=Strict, only for the page's path. */
function scout_social_set_cookie( string $id ): void {
	$r = scout_social_reviewers()[ $id ] ?? null;
	if ( ! $r ) {
		return;
	}
	$value = $id . '.' . $r['ver'] . '.' . scout_social_cookie_sig( $id, (string) $r['ver'] );
	setcookie(
		SCOUT_SOCIAL_COOKIE,
		$value,
		array(
			'expires'  => time() + SCOUT_SOCIAL_COOKIE_DAYS * DAY_IN_SECONDS,
			'path'     => scout_social_page_path(),
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Strict',
		)
	);
}

/** The reviewer this browser is signed in as, or ''. */
function scout_social_cookie_reviewer(): string {
	$raw   = isset( $_COOKIE[ SCOUT_SOCIAL_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ SCOUT_SOCIAL_COOKIE ] ) ) : '';
	$parts = explode( '.', $raw );
	if ( 3 !== count( $parts ) ) {
		return '';
	}
	list( $id, $ver, $sig ) = $parts;
	$r = scout_social_reviewers()[ $id ] ?? null;
	if ( ! $r || '' === (string) $r['ver'] || ! hash_equals( (string) $r['ver'], $ver ) ) {
		return '';
	}
	return hash_equals( scout_social_cookie_sig( $id, $ver ), $sig ) ? $id : '';
}

/** Scout's own people: operators who can manage the site. They can always preview the page. */
function scout_social_is_operator(): bool {
	return is_user_logged_in() && current_user_can( 'manage_options' ) && Scout_Admin_UI::is_operator();
}

/**
 * Who is looking: a reviewer (when links are on) or an operator previewing.
 *
 * @param string $key A key from the link, on the first visit.
 * @return array{name:string,rid:string,via:string}|null
 */
function scout_social_viewer( string $key = '' ): ?array {
	$settings = scout_social_settings();
	if ( $settings['links_on'] ) {
		$from_key = '' !== $key ? scout_social_reviewer_for_key( $key ) : '';
		$id       = '' !== $from_key ? $from_key : scout_social_cookie_reviewer();
		if ( '' !== $id ) {
			if ( '' !== $from_key ) {
				scout_social_set_cookie( $id );
			}
			$all = scout_social_reviewers();
			if ( time() - (int) $all[ $id ]['seen'] > HOUR_IN_SECONDS ) {
				$all[ $id ]['seen'] = time();
				update_option( SCOUT_SOCIAL_REVIEWERS, $all, false );
			}
			return array( 'name' => (string) $all[ $id ]['name'], 'rid' => $id, 'via' => 'link' );
		}
	}
	if ( scout_social_is_operator() ) {
		$user = wp_get_current_user();
		return array( 'name' => (string) $user->display_name, 'rid' => 'user:' . $user->ID, 'via' => 'preview' );
	}
	return null;
}
