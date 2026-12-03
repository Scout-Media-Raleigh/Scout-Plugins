<?php
/**
 * Where the Social center keeps its posts, answers, campaigns and settings, and the one
 * function that adds or updates a post (used by the import now and by the sync later).
 *
 * A post is a private `scout_social_post` with its caption in post_content and the rest in
 * meta. Pictures live in uploads/scout-social/ under random names and go away 30 days after
 * the post goes out, with the post itself (spec, docs/social-review-spec.md).
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_TYPE     = 'scout_social_post';
const SCOUT_SOCIAL_SETTINGS = 'scout_social_settings';
/** Days ahead a reviewer sees (Joy, 2026-12-03). */
const SCOUT_SOCIAL_AHEAD = 60;
/** Days back a reviewer sees, and how long pictures are kept after a post goes out (Joy, 2026-12-03). */
const SCOUT_SOCIAL_BACK = 30;
/** Review-by date when a post does not name one: this many days before it goes out. */
const SCOUT_SOCIAL_LEAD_DAYS = 5;
/** Largest picture or video copied in, in bytes. */
const SCOUT_SOCIAL_MEDIA_MAX = 104857600;

/** Networks Scout posts to: label, the shape the network shows a post in, and its dot color. */
function scout_social_networks(): array {
	return array(
		'instagram' => array( 'Instagram', 'feed', 'var(--sh-data-3)' ),
		'facebook'  => array( 'Facebook', 'feed', 'var(--sh-data-1)' ),
		'google'    => array( 'Google', 'feed', 'var(--sh-data-2)' ),
		'linkedin'  => array( 'LinkedIn', 'feed', 'var(--sh-data-5)' ),
		'tiktok'    => array( 'TikTok', 'tall', 'var(--sh-data-4)' ),
		'youtube'   => array( 'YouTube', 'feed', 'var(--sh-data-3)' ),
		'pinterest' => array( 'Pinterest', 'feed', 'var(--sh-data-3)' ),
		'threads'   => array( 'Threads', 'feed', 'var(--sh-text-2)' ),
		'x'         => array( 'X', 'feed', 'var(--sh-text-2)' ),
	);
}

/** Post types a network can carry. Stories and reels show tall. */
const SCOUT_SOCIAL_KINDS = array( 'post', 'story', 'reel', 'video', 'carousel' );

add_action( 'init', 'scout_social_register_type' );

