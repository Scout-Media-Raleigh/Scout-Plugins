<?php
/**
 * Monthly reports: how the client's posts did, one per month. Scout imports them with the
 * posts and plans (the "report" list in posts.json), from the numbers each network reports.
 * The page shows the newest on Home and every month on its own screen. The last 12 months stay.
 *
 * @package Scout_Social
 */

defined( 'ABSPATH' ) || exit;

const SCOUT_SOCIAL_REPORTS     = 'scout_social_reports';
const SCOUT_SOCIAL_REPORT_KEEP = 12;
const SCOUT_SOCIAL_REPORT_TOP  = 5;

/**
 * The numbers a report can hold, in the order the page shows them: key => [short label,
 * the words after a number, one plain sentence on what it counts, the words after the number 1].
 */
function scout_social_report_numbers(): array {
	return array(
		'views'      => array( 'Times seen', 'times seen', 'How many times your posts and profile showed on someone’s screen. One person can count more than once.', 'time seen' ),
		'reach'      => array( 'People reached', 'people reached', 'How many different people saw your posts.', 'person reached' ),
		'engagement' => array( 'Likes, comments and shares', 'likes, comments and shares', 'Every like, comment, share and save on your posts.', 'like, comment or share' ),
		'actions'    => array( 'Actions on Google', 'actions on Google', 'People who called, asked for directions, visited your website or messaged you from your Google listing.', 'action on Google' ),
		'clicks'     => array( 'Link clicks', 'link clicks', 'Clicks on the links in your posts.', 'link click' ),
		'followers'  => array( 'New followers', 'new followers', 'Followers gained, minus anyone who stopped following.', 'new follower' ),
		'posts'      => array( 'Posts that went out', 'posts went out', 'Posts on every network this month.', 'post went out' ),
	);
}

/** Every stored report, newest month first: ym => report. */
function scout_social_reports(): array {
	$all = get_option( scout_social_opt( SCOUT_SOCIAL_REPORTS ), array() );
	$all = is_array( $all ) ? $all : array();
	krsort( $all );
	return $all;
}

/** Whole numbers only, for the keys a report knows. Followers can go down; nothing else can. */
function scout_social_report_clean_numbers( $in ): array {
	$out = array();
	if ( ! is_array( $in ) ) {
		return $out;
	}
	foreach ( array_keys( scout_social_report_numbers() ) as $k ) {
		if ( ! isset( $in[ $k ] ) || ! is_numeric( $in[ $k ] ) ) {
			continue;
		}
		$n = (int) round( (float) $in[ $k ] );
		if ( $n < 0 && 'followers' !== $k ) {
			continue;
		}
		$out[ $k ] = max( -100000000, min( 1000000000, $n ) );
	}
	return $out;
}

/**
 * Add or replace one month's report.
 *
 * @param array  $row   month (YYYY-MM), totals{}, before{}, networks[], top[], note.
 * @param string $files Folder holding pictures named in top (an unpacked zip), or ''.
 * @return array{result:string,error:string}
 */
