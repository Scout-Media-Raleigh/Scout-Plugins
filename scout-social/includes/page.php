<?php
/**
 * Each client's page at /social/<address>/ on the site that runs the plugin (Scout's own).
 *
 * GET returns the same small shell to everyone (no posts, no names), for every address, known
 * or not, so a host's page cache can never hand one person's page to another and nobody can
 * tell from the page which addresses are clients. The shell's script POSTs to the same address
 * with the X-Scout-Social header; the reply carries the client's posts, plans and requests only
 * after the cookie checks out, and otherwise asks them to sign in with an emailed code. The page
 * loads no theme and no tracking, and asks no other site for anything: its two brand fonts come
 * from the plugin (assets/fonts).
 *
 * The client sees a small dashboard (spec, "Client view"): what needs them first, as a list of
 * posts, month plans and photo asks, soonest first, then their posts, plans, requests and photos.
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_VAR    = 'scout_social';
const SCOUT_SOCIAL_ROUTES = 'scout_social_routes';

/** A client's page: /social/<address>/ (the current client's when no address is given). */
function scout_social_page_url( string $slug = '' ): string {
	$slug = '' !== $slug ? $slug : scout_social_client();
	return home_url( '/' . scout_social_base() . '/' . $slug . '/' );
}

function scout_social_page_path( string $slug = '' ): string {
	return (string) wp_parse_url( scout_social_page_url( $slug ), PHP_URL_PATH );
}

function scout_social_rules(): void {
	add_rewrite_rule( '^' . scout_social_base() . '/([a-z0-9][a-z0-9-]{0,39})/?$', 'index.php?' . SCOUT_SOCIAL_VAR . '=$matches[1]', 'top' );
}

add_action(
	'init',
	static function () {
		scout_social_rules();
		if ( get_option( SCOUT_SOCIAL_ROUTES ) !== SCOUT_SOCIAL_VERSION . '|' . scout_social_base() ) {
			flush_rewrite_rules( false );
			update_option( SCOUT_SOCIAL_ROUTES, SCOUT_SOCIAL_VERSION . '|' . scout_social_base(), false );
		}
	}
);

add_filter(
	'query_vars',
	static function ( array $vars ): array {
		$vars[] = SCOUT_SOCIAL_VAR;
		return $vars;
	}
);

add_action(
	'template_redirect',
	static function () {
		$slug = (string) get_query_var( SCOUT_SOCIAL_VAR );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{0,39}$/', $slug ) ) {
			return;
		}
		// An address that is not a client gets the same page and the same answers, with nothing to sign in to.
		scout_social_client( $slug );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			scout_social_api();
		} else {
			scout_social_shell();
		}
		exit;
	},
	1
);

/* ------------------------------------------------------------------ */
/* The data the page draws                                             */
/* ------------------------------------------------------------------ */

/** The client's name and logo for the top of the page. */
function scout_social_brand(): array {
	$row = scout_social_client_row();
	return array(
		'name' => $row ? html_entity_decode( $row['name'], ENT_QUOTES, 'UTF-8' ) : '',
		'logo' => $row ? scout_social_client_logo( $row ) : '',
	);
}

/** "today at 2:00 pm" or "on Dec 2 at 2:00 pm". */
function scout_social_when_text( int $ts ): string {
	if ( ! $ts ) {
		return '';
	}
	$day = wp_date( 'Y-m-d', $ts ) === wp_date( 'Y-m-d' ) ? 'today' : 'on ' . wp_date( 'M j', $ts );
	return $day . ' at ' . wp_date( 'g:i a', $ts );
}