function scout_social_register_type(): void {
	register_post_type(
		SCOUT_SOCIAL_TYPE,
		array(
			'label'               => 'Social posts',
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

/**
 * Settings. For the current client: links_on (their people can sign in), campaigns (name =>
 * goal line, Scout's side only) and updated_at. For every client: help_phone (the number at the
 * foot of every screen: Scout's, unless a white-label site sets its own).
 */
function scout_social_settings(): array {
	$s   = get_option( SCOUT_SOCIAL_SETTINGS, array() );
	$s   = is_array( $s ) ? $s : array();
	$row = scout_social_client_row();
	return array(
		'links_on'   => $row ? $row['on'] : false,
		'campaigns'  => $row ? $row['campaigns'] : array(),
		'updated_at' => $row ? $row['updated_at'] : 0,
		'help_phone' => isset( $s['help_phone'] ) ? (string) $s['help_phone'] : ( Scout_Admin_UI::branded() ? '(984) 325-9661' : '' ),
	);
}

/** The help line's number as shown and as a tel: link. */
function scout_social_help(): array {
	$shown  = scout_social_settings()['help_phone'];
	$digits = preg_replace( '/\D/', '', $shown );
	$tel    = 10 === strlen( $digits ) ? '+1' . $digits : ( '' !== $digits ? '+' . $digits : '' );
	return array( 'phone' => $shown, 'tel' => $tel );
}

function scout_social_save_settings( array $s ): void {
	if ( array_key_exists( 'help_phone', $s ) ) {
		update_option( SCOUT_SOCIAL_SETTINGS, array( 'help_phone' => (string) $s['help_phone'] ), false );
	}
	$client = array();
	foreach ( array( 'links_on' => 'on', 'campaigns' => 'campaigns', 'updated_at' => 'updated_at' ) as $k => $field ) {
		if ( array_key_exists( $k, $s ) ) {
			$client[ $field ] = $s[ $k ];
		}
	}
	if ( $client && '' !== scout_social_client() ) {
		scout_social_client_save( scout_social_client(), $client );
	}
}

/** Scout Core's Change log records edits people make; these writes come from Scout's tools. */
function scout_social_quiet( callable $fn ) {
	$paused = class_exists( 'Scout_Changelog' ) && method_exists( 'Scout_Changelog', 'pause' );
	if ( $paused ) {
		Scout_Changelog::pause();
	}
	try {
		return $fn();
	} finally {
		if ( $paused ) {
			Scout_Changelog::resume();
		}
	}
}

/** The time zone a post is shown in: its own, else the site's. */
function scout_social_tz( string $name = '' ): DateTimeZone {
	if ( '' !== $name ) {
		try {
			return new DateTimeZone( $name );
		} catch ( Exception $e ) {
			unset( $e );
		}
	}
	return wp_timezone();
}

/** Find a post by its id in Vista (or the import file). */
function scout_social_find( string $source_id ): int {
	$ids = get_posts(
		array(
			'post_type'        => SCOUT_SOCIAL_TYPE,
			'post_status'      => 'any',
			'meta_key'         => '_ss_source_id', // phpcs:ignore WordPress.DB.SlowDBQuery -- a handful of rows, once per imported post.
			'meta_value'       => $source_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			'fields'           => 'ids',
			'numberposts'      => 1,
			'suppress_filters' => true,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/** uploads/scout-social/, made on first use with an empty index so the folder never lists. */
function scout_social_media_dir(): array {
	$up  = wp_upload_dir( null, false );
	$dir = trailingslashit( $up['basedir'] ) . 'scout-social';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '/index.php' ) ) {
		file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
	return array( 'dir' => $dir, 'url' => trailingslashit( $up['baseurl'] ) . 'scout-social' );
}

/**
 * Copy one picture or video into uploads/scout-social/ under a random name.
 *
 * @param string $path A local file (from a zip) or a temp download.
 * @return array{type:string,file:string}|null
 */
function scout_social_keep_media( string $path ): ?array {
	if ( ! is_file( $path ) || filesize( $path ) > SCOUT_SOCIAL_MEDIA_MAX ) {
		return null;
	}
	$allowed = array(
		'jpg'  => 'image',
		'jpeg' => 'image',
		'png'  => 'image',
		'webp' => 'image',
		'gif'  => 'image',
		'mp4'  => 'video',
		'mov'  => 'video',
		'webm' => 'video',
	);
	$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $path ) : false;
	$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' )[ (string) $mime ] ?? '';
	if ( '' === $ext && function_exists( 'mime_content_type' ) ) {
		$ext = array( 'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm' )[ (string) mime_content_type( $path ) ] ?? '';
	}
	if ( '' === $ext ) {
		return null;
	}
	$where = scout_social_media_dir();
	$name  = bin2hex( random_bytes( 12 ) ) . '.' . $ext;
	if ( ! copy( $path, $where['dir'] . '/' . $name ) ) {
		return null;
	}
	return array( 'type' => $allowed[ $ext ], 'file' => $name );
}

/** Fetch a picture from a web address and keep it. */
function scout_social_fetch_media( string $url ): ?array {
	if ( ! wp_http_validate_url( $url ) ) {
		return null;
	}
	if ( ! function_exists( 'download_url' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$tmp = download_url( $url, 30 );
	if ( is_wp_error( $tmp ) ) {
		return null;
	}
	$kept = scout_social_keep_media( $tmp );
	wp_delete_file( $tmp );
	return $kept;
}

function scout_social_drop_media( array $media ): void {
	$dir = scout_social_media_dir()['dir'];
	foreach ( $media as $m ) {
		$file = basename( (string) ( $m['file'] ?? '' ) );
		if ( '' !== $file && is_file( $dir . '/' . $file ) ) {
			wp_delete_file( $dir . '/' . $file );
		}
	}
}

/**
 * Add or update one post. A post someone already answered goes back to "Waiting on you"
 * when its caption, pictures or time change, with a note saying we updated it.
 *
 * @param array  $row   id, network, type, caption, media[], post_at, timezone, review_by, campaign.
 * @param string $files Folder holding pictures named in media (an unpacked zip), or ''.
 * @return array{id:int,result:string,error:string}
 */
function scout_social_upsert( array $row, string $files = '' ): array {
	$source = substr( preg_replace( '/[^A-Za-z0-9_.:-]/', '', (string) ( $row['id'] ?? '' ) ), 0, 64 );
	if ( '' === $source ) {
		return array( 'id' => 0, 'result' => 'skipped', 'error' => 'A post has no id.' );
	}
	$network = sanitize_key( (string) ( $row['network'] ?? '' ) );
	if ( ! isset( scout_social_networks()[ $network ] ) ) {
		return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'Post %s: "%s" is not a network Scout posts to.', $source, $network ) );
	}
	$kind = sanitize_key( (string) ( $row['type'] ?? 'post' ) );
	$kind = in_array( $kind, SCOUT_SOCIAL_KINDS, true ) ? $kind : 'post';
	$tzn  = (string) ( $row['timezone'] ?? '' );
	$tz   = scout_social_tz( $tzn );
	if ( '' === trim( (string) ( $row['post_at'] ?? '' ) ) ) {
		return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'Post %s has no post time.', $source ) );
	}
	try {
		$when = new DateTimeImmutable( (string) ( $row['post_at'] ?? '' ), $tz );
	} catch ( Exception $e ) {
		return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'Post %s: the post time "%s" is not a date and time.', $source, (string) ( $row['post_at'] ?? '' ) ) );
	}
	$when    = $when->setTimezone( $tz );
	$by      = (string) ( $row['review_by'] ?? '' );
	$by      = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $by ) ? $by : $when->modify( '-' . SCOUT_SOCIAL_LEAD_DAYS . ' days' )->format( 'Y-m-d' );
	$caption = trim( str_replace( array( "\r\n", "\r" ), "\n", wp_strip_all_tags( (string) ( $row['caption'] ?? '' ) ) ) );
	$sources = array_values( array_filter( array_map( 'strval', (array) ( $row['media'] ?? array() ) ) ) );
	$hash    = md5( wp_json_encode( array( $caption, $sources, $when->getTimestamp() ) ) );
	$camp    = trim( substr( sanitize_text_field( (string) ( $row['campaign'] ?? '' ) ), 0, 80 ) );

	$id   = scout_social_find( $source );
	$prev = $id ? (string) get_post_meta( $id, '_ss_hash', true ) : '';
	if ( $id && $prev === $hash ) {
		// Same post. Only the plan fields can move without asking again.
		update_post_meta( $id, '_ss_review_by', $by );
		update_post_meta( $id, '_ss_campaign', $camp );
		return array( 'id' => $id, 'result' => 'same', 'error' => '' );
	}

	$old_media = $id ? (array) get_post_meta( $id, '_ss_media', true ) : array();
	$old_src   = $id ? (array) get_post_meta( $id, '_ss_media_src', true ) : array();
	$media     = $old_media;
	if ( ! $id || $old_src !== $sources ) {
		$media = array();
		foreach ( $sources as $src ) {
			if ( preg_match( '#^https?://#i', $src ) ) {
				$kept = scout_social_fetch_media( $src );
			} else {
				$local = '' !== $files ? $files . '/' . basename( $src ) : '';
				$kept  = '' !== $local ? scout_social_keep_media( $local ) : null;
			}
			if ( ! $kept ) {
				scout_social_drop_media( $media );
				return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'Post %s: the picture "%s" could not be read. Use a JPG, PNG, WebP, GIF, MP4, MOV or WebM under 100 MB.', $source, $src ) );
			}
			$media[] = $kept;
		}
	}

	$label = scout_social_networks()[ $network ][0];
	$saved = scout_social_quiet(
		static function () use ( $id, $label, $when, $caption ) {
			$args = array(
				'post_type'    => SCOUT_SOCIAL_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $label . ', ' . $when->format( 'M j, Y g:i a' ),
				'post_content' => $caption,
			);
			if ( $id ) {
				$args['ID'] = $id;
				return wp_update_post( wp_slash( $args ), true );
			}
			return wp_insert_post( wp_slash( $args ), true );
		}
	);
	if ( is_wp_error( $saved ) || ! $saved ) {
		if ( $media !== $old_media ) {
			scout_social_drop_media( $media );
		}
		return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'Post %s could not be saved.', $source ) );
	}
	if ( $media !== $old_media ) {
		scout_social_drop_media( $old_media );
	}

	$meta = array(
		'_ss_source_id' => $source,
		'_ss_network'   => $network,
		'_ss_kind'      => $kind,
		'_ss_post_at'   => $when->getTimestamp(),
		'_ss_tz'        => $tz->getName(),
		'_ss_review_by' => $by,
		'_ss_campaign'  => $camp,
		'_ss_media'     => $media,
		'_ss_media_src' => $sources,
		'_ss_hash'      => $hash,
	);
	foreach ( $meta as $k => $v ) {
		update_post_meta( (int) $saved, $k, $v );
	}
	if ( ! $id ) {
		update_post_meta( (int) $saved, '_ss_state', 'waiting' );
		update_post_meta( (int) $saved, '_ss_answers', array() );
		return array( 'id' => (int) $saved, 'result' => 'added', 'error' => '' );
	}
	$state = (string) get_post_meta( $id, '_ss_state', true );
	if ( 'waiting' !== $state ) {
		update_post_meta( $id, '_ss_state', 'waiting' );
		scout_social_note( $id, array( 'what' => 'updated' ) );
	}
	return array( 'id' => $id, 'result' => 'updated', 'error' => '' );
}

