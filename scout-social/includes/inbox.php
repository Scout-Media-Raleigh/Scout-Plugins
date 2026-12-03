<?php
/**
 * What the client sends us, and how Scout hears about it.
 *
 * - Requests ("Ask us for a post"): private `scout_social_ask` items with the client's own
 *   words and a status Scout sets (Got it, Working on it, Ready, Posted, We'll call).
 * - Photos and videos: private `scout_social_file` items. Each file is checked by what is
 *   inside it, kept under a random name in uploads/scout-social/in/, and loses its location
 *   data. Who is in them and whether everyone is OK being posted is saved with them.
 * - Everything a client does is an event: a To do row for Scout's operators and one email to
 *   Scout a few minutes later, gathering whatever else came in meanwhile. Previews by Scout's
 *   own operators show in To do but send no email.
 *
 * Requests, photos and events leave the site 90 days after they arrive. The sync routine copies
 * photos into the client's files with Scout before then.
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_ASK    = 'scout_social_ask';
const SCOUT_SOCIAL_UPLOAD = 'scout_social_file';
const SCOUT_SOCIAL_EVENTS = 'scout_social_events';
/** Days a request, a photo or an event stays on the site. */
const SCOUT_SOCIAL_KEEP_DAYS = 90;
/** Largest photo or video a client can send here, in bytes; the host's own limit wins when lower. */
const SCOUT_SOCIAL_UPLOAD_MAX = 209715200;
/** Files one reviewer can send in an hour. */
const SCOUT_SOCIAL_UPLOADS_PER_HOUR = 80;
/** Minutes Scout's email waits, so a run of answers arrives as one email. */
const SCOUT_SOCIAL_MAIL_WAIT = 10;

add_action(
	'init',
	static function () {
		foreach ( array( SCOUT_SOCIAL_ASK => 'Social requests', SCOUT_SOCIAL_UPLOAD => 'Social photos sent in' ) as $type => $label ) {
			register_post_type(
				$type,
				array(
					'label'               => $label,
					'public'              => false,
					'publicly_queryable'  => false,
					'exclude_from_search' => true,
					'show_ui'             => false,
					'show_in_rest'        => false,
					'rewrite'             => false,
					'query_var'           => false,
					'supports'            => array( 'title', 'editor' ),
				)
			);
		}
	}
);

/* ------------------------------------------------------------------ */
/* Requests                                                            */
/* ------------------------------------------------------------------ */

/** Status key => what Scout's screen says, what the client's page says. */
function scout_social_ask_states(): array {
	return array(
		'got'     => array( 'Got it', 'We got it.' ),
		'working' => array( 'Working on it', 'We’re working on it.' ),
		'ready'   => array( 'Ready for them to look at', 'Ready. It’s in your list to look at.' ),
		'posted'  => array( 'Posted', '✓ Posted.' ),
		'call'    => array( 'We’ll call them about it', 'We’ll call you about this one.' ),
	);
}

/**
 * Save a request in the client's own words.
 *
 * @param array $who name, email, rid, via.
 */
function scout_social_add_ask( string $text, array $who ): int {
	$text = trim( substr( sanitize_textarea_field( $text ), 0, 2000 ) );
	if ( '' === $text ) {
		return 0;
	}
	$id = scout_social_quiet(
		static fn() => wp_insert_post(
			wp_slash(
				array(
					'post_type'    => SCOUT_SOCIAL_ASK,
					'post_status'  => 'publish',
					'post_title'   => wp_trim_words( $text, 8, '…' ),
					'post_content' => $text,
				)
			),
			true
		)
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	foreach (
		array(
			'_ssa_status' => 'got',
			'_ssa_word'   => '',
			'_ssa_who'    => (string) ( $who['name'] ?? '' ),
			'_ssa_email'  => (string) ( $who['email'] ?? '' ),
			'_ssa_rid'    => (string) ( $who['rid'] ?? '' ),
			'_ssa_via'    => (string) ( $who['via'] ?? 'link' ),
			'_ssa_at'     => time(),
			'_ssa_nudged' => 0,
		) as $k => $v
	) {
		update_post_meta( (int) $id, $k, $v );
	}
	return (int) $id;
}

/** Requests still on the site, newest first. */
function scout_social_asks(): array {
	return get_posts(
		array(
			'post_type'        => SCOUT_SOCIAL_ASK,
			'post_status'      => 'publish',
			'numberposts'      => 100,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => true,
		)
	);
}

/* ------------------------------------------------------------------ */
/* Photos and videos                                                   */
/* ------------------------------------------------------------------ */

/** uploads/scout-social/in/: random names, never listed, and closed to the web where the host reads .htaccess. */
function scout_social_inbox_dir(): array {
	$base = scout_social_media_dir();
	$dir  = $base['dir'] . '/in';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '/index.php' ) ) {
		file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
	return array( 'dir' => $dir );
}