/** One post as the page draws it. Every date is worked out here, in the post's own time zone. */
function scout_social_card_data( WP_Post $p, string $today ): array {
	$id      = $p->ID;
	$network = (string) get_post_meta( $id, '_ss_network', true );
	$kind    = (string) get_post_meta( $id, '_ss_kind', true );
	$net     = scout_social_networks()[ $network ] ?? array( ucfirst( $network ), 'feed', 'var(--sh-text-2)' );
	$tz      = scout_social_tz( (string) get_post_meta( $id, '_ss_tz', true ) );
	$at      = (int) get_post_meta( $id, '_ss_post_at', true );
	$by      = (string) get_post_meta( $id, '_ss_review_by', true );
	$state   = (string) get_post_meta( $id, '_ss_state', true );
	$tall    = in_array( $kind, array( 'story', 'reel' ), true );
	$label   = $net[0] . ( $tall ? ' ' . $kind : '' );
	$answers = (array) get_post_meta( $id, '_ss_answers', true );
	$last    = $answers ? (array) end( $answers ) : array();
	$by_ts   = (int) strtotime( $by . ' 12:00:00 UTC' );
	$media   = array();
	$dir     = scout_social_media_dir();
	foreach ( (array) get_post_meta( $id, '_ss_media', true ) as $m ) {
		$media[] = array(
			'type' => 'video' === ( $m['type'] ?? '' ) ? 'video' : 'image',
			'url'  => $dir['url'] . '/' . rawurlencode( basename( (string) ( $m['file'] ?? '' ) ) ),
		);
	}
	$answer = null;
	if ( in_array( $state, array( 'approved', 'changes', 'skipped' ), true ) && $state === ( $last['what'] ?? '' ) ) {
		$answer = array(
			'who'  => (string) ( $last['who'] ?? '' ),
			'on'   => wp_date( 'M j', (int) $last['at'] ),
			'note' => (string) ( $last['note'] ?? '' ),
		);
	}
	return array(
		'id'       => $id,
		'network'  => $label,
		'shape'    => $tall ? 'tall' : $net[1],
		'dot'      => $net[2],
		'caption'  => (string) $p->post_content,
		'media'    => $media,
		'when'     => wp_date( 'l, F j', $at, $tz ) . ' at ' . wp_date( 'g:i a', $at, $tz ),
		'day_text' => wp_date( 'l, F', $at, $tz ) . "\u{00a0}" . wp_date( 'j', $at, $tz ),
		'short'    => wp_date( 'M j', $at, $tz ),
		'day'      => wp_date( 'Y-m-d', $at, $tz ),
		'time'     => wp_date( 'g:i a', $at, $tz ),
		'past'     => $at < time(),
		'by'       => $by,
		'by_text'  => gmdate( 'l, F j', $by_ts ),
		'late'     => 'waiting' === $state && $by < $today,
		'state'    => $state,
		'campaign' => (string) get_post_meta( $id, '_ss_campaign', true ),
		'updated'  => 'waiting' === $state && 'updated' === ( $last['what'] ?? '' ),
		'answer'   => $answer,
	);
}

/** "a", or "an" before a vowel sound: "an Instagram story". */
function scout_social_article( string $word ): string {
	return preg_match( '/^[aeiou]/i', $word ) ? 'an' : 'a';
}

/** How one post is named on the page and in Scout's To do: title, and "the Instagram post for Friday, December 4". */
function scout_social_post_words( array $c, string $kind ): array {
	$net  = preg_replace( '/ (story|reel)$/', '', $c['network'] );
	$day  = $c['day_text'];
	$tall = in_array( $kind, array( 'story', 'reel' ), true );
	$what = $tall ? $kind : ( 'video' === $kind ? 'video' : 'post' );
	return array(
		'title' => $tall ? 'Here’s ' . scout_social_article( $net ) . ' ' . $net . ' ' . $kind . '.' : 'Here’s ' . scout_social_article( $what ) . ' ' . $what . ' for ' . $net . '.',
		'name'  => $net . ' ' . $what,
		'label' => 'the ' . $net . ' ' . $what . ' for ' . $day,
	);
}