/** Add a line to a post's history: who answered what, when, and any note. */
function scout_social_note( int $id, array $line ): void {
	$all   = (array) get_post_meta( $id, '_ss_answers', true );
	$all[] = array_merge( array( 'at' => time() ), $line );
	update_post_meta( $id, '_ss_answers', array_slice( $all, -20 ) );
}

/**
 * Record an answer. Only a post that is waiting can be answered.
 *
 * @param string $what approved | changes | skipped ("Don't post this").
 * @param array  $who  name, rid (reviewer id or user:<id>), via (link | preview).
 */
function scout_social_answer( int $id, string $what, string $note, array $who ): bool {
	if ( SCOUT_SOCIAL_TYPE !== get_post_type( $id ) || ! scout_social_mine( $id ) || 'waiting' !== get_post_meta( $id, '_ss_state', true ) ) {
		return false;
	}
	if ( ! in_array( $what, array( 'approved', 'changes', 'skipped' ), true ) ) {
		return false;
	}
	$note = trim( substr( sanitize_textarea_field( $note ), 0, 2000 ) );
	if ( 'changes' === $what && '' === $note ) {
		return false;
	}
	update_post_meta( $id, '_ss_state', $what );
	scout_social_note(
		$id,
		array(
			'what'  => $what,
			'note'  => $note,
			'who'   => (string) ( $who['name'] ?? '' ),
			'email' => (string) ( $who['email'] ?? '' ),
			'rid'   => (string) ( $who['rid'] ?? '' ),
			'via'   => (string) ( $who['via'] ?? 'link' ),
		)
	);
	/**
	 * Fires after a reviewer answers. Step 3 writes the Site log line here.
	 *
	 * @param int    $id   The post.
	 * @param string $what approved | changes | skipped.
	 * @param string $note The reviewer's note.
	 * @param array  $who  Who answered.
	 */
	do_action( 'scout_social_answered', $id, $what, $note, $who );
	return true;
}