/** The largest file a client can send from their phone here. */
function scout_social_upload_limit(): int {
	return (int) min( wp_max_upload_size(), SCOUT_SOCIAL_UPLOAD_MAX );
}

/**
 * Take one file a client sent: check it by what is inside, keep it, strip its location.
 * It waits as a draft until the client finishes ("Send photos"); unfinished ones leave in a day.
 *
 * @param array $file An entry from $_FILES.
 * @param array $who  name, email, rid, via.
 * @return array{ok:bool,id?:int,error?:string}
 */
function scout_social_take_upload( array $file, array $who ): array {
	$rid  = (string) ( $who['rid'] ?? '' );
	$tick = 'scout_social_up_' . md5( $rid );
	$sent = (int) get_transient( $tick );
	if ( $sent >= SCOUT_SOCIAL_UPLOADS_PER_HOUR ) {
		return array( 'ok' => false, 'error' => 'busy' );
	}
	if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
		$big = in_array( (int) ( $file['error'] ?? 0 ), array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true );
		return array( 'ok' => false, 'error' => $big ? 'big' : 'failed' );
	}
	$tmp = (string) $file['tmp_name'];
	if ( filesize( $tmp ) > scout_social_upload_limit() ) {
		return array( 'ok' => false, 'error' => 'big' );
	}
	$mime = function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $tmp ) : '';
	$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' )[ $mime ] ?? '';
	if ( '' === $ext && function_exists( 'mime_content_type' ) ) {
		$mime = (string) mime_content_type( $tmp );
		$ext  = array( 'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm' )[ $mime ] ?? '';
	}
	if ( '' === $ext ) {
		return array( 'ok' => false, 'error' => 'type' );
	}
	$dir  = scout_social_inbox_dir()['dir'];
	$name = bin2hex( random_bytes( 12 ) ) . '.' . $ext;
	if ( ! move_uploaded_file( $tmp, $dir . '/' . $name ) ) {
		return array( 'ok' => false, 'error' => 'failed' );
	}
	if ( ! scout_social_strip_meta( $dir . '/' . $name, $ext ) ) {
		wp_delete_file( $dir . '/' . $name );
		return array( 'ok' => false, 'error' => 'type' );
	}
	$orig = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
	$id   = scout_social_quiet(
		static fn() => wp_insert_post(
			array(
				'post_type'   => SCOUT_SOCIAL_UPLOAD,
				'post_status' => 'draft',
				'post_title'  => '' !== $orig ? $orig : $name,
			),
			true
		)
	);
	if ( is_wp_error( $id ) || ! $id ) {
		wp_delete_file( $dir . '/' . $name );
		return array( 'ok' => false, 'error' => 'failed' );
	}
	foreach (
		array(
			'_ssf_file'  => $name,
			'_ssf_kind'  => in_array( $ext, array( 'mp4', 'mov', 'webm' ), true ) ? 'video' : 'photo',
			'_ssf_name'  => $orig,
			'_ssf_size'  => (int) filesize( $dir . '/' . $name ),
			'_ssf_who'   => (string) ( $who['name'] ?? '' ),
			'_ssf_email' => (string) ( $who['email'] ?? '' ),
			'_ssf_rid'   => $rid,
			'_ssf_via'   => (string) ( $who['via'] ?? 'link' ),
			'_ssf_at'    => time(),
		) as $k => $v
	) {
		update_post_meta( (int) $id, $k, $v );
	}
	set_transient( $tick, $sent + 1, HOUR_IN_SECONDS );
	return array( 'ok' => true, 'id' => (int) $id );
}