function scout_social_report_upsert( array $row, string $files = '' ): array {
	$month = (string) ( $row['month'] ?? '' );
	if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ) {
		return array( 'result' => 'skipped', 'error' => sprintf( 'A report has the month "%s". Write it as 2026-11.', $month ) );
	}
	$totals = scout_social_report_clean_numbers( $row['totals'] ?? array() );
	if ( ! $totals ) {
		return array( 'result' => 'skipped', 'error' => sprintf( 'The %s report has no totals. Give at least one of: %s.', $month, implode( ', ', array_keys( scout_social_report_numbers() ) ) ) );
	}
	$nets     = scout_social_networks();
	$networks = array();
	foreach ( (array) ( $row['networks'] ?? array() ) as $n ) {
		$n   = is_array( $n ) ? $n : array();
		$key = sanitize_key( (string) ( $n['network'] ?? '' ) );
		$num = scout_social_report_clean_numbers( $n );
		if ( ! isset( $nets[ $key ] ) || ! $num ) {
			continue;
		}
		$networks[] = array( 'network' => $key, 'numbers' => $num, 'before' => scout_social_report_clean_numbers( $n['before'] ?? array() ) );
	}
	$top = array();
	foreach ( array_slice( (array) ( $row['top'] ?? array() ), 0, SCOUT_SOCIAL_REPORT_TOP ) as $t ) {
		$t    = is_array( $t ) ? $t : array();
		$key  = sanitize_key( (string) ( $t['network'] ?? '' ) );
		$date = (string) ( $t['date'] ?? '' );
		$link = esc_url_raw( (string) ( $t['link'] ?? '' ), array( 'https' ) );
		$top[] = array(
			'network' => isset( $nets[ $key ] ) ? $key : '',
			'date'    => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
			'words'   => trim( substr( sanitize_text_field( (string) ( $t['words'] ?? '' ) ), 0, 160 ) ),
			'numbers' => scout_social_report_clean_numbers( $t ),
			'link'    => $link,
			'src'     => (string) ( $t['img'] ?? '' ),
			'media'   => null,
		);
	}
	$report = array(
		'month'    => $month,
		'totals'   => $totals,
		'before'   => scout_social_report_clean_numbers( $row['before'] ?? array() ),
		'networks' => $networks,
		'top'      => $top,
		'note'     => trim( substr( sanitize_text_field( (string) ( $row['note'] ?? '' ) ), 0, 400 ) ),
	);

	$all  = scout_social_reports();
	$old  = $all[ $month ] ?? null;
	$hash = md5( wp_json_encode( $report ) );
	if ( $old && ( $old['hash'] ?? '' ) === $hash ) {
		return array( 'result' => 'same', 'error' => '' );
	}

	// Pictures for the top posts: keep the ones already copied in for the same source.
	$had = array();
	foreach ( (array) ( $old['top'] ?? array() ) as $o ) {
		if ( ! empty( $o['src'] ) && ! empty( $o['media'] ) ) {
			$had[ $o['src'] ] = $o['media'];
		}
	}
	$made = array();
	foreach ( $report['top'] as &$t ) {
		if ( '' === $t['src'] ) {
			continue;
		}
		if ( isset( $had[ $t['src'] ] ) ) {
			$t['media'] = $had[ $t['src'] ];
			unset( $had[ $t['src'] ] );
			continue;
		}
		if ( preg_match( '#^https?://#i', $t['src'] ) ) {
			$kept = scout_social_fetch_media( $t['src'] );
		} else {
			$local = '' !== $files ? $files . '/' . basename( $t['src'] ) : '';
			$kept  = '' !== $local ? scout_social_keep_media( $local ) : null;
		}
		if ( $kept && 'image' !== $kept['type'] ) {
			scout_social_drop_media( array( $kept ) );
			$kept = null;
		}
		// A top post without its picture still counts; the page shows its network instead.
		$t['media'] = $kept;
		if ( $kept ) {
			$made[] = $kept;
		}
	}
	unset( $t );
	scout_social_drop_media( array_values( $had ) );

	$report['hash'] = $hash;
	$all[ $month ]  = $report;
	krsort( $all );
	foreach ( array_slice( $all, SCOUT_SOCIAL_REPORT_KEEP, null, true ) as $gone => $r ) {
		scout_social_report_drop_pictures( $r );
		unset( $all[ $gone ] );
	}
	update_option( scout_social_opt( SCOUT_SOCIAL_REPORTS ), $all, false );
	return array( 'result' => $old ? 'updated' : 'added', 'error' => '' );
}

function scout_social_report_drop_pictures( array $r ): void {
	scout_social_drop_media( array_values( array_filter( array_column( (array) ( $r['top'] ?? array() ), 'media' ) ) ) );
}

function scout_social_report_delete( string $month ): bool {
	$all = scout_social_reports();
	if ( ! isset( $all[ $month ] ) ) {
		return false;
	}
	scout_social_report_drop_pictures( $all[ $month ] );
	unset( $all[ $month ] );
	update_option( scout_social_opt( SCOUT_SOCIAL_REPORTS ), $all, false );
	return true;
}

/** "November", or "November 2025" when it is not this year. */
function scout_social_report_month( string $ym ): string {
	$ts = (int) strtotime( $ym . '-01 12:00:00 UTC' );
	return gmdate( 'Y', $ts ) === wp_date( 'Y' ) ? gmdate( 'F', $ts ) : gmdate( 'F Y', $ts );
}

/** 12128 → "12,128". */
function scout_social_report_fmt( int $n ): string {
	return number_format_i18n( $n );
}

/**
 * The change from the month before, in words: "About 2.5 times as many as October", "Up 18% from October",
 * "Down 12% from October", "About the same as October". Empty when there is nothing fair to compare.
 *
 * @return array{text:string,dir:string}
 */