/**
 * "Oops, take that back": the reviewer's own answer, within the hour, goes back to waiting.
 *
 * @param array $who name, rid, via.
 */
function scout_social_post_undo( int $id, array $who ): bool {
	if ( SCOUT_SOCIAL_TYPE !== get_post_type( $id ) || ! scout_social_mine( $id ) ) {
		return false;
	}
	$state   = (string) get_post_meta( $id, '_ss_state', true );
	$answers = (array) get_post_meta( $id, '_ss_answers', true );
	$last    = $answers ? (array) end( $answers ) : array();
	if ( ! in_array( $state, array( 'approved', 'changes', 'skipped' ), true ) || ( $last['what'] ?? '' ) !== $state
		|| ( $last['rid'] ?? '' ) !== (string) ( $who['rid'] ?? '' ) || time() - (int) ( $last['at'] ?? 0 ) > HOUR_IN_SECONDS ) {
		return false;
	}
	update_post_meta( $id, '_ss_state', 'waiting' );
	scout_social_note( $id, array( 'what' => 'undone', 'who' => (string) ( $who['name'] ?? '' ), 'rid' => (string) ( $who['rid'] ?? '' ) ) );
	return true;
}

/** Posts a reviewer sees: the next 60 days and the last 30, soonest first. */
function scout_social_window(): array {
	$now = time();
	return get_posts(
		array(
			'post_type'        => SCOUT_SOCIAL_TYPE,
			'post_status'      => 'publish',
			'numberposts'      => 500,
			'meta_key'         => '_ss_post_at', // phpcs:ignore WordPress.DB.SlowDBQuery -- private posts, a few hundred at most.
			'orderby'          => 'meta_value_num',
			'order'            => 'ASC',
			'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => '_ss_post_at',
					'value'   => array( $now - SCOUT_SOCIAL_BACK * DAY_IN_SECONDS, $now + SCOUT_SOCIAL_AHEAD * DAY_IN_SECONDS ),
					'compare' => 'BETWEEN',
					'type'    => 'NUMERIC',
				),
			),
			'suppress_filters' => true,
		)
	);
}

