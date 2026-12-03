<?php
/**
 * The review page at /social-review/.
 *
 * GET returns the same small shell to everyone (no posts, no names), so a host's page cache
 * can never hand one person's page to another. The shell's script POSTs to the same address
 * with the X-Scout-Social header; the reply carries the posts only after the link or cookie
 * checks out. Answers are POSTs too. The page loads no theme, no tracking and no fonts.
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_SLUG   = 'social-review';
const SCOUT_SOCIAL_VAR    = 'scout_social';
const SCOUT_SOCIAL_ROUTES = 'scout_social_routes';

function scout_social_page_url(): string {
	return home_url( '/' . SCOUT_SOCIAL_SLUG . '/' );
}

function scout_social_page_path(): string {
	return (string) wp_parse_url( scout_social_page_url(), PHP_URL_PATH );
}

function scout_social_rules(): void {
	add_rewrite_rule( '^' . SCOUT_SOCIAL_SLUG . '/?$', 'index.php?' . SCOUT_SOCIAL_VAR . '=page', 'top' );
}

add_action(
	'init',
	static function () {
		scout_social_rules();
		if ( get_option( SCOUT_SOCIAL_ROUTES ) !== SCOUT_SOCIAL_VERSION ) {
			flush_rewrite_rules( false );
			update_option( SCOUT_SOCIAL_ROUTES, SCOUT_SOCIAL_VERSION, false );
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
		if ( 'page' !== get_query_var( SCOUT_SOCIAL_VAR ) ) {
			return;
		}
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

/** The business name and logo for the top of the page. */
function scout_social_brand(): array {
	$name = '';
	if ( function_exists( 'scout_core_business' ) ) {
		$biz  = (array) scout_core_business();
		$name = (string) ( $biz['name'] ?? '' );
	}
	$name = '' !== $name ? $name : (string) get_bloginfo( 'name' );
	$logo = '';
	if ( function_exists( 'scout_design' ) ) {
		$logo = (string) ( scout_design()['logo_url'] ?? '' );
	}
	if ( '' === $logo && get_theme_mod( 'custom_logo' ) ) {
		$logo = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' );
	}
	if ( '' === $logo ) {
		$logo = (string) get_site_icon_url( 96 );
	}
	return array( 'name' => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ), 'logo' => $logo );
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

/** Everything the page needs for one viewer. */
function scout_social_payload( array $viewer ): array {
	$settings = scout_social_settings();
	$today    = wp_date( 'Y-m-d' );
	$posts    = array_map( static fn( $p ) => scout_social_card_data( $p, $today ), scout_social_window() );

	$waiting = array_values( array_filter( $posts, static fn( $c ) => 'waiting' === $c['state'] ) );
	usort( $waiting, static fn( $a, $b ) => strcmp( $a['by'], $b['by'] ) );
	$n = count( $waiting );
	$late = count( array_filter( $waiting, static fn( $c ) => $c['late'] ) );
	if ( $n && $late ) {
		// A date in the past reads as a scold, so the line asks for the soonest look instead.
		if ( 1 === $n ) {
			$lead = '1 post is waiting on you. It is past its review-by date, so please look at it soon.';
		} elseif ( 1 === $late ) {
			$lead = sprintf( '%d posts are waiting on you. One is past its review-by date, so please look at that one first.', $n );
		} else {
			$lead = sprintf( '%1$d posts are waiting on you. %2$d are past their review-by date, so please look at those first.', $n, $late );
		}
	} elseif ( $n ) {
		$lead = sprintf(
			'%1$d %2$s waiting on you. Please look %3$s over by %4$s.',
			$n,
			1 === $n ? 'post is' : 'posts are',
			1 === $n ? 'it' : 'them',
			$waiting[0]['by_text']
		);
	} else {
		$lead = 'You’re all caught up. New posts show up here when they’re ready.';
	}

	$camps = array();
	foreach ( $posts as $c ) {
		$name = '' !== $c['campaign'] ? $c['campaign'] : 'Everyday posts';
		if ( ! isset( $camps[ $name ] ) ) {
			$camps[ $name ] = array(
				'name'  => $name,
				'goal'  => '' !== $c['campaign'] ? (string) ( $settings['campaigns'][ $c['campaign'] ] ?? '' ) : 'Posts that are not part of a campaign.',
				'first' => $c['short'],
				'last'  => $c['short'],
				'key'   => $c['campaign'],
				'ids'   => array(),
			);
		}
		$camps[ $name ]['last']  = $c['short'];
		$camps[ $name ]['ids'][] = $c['id'];
	}
	// Everyday posts go last, so the campaigns lead.
	uksort( $camps, static fn( $a, $b ) => ( 'Everyday posts' === $a ) <=> ( 'Everyday posts' === $b ) );

	$months = array( wp_date( 'Y-m' ) );
	foreach ( $posts as $c ) {
		$months[] = substr( $c['day'], 0, 7 );
	}
	$months = array_values( array_unique( $months ) );
	sort( $months );

	return array(
		'ok'        => true,
		'brand'     => scout_social_brand(),
		'me'        => $viewer['name'],
		'preview'   => 'preview' === $viewer['via'],
		'linksOn'   => $settings['links_on'],
		'lead'      => $lead,
		'firstBy'   => $n ? $waiting[0]['by_text'] : '',
		'updated'   => $settings['updated_at'] ? 'Last updated ' . scout_social_when_text( $settings['updated_at'] ) : '',
		'today'     => $today,
		'months'    => $months,
		'posts'     => $posts,
		'campaigns' => array_values( $camps ),
	);
}