/** The viewer's first name, for "Hi Pat." */
function scout_social_first_name( string $name ): string {
	$name = trim( $name );
	return '' === $name ? '' : (string) strtok( $name, ' ' );
}

/**
 * Everything waiting on the client, soonest first: posts, month plans and photo asks.
 * Each has a key the page sends back: post-12, plan-34, need-34-ab12cd34.
 */
function scout_social_queue( array $posts, array $plans ): array {
	$q     = array();
	$order = array( 'post' => 0, 'plan' => 1, 'need' => 2 );
	foreach ( $posts as $c ) {
		// A post whose time passed without a yes did not go out; Scout picks a new day, so it is not asked about.
		if ( 'waiting' !== $c['state'] || $c['past'] ) {
			continue;
		}
		$q[] = array(
			'key'     => 'post-' . $c['id'],
			'kind'    => 'post',
			'title'   => $c['title'],
			'name'    => $c['name'],
			'label'   => $c['label'],
			'when'    => $c['day_text'],
			'today'   => $c['day'] === wp_date( 'Y-m-d' ),
			'past'    => $c['past'],
			'media'   => $c['media'],
			'tall'    => 'tall' === $c['shape'],
			'words'   => $c['caption'],
			'updated' => $c['updated'],
			'by'      => $c['by'],
			'sort'    => $c['day'],
		);
	}
	foreach ( $plans as $p ) {
		if ( 'planning' === $p['state'] ) {
			continue;
		}
		if ( 'waiting' === $p['state'] ) {
			$q[] = array(
				'key'     => 'plan-' . $p['id'],
				'kind'    => 'plan',
				'label'   => $p['month'] . '’s plan',
				'month'   => $p['month'],
				'goal'    => $p['goal'],
				'items'   => $p['items'],
				'updated' => $p['updated'],
				'by'      => $p['by'],
				'sort'    => $p['ym'],
			);
		}
		foreach ( $p['items'] as $r ) {
			if ( '' === $r['need'] || '' !== $r['img'] || '' !== $r['got'] ) {
				continue;
			}
			$q[] = array(
				'key'   => 'need-' . $p['id'] . '-' . $r['key'],
				'kind'  => 'need',
				'label' => 'the photo ask for ' . $r['when'],
				'what'  => $r['need'],
				'why'   => 'a post on ' . $r['when'],
				'when'  => $r['when'],
				'by'    => $p['by'],
				'sort'  => $r['date'],
			);
		}
	}
	usort( $q, static fn( $a, $b ) => array( $a['by'], $order[ $a['kind'] ], $a['sort'] ) <=> array( $b['by'], $order[ $b['kind'] ], $b['sort'] ) );
	return $q;
}

/**
 * The rest of the dashboard: their posts on the calendar, from 30 days back on (each one opens),
 * every month's plan, what they asked for, and how many photos they have sent.
 */
