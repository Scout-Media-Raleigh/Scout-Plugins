<?php
/**
 * Who may see a client's Social center: their people, signed in with the link plus an emailed
 * code (Joy, 2026-12-03: "lets do the link plus emailed code"), and Scout's operators.
 *
 * Scout adds each person (name, email) to a client. The link is the client's address,
 * /social/<address>/. The page asks for an email and sends a 6-digit code to it, only when the
 * email belongs to one of that client's people; the page says the same thing either way, so it
 * never tells anyone whose email is on the list. The code works for 15 minutes and 5 tries.
 * Only a hash of it is kept. Once it checks out, a cookie keeps that browser signed in on that
 * client's address for 90 days after the last visit. Everything they do is logged under their
 * name and email (Joy: "so we can log who requested or made the changes").
 *
 * Nothing is read on a GET: the page is the same shell for everyone, safe for a host's page
 * cache, and the posts arrive by POST after the cookie is checked (POSTs are never cached).
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_PEOPLE = 'scout_social_reviewers';
const SCOUT_SOCIAL_COOKIE = 'scout_social_center';
/** How long a browser stays signed in after its last visit. */
const SCOUT_SOCIAL_COOKIE_DAYS = 90;
/** Minutes a code works, and wrong tries before it stops. */
const SCOUT_SOCIAL_CODE_MINUTES = 15;
const SCOUT_SOCIAL_CODE_TRIES   = 5;
/** Codes one email can be sent in an hour, and code requests or tries from one network. */
const SCOUT_SOCIAL_CODES_PER_HOUR = 5;
const SCOUT_SOCIAL_IP_PER_HOUR    = 30;

/** Every person on every client: id => client, name, email, ver, created, seen. */
function scout_social_all_people(): array {
	$r = get_option( SCOUT_SOCIAL_PEOPLE, array() );
	return is_array( $r ) ? $r : array();
}

/** The current client's people. */
function scout_social_people(): array {
	$slug = scout_social_client();
	return '' === $slug ? array() : array_filter( scout_social_all_people(), static fn( $p ) => ( $p['client'] ?? '' ) === $slug );
}

/** Add a person to the current client. Returns an error in words, or ''. */
function scout_social_add_person( string $name, string $email ): string {
	$slug  = scout_social_client();
	$name  = trim( substr( sanitize_text_field( $name ), 0, 80 ) );
	$email = strtolower( sanitize_email( $email ) );
	if ( '' === $slug || '' === $name || ! is_email( $email ) ) {
		return 'Add a name and a real email address.';
	}
	foreach ( scout_social_people() as $p ) {
		if ( $p['email'] === $email ) {
			return sprintf( '%s is already on this client.', $email );
		}
	}
	$all = scout_social_all_people();
	$all[ bin2hex( random_bytes( 4 ) ) ] = array(
		'client'  => $slug,
		'name'    => $name,
		'email'   => $email,
		'ver'     => bin2hex( random_bytes( 6 ) ),
		'created' => time(),
		'seen'    => 0,
	);
	update_option( SCOUT_SOCIAL_PEOPLE, $all, false );
	return '';
}

/** Sign a person out on every phone and computer: the next visit asks for a new code. */
function scout_social_sign_out_person( string $id ): void {
	$all = scout_social_all_people();
	if ( isset( $all[ $id ] ) ) {
		$all[ $id ]['ver'] = bin2hex( random_bytes( 6 ) );
		update_option( SCOUT_SOCIAL_PEOPLE, $all, false );
	}
}

function scout_social_remove_person( string $id ): void {
	$all = scout_social_all_people();
	unset( $all[ $id ] );
	update_option( SCOUT_SOCIAL_PEOPLE, $all, false );
}

/** The current client's person with this email, or ''. */
function scout_social_person_for_email( string $email ): string {
	$email = strtolower( trim( $email ) );
	foreach ( scout_social_people() as $id => $p ) {
		if ( '' !== $email && hash_equals( (string) $p['email'], $email ) ) {
			return (string) $id;
		}
	}
	return '';
}