/* ------------------------------------------------------------------ */
/* POST: load and answer                                               */
/* ------------------------------------------------------------------ */

function scout_social_api(): void {
	// A custom header no other site can send without our say-so: the page's own script only.
	if ( '1' !== ( $_SERVER['HTTP_X_SCOUT_SOCIAL'] ?? '' ) ) {
		wp_send_json( array( 'ok' => false, 'error' => 'bad_request' ), 400 );
	}
	$in = json_decode( (string) file_get_contents( 'php://input' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the request body.
	$in = is_array( $in ) ? $in : array();
	$do = sanitize_key( (string) ( $in['do'] ?? 'load' ) );
	$k  = 'load' === $do ? strtolower( (string) ( $in['k'] ?? '' ) ) : '';

	$viewer = scout_social_viewer( $k );
	if ( ! $viewer ) {
		wp_send_json( array( 'ok' => false, 'expired' => true ) );
	}

	$said = '';
	$answers = array( 'approve' => 'approved', 'changes' => 'changes', 'skip' => 'skipped' );
	if ( isset( $answers[ $do ] ) ) {
		$id   = (int) ( $in['id'] ?? 0 );
		$note = (string) ( $in['note'] ?? '' );
		if ( 'changes' === $do && '' === trim( $note ) ) {
			wp_send_json( array( 'ok' => false, 'error' => 'note' ) );
		}
		$done = scout_social_answer( $id, $answers[ $do ], $note, $viewer );
		$said = $done ? $answers[ $do ] : 'stale';
	} elseif ( 'approve_all' === $do ) {
		$camp = sanitize_text_field( (string) ( $in['campaign'] ?? '' ) );
		$ids  = array_map( 'intval', (array) ( $in['ids'] ?? array() ) );
		$n    = 0;
		foreach ( scout_social_window() as $p ) {
			// Only the posts the reviewer saw on the screen, still waiting, in this campaign.
			if ( in_array( $p->ID, $ids, true ) && (string) get_post_meta( $p->ID, '_ss_campaign', true ) === $camp ) {
				$n += scout_social_answer( $p->ID, 'approved', '', $viewer ) ? 1 : 0;
			}
		}
		$said = 'all:' . $n;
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
<title>Social posts for your review</title>
<style><?php echo scout_social_tokens_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- custom properties from the plugin's own kit file. ?></style>
<link rel="stylesheet" href="<?php echo esc_url( SCOUT_SOCIAL_URL . 'assets/review.css?ver=' . $ver ); ?>">
<script src="<?php echo esc_url( SCOUT_SOCIAL_URL . 'assets/review.js?ver=' . $ver ); ?>" defer></script>
</head>
<body>
<main class="sr" id="sr" aria-live="polite">
	<p class="sr-loading">Loading your posts…</p>
	<noscript><p class="sr-loading">This page needs JavaScript to show your posts. Please turn it on and reload.</p></noscript>
</main>
</body>
</html>
	<?php
}