/**
 * Finish a batch: the files become sent, with what they are for and the answers about people.
 *
 * @param int[] $ids   Draft files this reviewer sent.
 * @param array $about for (a label: "the post on Friday, January 29", "a request", or ""),
 *                     ref (need-…, ask-…, or ""), people (no | yes), ok (yes | no | ""), from.
 * @param array $who   name, email, rid, via.
 * @return int[] The files sent.
 */
function scout_social_send_files( array $ids, array $about, array $who ): array {
	$sent = array();
	foreach ( array_slice( array_unique( array_map( 'intval', $ids ) ), 0, 100 ) as $id ) {
		if ( SCOUT_SOCIAL_UPLOAD !== get_post_type( $id ) || ! scout_social_mine( $id ) || 'draft' !== get_post_status( $id ) || (string) get_post_meta( $id, '_ssf_rid', true ) !== (string) ( $who['rid'] ?? '' ) ) {
			continue;
		}
		scout_social_quiet( static fn() => wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ) );
		update_post_meta( $id, '_ssf_for', (string) ( $about['for'] ?? '' ) );
		update_post_meta( $id, '_ssf_ref', (string) ( $about['ref'] ?? '' ) );
		update_post_meta( $id, '_ssf_people', 'yes' === ( $about['people'] ?? '' ) ? 'yes' : 'no' );
		update_post_meta( $id, '_ssf_ok', 'yes' === ( $about['people'] ?? '' ) ? ( 'yes' === ( $about['ok'] ?? '' ) ? 'yes' : 'no' ) : '' );
		update_post_meta( $id, '_ssf_from', trim( substr( sanitize_text_field( (string) ( $about['from'] ?? '' ) ), 0, 200 ) ) );
		update_post_meta( $id, '_ssf_at', time() );
		$sent[] = $id;
	}
	return $sent;
}

/** Files the client sent, newest first. */
function scout_social_files(): array {
	return get_posts(
		array(
			'post_type'        => SCOUT_SOCIAL_UPLOAD,
			'post_status'      => 'publish',
			'numberposts'      => 300,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => true,
		)
	);
}

/** The words Scout's screen uses for the people answer. */
function scout_social_people_text( int $id ): string {
	if ( 'yes' !== get_post_meta( $id, '_ssf_people', true ) ) {
		return 'No people in them';
	}
	return 'yes' === get_post_meta( $id, '_ssf_ok', true ) ? 'People in them, all OK to post' : 'People in them, not cleared to post';
}

function scout_social_file_delete( int $id ): void {
	$file = basename( (string) get_post_meta( $id, '_ssf_file', true ) );
	$path = scout_social_inbox_dir()['dir'] . '/' . $file;
	if ( '' !== $file && is_file( $path ) ) {
		wp_delete_file( $path );
	}
	scout_social_quiet( static fn() => wp_delete_post( $id, true ) );
}

/* ------------------------------------------------------------------ */
/* Events: To do rows and Scout's email                                */
/* ------------------------------------------------------------------ */

/** Every event, newest last: id, client, at, who, email, rid, via, what, label, note, ref, done, mailed. */
function scout_social_events(): array {
	$e = get_option( SCOUT_SOCIAL_EVENTS, array() );
	return is_array( $e ) ? $e : array();
}

function scout_social_save_events( array $all ): void {
	update_option( SCOUT_SOCIAL_EVENTS, array_slice( array_values( $all ), -400 ), false );
}

/**
 * Record something the client did. The label leaves out the name: "said yes to the Instagram
 * post for Friday, December 4".
 *
 * @param array $who name, email, rid, via.
 */
function scout_social_event( string $what, string $label, string $note, array $who, string $ref = '' ): string {
	$all   = scout_social_events();
	$id    = bin2hex( random_bytes( 5 ) );
	$via   = (string) ( $who['via'] ?? 'link' );
	$all[] = array(
		'id'     => $id,
		'client' => scout_social_client(),
		'at'     => time(),
		'who'    => (string) ( $who['name'] ?? '' ),
		'email'  => (string) ( $who['email'] ?? '' ),
		'rid'    => (string) ( $who['rid'] ?? '' ),
		'via'    => $via,
		'what'   => $what,
		'label'  => $label,
		'note'   => trim( substr( sanitize_textarea_field( $note ), 0, 2000 ) ),
		'ref'    => $ref,
		'done'   => 0,
		'mailed' => 'link' === $via ? 0 : 1,
	);
	scout_social_save_events( $all );
	if ( 'link' === $via && ! wp_next_scheduled( 'scout_social_mail' ) ) {
		wp_schedule_single_event( time() + SCOUT_SOCIAL_MAIL_WAIT * MINUTE_IN_SECONDS, 'scout_social_mail' );
	}
	return $id;
}