function scout_social_report_change( string $key, int $now, ?int $before, string $prev ): array {
	if ( null === $before || 'posts' === $key ) {
		return array( 'text' => '', 'dir' => '' );
	}
	if ( 'followers' === $key && ( $before <= 0 || $now < 0 ) ) {
		return array( 'text' => sprintf( '%1$s: %2$s', $prev, scout_social_report_fmt( $before ) ), 'dir' => '' );
	}
	if ( $before <= 0 ) {
		return array( 'text' => '', 'dir' => '' );
	}
	$ratio = $now / $before;
	if ( $ratio >= 2 ) {
		return array( 'text' => sprintf( 'About %1$s times as many as %2$s', rtrim( rtrim( number_format( $ratio, 1 ), '0' ), '.' ), $prev ), 'dir' => 'up' );
	}
	$pct = (int) round( ( $ratio - 1 ) * 100 );
	if ( abs( $pct ) < 3 ) {
		return array( 'text' => sprintf( 'About the same as %s', $prev ), 'dir' => 'same' );
	}
	return $pct > 0
		? array( 'text' => sprintf( 'Up %1$d%% from %2$s', $pct, $prev ), 'dir' => 'up' )
		: array( 'text' => sprintf( 'Down %1$d%% from %2$s', -$pct, $prev ), 'dir' => 'down' );
}

/** The numbers of one row as the page draws them, in the fixed order. */
function scout_social_report_row( array $numbers, array $before, string $prev ): array {
	$out = array();
	foreach ( scout_social_report_numbers() as $k => $l ) {
		if ( ! isset( $numbers[ $k ] ) ) {
			continue;
		}
		$c     = scout_social_report_change( $k, $numbers[ $k ], isset( $before[ $k ] ) ? (int) $before[ $k ] : null, $prev );
		$out[] = array(
			'key'    => $k,
			'label'  => $l[0],
			'after'  => 1 === abs( $numbers[ $k ] ) ? $l[3] : $l[1],
			'about'  => $l[2],
			'value'  => ( 'followers' === $k && $numbers[ $k ] > 0 ? '+' : '' ) . scout_social_report_fmt( $numbers[ $k ] ),
			'change' => $c['text'],
			'dir'    => $c['dir'],
		);
	}
	return $out;
}

/**
 * Every report as the page draws it, newest first. A change from the month before shows only
 * where the import gives "before": a network that joined partway through last month would make
 * any total look like a jump, so Scout's routine leaves those numbers out.
 */
function scout_social_report_list(): array {
	$all  = scout_social_reports();
	$nets = scout_social_networks();
	$dir  = scout_social_media_dir();
	$out  = array();
	foreach ( $all as $ym => $r ) {
		$prev_ym = gmdate( 'Y-m', (int) strtotime( $ym . '-01 12:00:00 UTC -1 month' ) );
		$prev    = gmdate( 'F', (int) strtotime( $prev_ym . '-01 12:00:00 UTC' ) );
		$networks = array();
		foreach ( (array) $r['networks'] as $n ) {
			$networks[] = array( 'name' => $nets[ $n['network'] ][0] ?? ucfirst( $n['network'] ), 'numbers' => scout_social_report_row( $n['numbers'], (array) $n['before'], $prev ) );
		}
		$top = array();
		foreach ( (array) $r['top'] as $t ) {
			$file  = ! empty( $t['media']['file'] ) ? basename( (string) $t['media']['file'] ) : '';
			$top[] = array(
				'net'     => '' !== $t['network'] ? ( $nets[ $t['network'] ][0] ?? '' ) : '',
				'day'     => '' !== $t['date'] ? scout_social_day_text( $t['date'] ) : '',
				'words'   => $t['words'],
				'img'     => '' !== $file ? $dir['url'] . '/' . rawurlencode( $file ) : '',
				'link'    => $t['link'],
				'numbers' => scout_social_report_row( $t['numbers'], array(), $prev ),
			);
		}
		$out[] = array(
			'ym'       => $ym,
			'month'    => scout_social_report_month( $ym ),
			'numbers'  => scout_social_report_row( $r['totals'], (array) $r['before'], $prev ),
			'networks' => $networks,
			'top'      => $top,
			'note'     => $r['note'],
		);
	}
	return $out;
}