function scout_social_coming( array $posts, array $plans, array $viewer ): array {
	$out = array( 'posts' => array(), 'plans' => array(), 'asked' => array(), 'sent' => 0 );
	foreach ( $posts as $c ) {
		$first = $c['media'][0] ?? null;
		$who   = (string) ( $c['answer']['who'] ?? '' );
		$out['posts'][] = array(
			'key'   => 'post-' . $c['id'],
			'kind'  => 'post',
			'title' => $c['title'],
			'name'  => $c['name'],
			'when'  => $c['day_text'],
			'img'   => $first && 'image' === $first['type'] ? $first['url'] : '',
			'video' => $first && 'video' === $first['type'],
			'media' => $c['media'],
			'tall'  => 'tall' === $c['shape'],
			'words' => $c['caption'],
			'date'  => $c['day'],
			'time'  => $c['time'],
			'past'  => $c['past'],
			// A post whose time passed without a yes did not go out; Scout moves it to a new day.
			'state' => $c['past'] && 'waiting' === $c['state'] ? 'moved' : ( array( 'waiting' => 'waiting', 'approved' => 'yes', 'changes' => 'change', 'skipped' => 'skip' )[ $c['state'] ] ?? 'waiting' ),
			'who'   => '' === $who || $who === $viewer['name'] ? '' : scout_social_first_name( $who ),
			'on'    => (string) ( $c['answer']['on'] ?? '' ),
			'note'  => (string) ( $c['answer']['note'] ?? '' ),
		);
	}
	$out['posts'] = array_slice( $out['posts'], 0, 120 );
	foreach ( $plans as $p ) {
		$out['plans'][] = array(
			'key'   => 'plan-' . $p['id'],
			'kind'  => 'plan',
			'month' => $p['month'],
			'goal'  => $p['goal'],
			'note'  => $p['note'],
			'items' => $p['items'],
			'state' => array( 'waiting' => 'waiting', 'approved' => 'yes', 'changes' => 'change', 'planning' => 'planning' )[ $p['state'] ] ?? 'planning',
		);
	}
	$states = scout_social_ask_states();
	foreach ( array_slice( scout_social_asks(), 0, 20 ) as $a ) {
		$status = (string) get_post_meta( $a->ID, '_ssa_status', true );
		$out['asked'][] = array(
			'id'     => $a->ID,
			'what'   => (string) $a->post_content,
			'on'     => wp_date( 'M j', (int) get_post_meta( $a->ID, '_ssa_at', true ) ),
			'line'   => $states[ $status ][1] ?? $states['got'][1],
			'word'   => (string) get_post_meta( $a->ID, '_ssa_word', true ),
			'done'   => 'posted' === $status,
			'nudged' => time() - (int) get_post_meta( $a->ID, '_ssa_nudged', true ) < DAY_IN_SECONDS,
		);
	}
	$out['sent'] = count( scout_social_files() );
	return $out;
}

/** Everything the page needs for one viewer. */
function scout_social_payload( array $viewer ): array {
	$today = wp_date( 'Y-m-d' );
	$posts = array();
	foreach ( scout_social_window() as $p ) {
		$c          = scout_social_card_data( $p, $today );
		$c         += scout_social_post_words( $c, (string) get_post_meta( $p->ID, '_ss_kind', true ) );
		$posts[]    = $c;
	}
	$plans = array_map( 'scout_social_plan_data', scout_social_plans() );
	return array(
		'ok'        => true,
		'brand'     => scout_social_brand(),
		// Scout's bolt and name show unless the site is white-label (SCOUT_HUB_BRAND false), as in the Scout menu.
		'scout'     => ! defined( 'SCOUT_HUB_BRAND' ) || (bool) SCOUT_HUB_BRAND,
		'me'        => scout_social_first_name( $viewer['name'] ),
		'meFull'    => $viewer['name'],
		'meEmail'   => 'preview' === $viewer['via'] ? '' : $viewer['email'],
		'preview'   => 'preview' === $viewer['via'],
		'linksOn'   => scout_social_settings()['links_on'],
		'help'      => scout_social_help(),
		'maxUpload' => scout_social_upload_limit(),
		'queue'     => scout_social_queue( $posts, $plans ),
		'coming'    => scout_social_coming( $posts, $plans, $viewer ),
		'today'     => wp_date( 'Y-m-d' ),
		'weekStart' => (int) get_option( 'start_of_week', 0 ),
		'reports'   => scout_social_report_list(),
	);
}

/* ------------------------------------------------------------------ */
/* POST: load, answer, send                                            */
/* ------------------------------------------------------------------ */

/** post-12 → [post, 12, ''], need-34-ab12cd34 → [need, 34, ab12cd34]. */
function scout_social_parse_key( string $key ): array {
	if ( ! preg_match( '/^(post|plan|need)-(\d+)(?:-([a-f0-9]{8}))?$/', $key, $m ) ) {
		return array( '', 0, '' );
	}
	return array( $m[1], (int) $m[2], (string) ( $m[3] ?? '' ) );
}