/**
 * "Oops, take that back": the answer's event goes quietly if Scout has not seen it yet;
 * otherwise a new event says they took it back.
 *
 * @param array $who name, email, rid, via.
 */
function scout_social_event_undo( string $ref, string $label, array $who ): void {
	$all = scout_social_events();
	for ( $i = count( $all ) - 1; $i >= 0; $i-- ) {
		$e = $all[ $i ];
		if ( $e['ref'] === $ref && $e['rid'] === (string) ( $who['rid'] ?? '' ) && 'undo' !== $e['what'] ) {
			if ( ! $e['done'] && ! $e['mailed'] ) {
				array_splice( $all, $i, 1 );
				scout_social_save_events( $all );
				return;
			}
			break;
		}
	}
	scout_social_event( 'undo', 'took back their answer to ' . $label, '', $who, $ref );
}

function scout_social_event_done( string $id ): void {
	$all  = scout_social_events();
	$slug = scout_social_client();
	foreach ( $all as &$e ) {
		if ( ( 'all' === $id && ( '' === $slug || ( $e['client'] ?? '' ) === $slug ) ) || $e['id'] === $id ) {
			$e['done'] = 1;
		}
	}
	unset( $e );
	scout_social_save_events( $all );
}

/** Events Scout has not marked done, newest first: the current client's, or every client's when none is chosen. */
function scout_social_open_events(): array {
	$slug = scout_social_client();
	return array_reverse( array_values( array_filter( scout_social_events(), static fn( $e ) => empty( $e['done'] ) && ( '' === $slug || ( $e['client'] ?? '' ) === $slug ) ) ) );
}

/** The client an event belongs to, by name. */
function scout_social_event_client( array $e ): string {
	$row = scout_social_client_row( (string) ( $e['client'] ?? '' ) );
	return $row ? $row['name'] : '';
}

/**
 * One event as a sentence: "Sam said yes to … : “note”". With the email, for Scout's own
 * log: "Sam (sam@example.com) said yes to …".
 */
function scout_social_event_text( array $e, bool $with_note = true, bool $with_email = false ): string {
	$who  = (string) $e['who'] . ( $with_email && '' !== (string) ( $e['email'] ?? '' ) && 'preview' !== $e['via'] ? ' (' . $e['email'] . ')' : '' );
	$line = trim( $who . ' ' . $e['label'] );
	if ( $with_note && '' !== (string) $e['note'] ) {
		$line .= ': “' . $e['note'] . '”';
	}
	return $line . ( 'preview' === $e['via'] ? ' (preview)' : '' );
}

/** To do rows, for Scout's operators only: the setup screen they open is theirs. */
add_filter(
	'scout_hub_inbox_items',
	static function ( $items ) {
		$items = is_array( $items ) ? $items : array();
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) || ! Scout_Admin_UI::is_operator() ) {
			return $items;
		}
		foreach ( array_slice( scout_social_open_events(), 0, 50 ) as $e ) {
			$client  = scout_social_event_client( $e );
			$items[] = array(
				'id'      => 'social-' . $e['id'],
				'kind'    => 'other',
				'label'   => 'Social center' . ( '' !== $client ? ': ' . $client : '' ),
				'from'    => scout_social_event_text( $e, false ),
				'preview' => '' !== (string) $e['note'] ? '“' . $e['note'] . '”' : 'Open Social center setup to see it and mark it done.',
				'when'    => (int) $e['at'],
				'url'     => scout_social_admin_url( array( 'client' => (string) ( $e['client'] ?? '' ) ) ) . '#ss-new',
				'waiting' => true,
			);
		}
		return $items;
	}
);