/* ------------------------------------------------------------------ */
/* Codes by email                                                      */
/* ------------------------------------------------------------------ */

function scout_social_hash( string $text ): string {
	return hash_hmac( 'sha256', $text, wp_salt( 'auth' ) );
}

/** A short key for one email on one client, for the code and its counters. */
function scout_social_code_key( string $email ): string {
	return substr( scout_social_hash( scout_social_client() . '|' . strtolower( trim( $email ) ) ), 0, 32 );
}

/** Counts requests from one network in the last hour. False once it has had its share. */
function scout_social_ip_ok(): bool {
	$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- hashed, never stored as is.
	$key = 'scout_social_ip_' . substr( scout_social_hash( $ip ), 0, 24 );
	$n   = (int) get_transient( $key );
	if ( $n >= SCOUT_SOCIAL_IP_PER_HOUR ) {
		return false;
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	return true;
}

/**
 * Send a code when this email belongs to one of the current client's people and the client is
 * on. Says nothing back either way: the page shows the same words for every email.
 */
function scout_social_send_code( string $email ): void {
	$email = strtolower( trim( sanitize_email( $email ) ) );
	$row   = scout_social_client_row();
	if ( ! $row || ! is_email( $email ) || ! scout_social_ip_ok() ) {
		return;
	}
	$k     = scout_social_code_key( $email );
	$count = (int) get_transient( 'scout_social_sent_' . $k );
	if ( $count >= SCOUT_SOCIAL_CODES_PER_HOUR || get_transient( 'scout_social_wait_' . $k ) ) {
		return;
	}
	set_transient( 'scout_social_sent_' . $k, $count + 1, HOUR_IN_SECONDS );
	set_transient( 'scout_social_wait_' . $k, 1, MINUTE_IN_SECONDS );
	$pid = $row['on'] ? scout_social_person_for_email( $email ) : '';
	if ( '' === $pid ) {
		return;
	}
	$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	set_transient(
		'scout_social_code_' . $k,
		array(
			'hash'  => scout_social_hash( $code . '|' . $k ),
			'pid'   => $pid,
			'tries' => 0,
			'until' => time() + SCOUT_SOCIAL_CODE_MINUTES * MINUTE_IN_SECONDS,
		),
		SCOUT_SOCIAL_CODE_MINUTES * MINUTE_IN_SECONDS
	);
	$person = scout_social_all_people()[ $pid ];
	$help   = scout_social_help();
	$from   = Scout_Admin_UI::branded() ? 'Scout Media' : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	$body   = sprintf( "Hi %s,\n\n", scout_social_first_name( (string) $person['name'] ) )
		. sprintf( "Here’s your Social center code for %1\$s: %2\$s. It works for %3\$d minutes.\n\n", $row['name'], $code, SCOUT_SOCIAL_CODE_MINUTES )
		. "Didn’t ask for it? You can ignore this email. Nobody can sign in without the code.\n\n"
		. $from . ( '' !== $help['phone'] ? "\n" . $help['phone'] : '' ) . "\n";
	wp_mail( (string) $person['email'], sprintf( '%s is your Social center code', $code ), $body );
}

/** Check a code. Returns the person's id, or ''. A code works once. */
function scout_social_check_code( string $email, string $code ): string {
	$code = preg_replace( '/\D/', '', $code );
	if ( 6 !== strlen( $code ) || ! scout_social_ip_ok() ) {
		return '';
	}
	$k    = scout_social_code_key( $email );
	$key  = 'scout_social_code_' . $k;
	$open = get_transient( $key );
	$left = is_array( $open ) ? (int) ( $open['until'] ?? 0 ) - time() : 0;
	if ( $left <= 0 ) {
		delete_transient( $key );
		return '';
	}
	if ( ! hash_equals( (string) $open['hash'], scout_social_hash( $code . '|' . $k ) ) ) {
		$open['tries'] = (int) $open['tries'] + 1;
		if ( $open['tries'] >= SCOUT_SOCIAL_CODE_TRIES ) {
			delete_transient( $key );
		} else {
			set_transient( $key, $open, $left ); // A wrong try never adds time.
		}
		return '';
	}
	delete_transient( $key );
	$pid = (string) $open['pid'];
	return isset( scout_social_people()[ $pid ] ) ? $pid : '';
}

/* ------------------------------------------------------------------ */
/* The cookie                                                          */
/* ------------------------------------------------------------------ */

function scout_social_cookie_sig( string $id, string $ver ): string {
	return hash_hmac( 'sha256', scout_social_client() . '|' . $id . '|' . $ver, wp_salt( 'secure_auth' ) );
}

/** Sign this browser in as a person: HttpOnly, SameSite=Strict, only on this client's address. */
function scout_social_set_cookie( string $id ): void {
	$p = scout_social_people()[ $id ] ?? null;
	if ( ! $p ) {
		return;
	}
	setcookie(
		SCOUT_SOCIAL_COOKIE,
		$id . '.' . $p['ver'] . '.' . scout_social_cookie_sig( $id, (string) $p['ver'] ),
		array(
			'expires'  => time() + SCOUT_SOCIAL_COOKIE_DAYS * DAY_IN_SECONDS,
			'path'     => scout_social_page_path(),
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Strict',
		)
	);
}

/** Sign this browser out of this client's page. */
function scout_social_clear_cookie(): void {
	setcookie(
		SCOUT_SOCIAL_COOKIE,
		'',
		array(
			'expires'  => time() - DAY_IN_SECONDS,
			'path'     => scout_social_page_path(),
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Strict',
		)
	);
}

/** The person this browser is signed in as on the current client, or ''. */
function scout_social_cookie_person(): string {
	$raw   = isset( $_COOKIE[ SCOUT_SOCIAL_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ SCOUT_SOCIAL_COOKIE ] ) ) : '';
	$parts = explode( '.', $raw );
	if ( 3 !== count( $parts ) ) {
		return '';
	}
	list( $id, $ver, $sig ) = $parts;
	$p = scout_social_people()[ $id ] ?? null;
	if ( ! $p || '' === (string) $p['ver'] || ! hash_equals( (string) $p['ver'], $ver ) ) {
		return '';
	}
	return hash_equals( scout_social_cookie_sig( $id, $ver ), $sig ) ? $id : '';
}