/** What the page names a queue item by, read fresh from the store. */
function scout_social_key_label( string $key ): string {
	list( $kind, $id, $item ) = scout_social_parse_key( $key );
	if ( ! scout_social_mine( $id ) ) {
		return '';
	}
	if ( 'post' === $kind && SCOUT_SOCIAL_TYPE === get_post_type( $id ) ) {
		$c = scout_social_card_data( get_post( $id ), wp_date( 'Y-m-d' ) );
		return scout_social_post_words( $c, (string) get_post_meta( $id, '_ss_kind', true ) )['label'];
	}
	if ( SCOUT_SOCIAL_PLAN === get_post_type( $id ) ) {
		$p = scout_social_plan_data( get_post( $id ) );
		if ( 'plan' === $kind ) {
			return $p['month'] . '’s plan';
		}
		foreach ( $p['items'] as $r ) {
			if ( $r['key'] === $item ) {
				return 'the photo ask for ' . $r['when'];
			}
		}
	}
	return '';
}

/** "3 photos", "1 video", "2 photos and 1 video". */
function scout_social_count_files( array $ids ): string {
	$n = array( 'photo' => 0, 'video' => 0 );
	foreach ( $ids as $id ) {
		$k = (string) get_post_meta( (int) $id, '_ssf_kind', true );
		if ( isset( $n[ $k ] ) ) {
			++$n[ $k ];
		}
	}
	$parts = array();
	foreach ( $n as $k => $c ) {
		if ( $c ) {
			$parts[] = $c . ' ' . $k . ( 1 === $c ? '' : 's' );
		}
	}
	return implode( ' and ', $parts );
}

/** Answer a queue item: yes, change, skip (posts) or none (photo asks). Returns what the page says next. */
function scout_social_reply( string $do, string $key, string $note, array $viewer ): string {
	list( $kind, $id, $item ) = scout_social_parse_key( $key );
	$label                    = scout_social_key_label( $key );
	if ( '' === $label ) {
		return 'stale';
	}
	$note = trim( $note );
	if ( 'change' === $do && '' === $note ) {
		return 'note';
	}
	$done = false;
	if ( 'post' === $kind ) {
		$what = array( 'yes' => 'approved', 'change' => 'changes', 'skip' => 'skipped' )[ $do ] ?? '';
		$done = '' !== $what && scout_social_answer( $id, $what, $note, $viewer );
		$says = array( 'yes' => 'said yes to ', 'change' => 'wants a change to ', 'skip' => 'said don’t post ' )[ $do ] ?? '';
	} elseif ( 'plan' === $kind ) {
		$what = array( 'yes' => 'approved', 'change' => 'changes' )[ $do ] ?? '';
		$done = '' !== $what && scout_social_plan_answer( $id, $what, $note, $viewer );
		$says = array( 'yes' => 'said yes to ', 'change' => 'wants a change to ' )[ $do ] ?? '';
	} elseif ( 'need' === $kind && 'none' === $do ) {
		$done = scout_social_need_answer( $id, $item, 'none', $viewer );
		$says = 'has no photo for ';
	}
	if ( ! $done ) {
		return 'stale';
	}
	scout_social_event( $do, $says . $label, $note, $viewer, $key );
	return $do;
}