/** Who hears about it: Scout's shared inbox, or the site's admin email on a white-label site. */
function scout_social_notify_to(): string {
	if ( defined( 'SCOUT_SOCIAL_NOTIFY' ) && is_email( (string) SCOUT_SOCIAL_NOTIFY ) ) {
		$to = (string) SCOUT_SOCIAL_NOTIFY;
	} else {
		$to = Scout_Admin_UI::branded() ? 'team@scoutraleigh.com' : (string) get_option( 'admin_email' );
	}
	return (string) apply_filters( 'scout_social_notify_to', $to );
}

/** One email per client with everything their people did since the last one, each line with who did it. */
add_action(
	'scout_social_mail',
	static function () {
		$all  = scout_social_events();
		$todo = array();
		foreach ( $all as $e ) {
			if ( empty( $e['mailed'] ) ) {
				$todo[ (string) ( $e['client'] ?? '' ) ][] = $e;
			}
		}
		$mailed = array();
		foreach ( $todo as $slug => $list ) {
			$client = scout_social_event_client( $list[0] );
			$client = '' !== $client ? $client : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
			$lines  = array();
			foreach ( $list as $e ) {
				$line    = scout_social_event_text( $e, true, true );
				$lines[] = wp_date( 'M j, g:i a', (int) $e['at'] ) . '. ' . $line . ( preg_match( '/[.?!]”?$/u', $line ) ? '' : '.' );
			}
			$subject = 1 === count( $list )
				? sprintf( '%1$s: %2$s', $client, scout_social_event_text( $list[0], false ) )
				: sprintf( '%1$s: %2$d new things in the Social center', $client, count( $list ) );
			$body = sprintf( "New in the Social center for %s:\n\n", $client ) . implode( "\n\n", $lines ) .
				"\n\nSee it and mark it done: " . scout_social_admin_url( array( 'client' => (string) $slug ) ) . "#ss-new\n";
			if ( wp_mail( scout_social_notify_to(), $subject, $body ) ) {
				$mailed[] = (string) $slug;
			}
		}
		if ( $mailed ) {
			foreach ( $all as &$e ) {
				if ( in_array( (string) ( $e['client'] ?? '' ), $mailed, true ) ) {
					$e['mailed'] = 1;
				}
			}
			unset( $e );
			scout_social_save_events( $all );
		}
	}
);

/** Dated, word-for-word lines for the client repo's inputs or critique log (content playbook 2.2). */
function scout_social_notes_for_repo(): string {
	$out = array();
	$slug = scout_social_client();
	foreach ( scout_social_events() as $e ) {
		if ( 'preview' === $e['via'] || '' === (string) $e['note'] || ( $e['client'] ?? '' ) !== $slug ) {
			continue;
		}
		$out[] = '- ' . wp_date( 'Y-m-d', (int) $e['at'] ) . ', ' . $e['who'] . ' (Social center): ' . $e['label'] . ': "' . $e['note'] . '"';
	}
	return implode( "\n", $out );
}

/** Daily: requests, photos and finished events older than 90 days leave; unfinished uploads after a day. */
add_action(
	'scout_social_daily',
	static function () {
		$cut = time() - SCOUT_SOCIAL_KEEP_DAYS * DAY_IN_SECONDS;
		foreach ( get_posts( array( 'post_type' => SCOUT_SOCIAL_UPLOAD, 'post_status' => array( 'draft', 'publish' ), 'numberposts' => 300, 'fields' => 'ids', 'suppress_filters' => true ) ) as $id ) {
			$at    = (int) get_post_meta( (int) $id, '_ssf_at', true );
			$draft = 'draft' === get_post_status( (int) $id );
			if ( $at < ( $draft ? time() - DAY_IN_SECONDS : $cut ) ) {
				scout_social_file_delete( (int) $id );
			}
		}
		foreach ( get_posts( array( 'post_type' => SCOUT_SOCIAL_ASK, 'post_status' => 'any', 'numberposts' => 200, 'fields' => 'ids', 'suppress_filters' => true ) ) as $id ) {
			if ( (int) get_post_meta( (int) $id, '_ssa_at', true ) < $cut ) {
				scout_social_quiet( static fn() => wp_delete_post( (int) $id, true ) );
			}
		}
		scout_social_save_events( array_filter( scout_social_events(), static fn( $e ) => empty( $e['done'] ) || (int) $e['at'] >= $cut ) );
	}
);