/** Scout's own people: operators who can manage the site. They can always preview the page. */
function scout_social_is_operator(): bool {
	return is_user_logged_in() && current_user_can( 'manage_options' ) && Scout_Admin_UI::is_operator();
}

/** Who someone is, from a person's id: what every answer, request and photo is logged under. */
function scout_social_who( string $id ): array {
	$p = scout_social_people()[ $id ] ?? array();
	return array(
		'name'  => (string) ( $p['name'] ?? '' ),
		'email' => (string) ( $p['email'] ?? '' ),
		'rid'   => $id,
		'via'   => 'link',
	);
}

/**
 * Who is looking at the current client's page: a signed-in person (while the client is on) or an
 * operator previewing.
 *
 * @return array{name:string,email:string,rid:string,via:string}|null
 */
function scout_social_viewer(): ?array {
	$row = scout_social_client_row();
	if ( ! $row ) {
		return null;
	}
	$id = $row['on'] ? scout_social_cookie_person() : '';
	if ( '' !== $id ) {
		scout_social_set_cookie( $id ); // 90 days from this visit.
		$all = scout_social_all_people();
		if ( time() - (int) $all[ $id ]['seen'] > HOUR_IN_SECONDS ) {
			$all[ $id ]['seen'] = time();
			update_option( SCOUT_SOCIAL_PEOPLE, $all, false );
		}
		return scout_social_who( $id );
	}
	if ( scout_social_is_operator() ) {
		$user = wp_get_current_user();
		return array( 'name' => (string) $user->display_name, 'email' => (string) $user->user_email, 'rid' => 'user:' . $user->ID, 'via' => 'preview' );
	}
	return null;
}