/** Counts for the operator screen and, in step 3, Home and To do. */
function scout_social_counts(): array {
	$c = array( 'waiting' => 0, 'late' => 0, 'changes' => 0, 'skipped' => 0, 'approved' => 0 );
	$today = wp_date( 'Y-m-d' );
	foreach ( scout_social_window() as $p ) {
		$state = (string) get_post_meta( $p->ID, '_ss_state', true );
		if ( isset( $c[ $state ] ) ) {
			++$c[ $state ];
		}
		if ( 'waiting' === $state && (string) get_post_meta( $p->ID, '_ss_review_by', true ) < $today ) {
			++$c['late'];
		}
	}
	return $c;
}

/** Remove one post and its pictures. */
function scout_social_delete( int $id ): void {
	scout_social_drop_media( (array) get_post_meta( $id, '_ss_media', true ) );
	scout_social_quiet( static fn() => wp_delete_post( $id, true ) );
}

/** Daily: posts that went out more than 30 days ago leave, pictures and all. */
add_action(
	'scout_social_daily',
	static function () {
		$old = get_posts(
			array(
				'post_type'        => SCOUT_SOCIAL_TYPE,
				'post_status'      => 'any',
				'numberposts'      => 200,
				'fields'           => 'ids',
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_ss_post_at',
						'value'   => time() - SCOUT_SOCIAL_BACK * DAY_IN_SECONDS,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
				'suppress_filters' => true,
			)
		);
		foreach ( $old as $id ) {
			scout_social_delete( (int) $id );
		}
	}
);