function scout_social_api(): void {
	// A custom header no other site can send without our say-so: the page's own script only.
	if ( '1' !== ( $_SERVER['HTTP_X_SCOUT_SOCIAL'] ?? '' ) ) {
		wp_send_json( array( 'ok' => false, 'error' => 'bad_request' ), 400 );
	}
	$multipart = false !== stripos( (string) ( $_SERVER['CONTENT_TYPE'] ?? '' ), 'multipart/form-data' );
	if ( $multipart ) {
		$in = array( 'do' => 'upload' );
	} else {
		$in = json_decode( (string) file_get_contents( 'php://input' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the request body.
		$in = is_array( $in ) ? $in : array();
	}
	$do = sanitize_key( (string) ( $in['do'] ?? 'load' ) );

	// Signing in: the same answers for every email and every address, so nobody learns who is on a list.
	$signin = array( 'ok' => false, 'signin' => true, 'help' => scout_social_help(), 'scout' => Scout_Admin_UI::branded() );
	if ( 'code' === $do ) {
		scout_social_send_code( (string) ( $in['email'] ?? '' ) );
		wp_send_json( $signin + array( 'sent' => true ) );
	}
	if ( 'verify' === $do ) {
		$pid = scout_social_client_row() && scout_social_client_row()['on'] ? scout_social_check_code( (string) ( $in['email'] ?? '' ), (string) ( $in['code'] ?? '' ) ) : '';
		if ( '' === $pid ) {
			wp_send_json( $signin + array( 'error' => 'code' ) );
		}
		scout_social_set_cookie( $pid );
		$_COOKIE[ SCOUT_SOCIAL_COOKIE ] = $pid . '.' . scout_social_people()[ $pid ]['ver'] . '.' . scout_social_cookie_sig( $pid, (string) scout_social_people()[ $pid ]['ver'] );
		$do = 'load';
	}
	if ( 'signout' === $do ) {
		scout_social_clear_cookie();
		wp_send_json( $signin + array( 'out' => true ) );
	}

	$viewer = scout_social_viewer();
	if ( ! $viewer ) {
		wp_send_json( $signin );
	}

	$said = '';
	$key  = (string) ( $in['key'] ?? '' );
	$note = (string) ( $in['note'] ?? '' );
	$ids  = array_map( 'intval', (array) ( $in['files'] ?? array() ) );
	$abt  = array(
		'people' => 'yes' === ( $in['people'] ?? '' ) ? 'yes' : 'no',
		'ok'     => 'yes' === ( $in['ok'] ?? '' ) ? 'yes' : 'no',
		'from'   => (string) ( $in['from'] ?? '' ),
	);
	$about_people = static function ( array $sent ) use ( $abt ): string {
		if ( ! $sent ) {
			return '';
		}
		if ( 'yes' !== $abt['people'] ) {
			return ' (no people in them)';
		}
		return 'yes' === $abt['ok'] ? ' (people in them, all OK to post)' : ' (people in them, not cleared to post)';
	};

	switch ( $do ) {
		case 'upload':
			// One file per request, so each can be as big as the host allows; no page data back.
			wp_send_json( scout_social_take_upload( (array) ( $_FILES['file'] ?? array() ), $viewer ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked by content in scout_social_take_upload().
			break;
		case 'yes':
		case 'change':
		case 'skip':
		case 'none':
			$said = scout_social_reply( $do, $key, $note, $viewer );
			if ( 'note' === $said ) {
				wp_send_json( array( 'ok' => false, 'error' => 'note' ) );
			}
			break;
		case 'undo':
			list( $kind, $id, $item ) = scout_social_parse_key( $key );
			$label                    = scout_social_key_label( $key );
			$done                     = '' === $label ? false : ( 'post' === $kind ? scout_social_post_undo( $id, $viewer ) : ( '' !== $kind && scout_social_plan_undo( $id, 'need' === $kind ? $item : '', $viewer ) ) );
			if ( $done ) {
				scout_social_event_undo( $key, $label, $viewer );
			}
			$said = $done ? 'undo' : 'stale';
			break;
		case 'ask':
			$text = trim( (string) ( $in['text'] ?? '' ) );
			$ask  = scout_social_add_ask( $text, $viewer );
			if ( ! $ask ) {
				wp_send_json( array( 'ok' => false, 'error' => 'note' ) );
			}
			$sent = scout_social_send_files( $ids, $abt + array( 'for' => 'A request: “' . wp_trim_words( $text, 10, '…' ) . '”', 'ref' => 'ask-' . $ask ), $viewer );
			scout_social_event( 'ask', 'asked for a post' . ( $sent ? ', with ' . scout_social_count_files( $sent ) . $about_people( $sent ) : '' ), $text, $viewer, 'ask-' . $ask );
			$said = 'ask';
			break;
		case 'photos':
			list( $kind, $id, $item ) = scout_social_parse_key( $key );
			$for                      = 'need' === $kind ? scout_social_key_label( $key ) : '';
			$for                      = '' !== $for ? 'For ' . preg_replace( '/^the photo ask for /', 'the post on ', $for ) : '';
			$sent                     = scout_social_send_files( $ids, $abt + array( 'for' => $for, 'ref' => '' !== $for ? $key : '' ), $viewer );
			if ( ! $sent ) {
				wp_send_json( array( 'ok' => false, 'error' => 'files' ) );
			}
			if ( '' !== $for ) {
				scout_social_need_answer( $id, $item, 'sent', $viewer );
			}
			scout_social_event( 'sent', 'sent ' . scout_social_count_files( $sent ) . ( '' !== $for ? ' ' . lcfirst( $for ) : '' ) . $about_people( $sent ), $abt['from'], $viewer, '' !== $for ? $key : '' );
			$said = 'sent';
			break;
		case 'nudge':
			$id = (int) ( $in['id'] ?? 0 );
			if ( scout_social_mine( $id ) && SCOUT_SOCIAL_ASK === get_post_type( $id ) && 'posted' !== get_post_meta( $id, '_ssa_status', true ) && time() - (int) get_post_meta( $id, '_ssa_nudged', true ) >= DAY_IN_SECONDS ) {
				update_post_meta( $id, '_ssa_nudged', time() );
				scout_social_event( 'nudge', 'asked how their request is going', (string) get_post_field( 'post_content', $id ), $viewer, 'ask-' . $id );
			}
			$said = 'nudge';
			break;
	}

	$payload         = scout_social_payload( $viewer );
	$payload['said'] = $said;
	wp_send_json( $payload );
}

/* ------------------------------------------------------------------ */
/* GET: the shell                                                      */
/* ------------------------------------------------------------------ */

/** The dashboard design tokens, read from the admin kit copy so there is one source. */
function scout_social_tokens_css(): string {
	$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/scout-admin.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own file.
	if ( ! preg_match( '/^\.sh \{(.*?)^\}/ms', $css, $m ) ) {
		return '';
	}
	preg_match_all( '/^\s*(--sh-[a-z0-9-]+:[^;]+;)/m', $m[1], $vars );
	return ':root{' . implode( '', $vars[1] ) . '}';
}

function scout_social_shell(): void {
	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	$ver = SCOUT_SOCIAL_VERSION;
	?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<meta name="format-detection" content="telephone=no">
<title>Social center</title>
<style><?php echo scout_social_tokens_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- custom properties from the plugin's own kit file. ?></style>
<link rel="preload" href="<?php echo esc_url( SCOUT_SOCIAL_URL . 'assets/fonts/hanken-grotesk-latin.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?php echo esc_url( SCOUT_SOCIAL_URL . 'assets/center.css?ver=' . $ver ); ?>">
<script src="<?php echo esc_url( SCOUT_SOCIAL_URL . 'assets/center.js?ver=' . $ver ); ?>" defer></script>
</head>
<body>
<div class="ez-app" id="ez-app">
	<nav class="ez-sb" id="ez-sb" aria-label="Social center" hidden></nav>
	<main class="ez" id="ez" aria-live="polite">
		<p class="ez-loading">Loading…</p>
		<noscript><p class="ez-loading">This page needs JavaScript. Please turn it on and reload.</p></noscript>
	</main>
</div>
</body>
</html>
	<?php
}
