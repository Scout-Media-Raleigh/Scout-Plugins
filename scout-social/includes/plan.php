<?php
/**
 * The plan: one month of planned posts the client says yes to before we make them.
 *
 * A month is a private `scout_social_plan` with its goal, its planned posts and its state:
 * waiting (on the client), approved, changes, or planning (still in the works, shown but not
 * asked about). A planned post that needs a photo we don't have becomes a photo ask on the
 * client's page: "Can you send us a photo?" Plans are written in the client repo and loaded
 * with the import, the same way posts are. Saying yes to a plan says yes to the ideas; each
 * finished post still waits for its own yes.
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_PLAN = 'scout_social_plan';
/** Review-by for a plan that names none: this many days before its month starts. */
const SCOUT_SOCIAL_PLAN_LEAD = 20;

add_action(
	'init',
	static function () {
		register_post_type(
			SCOUT_SOCIAL_PLAN,
			array(
				'label'               => 'Social plans',
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
			)
		);
	}
);

/** The key a planned post is known by, so a photo answer survives a re-import. */
function scout_social_plan_item_key( string $date, string $what ): string {
	return substr( md5( $date . '|' . $what ), 0, 8 );
}

/** Find a month's plan. */
function scout_social_plan_find( string $month ): int {
	$ids = get_posts(
		array(
			'post_type'        => SCOUT_SOCIAL_PLAN,
			'post_status'      => 'any',
			'meta_key'         => '_ssp_month', // phpcs:ignore WordPress.DB.SlowDBQuery -- a dozen rows at most.
			'meta_value'       => $month, // phpcs:ignore WordPress.DB.SlowDBQuery
			'fields'           => 'ids',
			'numberposts'      => 1,
			'suppress_filters' => true,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Add or update one month's plan. A plan someone answered goes back to waiting when its goal,
 * posts or pictures change, marked as updated.
 *
 * @param array  $row   month (YYYY-MM), goal, status (ready | planning), review_by, note, posts[].
 * @param string $files Folder holding pictures named in posts (an unpacked zip), or ''.
 * @return array{id:int,result:string,error:string}
 */
function scout_social_plan_upsert( array $row, string $files = '' ): array {
	$month = (string) ( $row['month'] ?? '' );
	if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ) {
		return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'A plan has the month "%s". Write it as 2027-01.', $month ) );
	}
	$goal     = trim( substr( sanitize_text_field( (string) ( $row['goal'] ?? '' ) ), 0, 240 ) );
	$planning = 'planning' === sanitize_key( (string) ( $row['status'] ?? 'ready' ) );
	$note     = trim( substr( sanitize_text_field( (string) ( $row['note'] ?? '' ) ), 0, 240 ) );
	$by       = (string) ( $row['review_by'] ?? '' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $by ) ) {
		$by = gmdate( 'Y-m-d', (int) strtotime( $month . '-01 12:00:00 UTC' ) - SCOUT_SOCIAL_PLAN_LEAD * DAY_IN_SECONDS );
	}
	if ( '' === $goal && ! $planning ) {
		return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'The %s plan has no goal sentence.', $month ) );
	}

	$items = array();
	foreach ( (array) ( $row['posts'] ?? array() ) as $p ) {
		$p    = is_array( $p ) ? $p : array();
		$date = (string) ( $p['date'] ?? '' );
		$what = trim( substr( sanitize_text_field( (string) ( $p['what'] ?? '' ) ), 0, 160 ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || '' === $what ) {
			return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'The %s plan has a post without a date (2027-01-08) or a line saying what it is.', $month ) );
		}
		$net = sanitize_key( (string) ( $p['network'] ?? '' ) );
		$items[] = array(
			'key'     => scout_social_plan_item_key( $date, $what ),
			'date'    => $date,
			'what'    => $what,
			'network' => isset( scout_social_networks()[ $net ] ) ? $net : '',
			'src'     => (string) ( $p['photo'] ?? '' ),
			'need'    => trim( substr( sanitize_text_field( (string) ( $p['need'] ?? '' ) ), 0, 160 ) ),
		);
	}
	usort( $items, static fn( $a, $b ) => strcmp( $a['date'], $b['date'] ) );
	$hash = md5( wp_json_encode( array( $goal, $planning, $note, $items ) ) );

	$id   = scout_social_plan_find( $month );
	$prev = $id ? (string) get_post_meta( $id, '_ssp_hash', true ) : '';
	if ( $id && $prev === $hash ) {
		update_post_meta( $id, '_ssp_review_by', $by );
		return array( 'id' => $id, 'result' => 'same', 'error' => '' );
	}

	// Pictures: keep the ones already copied in for the same source, fetch or copy the rest.
	$old   = $id ? (array) get_post_meta( $id, '_ssp_items', true ) : array();
	$had   = array();
	foreach ( $old as $o ) {
		if ( ! empty( $o['src'] ) && ! empty( $o['media'] ) ) {
			$had[ $o['src'] ] = $o['media'];
		}
	}
	$made = array();
	foreach ( $items as &$it ) {
		$it['media'] = null;
		if ( '' === $it['src'] ) {
			continue;
		}
		if ( isset( $had[ $it['src'] ] ) ) {
			$it['media'] = $had[ $it['src'] ];
			unset( $had[ $it['src'] ] );
			continue;
		}
		if ( preg_match( '#^https?://#i', $it['src'] ) ) {
			$kept = scout_social_fetch_media( $it['src'] );
		} else {
			$local = '' !== $files ? $files . '/' . basename( $it['src'] ) : '';
			$kept  = '' !== $local ? scout_social_keep_media( $local ) : null;
		}
		if ( ! $kept || 'image' !== $kept['type'] ) {
			scout_social_drop_media( $made );
			if ( $kept ) {
				scout_social_drop_media( array( $kept ) );
			}
			return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'The %1$s plan: the picture "%2$s" could not be read. Use a JPG, PNG, WebP or GIF under 100 MB.', $month, $it['src'] ) );
		}
		$it['media'] = $kept;
		$made[]      = $kept;
	}
	unset( $it );

	$saved = scout_social_quiet(
		static function () use ( $id, $month ) {
			$args = array(
				'post_type'   => SCOUT_SOCIAL_PLAN,
				'post_status' => 'publish',
				'post_title'  => 'Plan, ' . $month,
			);
			if ( $id ) {
				$args['ID'] = $id;
				return wp_update_post( wp_slash( $args ), true );
			}
			return wp_insert_post( wp_slash( $args ), true );
		}
	);
	if ( is_wp_error( $saved ) || ! $saved ) {
		scout_social_drop_media( $made );
		return array( 'id' => 0, 'result' => 'skipped', 'error' => sprintf( 'The %s plan could not be saved.', $month ) );
	}
	scout_social_drop_media( array_values( $had ) );
	$saved = (int) $saved;
	foreach (
		array(
			'_ssp_month'     => $month,
			'_ssp_goal'      => $goal,
			'_ssp_note'      => $note,
			'_ssp_review_by' => $by,
			'_ssp_items'     => $items,
			'_ssp_hash'      => $hash,
		) as $k => $v
	) {
		update_post_meta( $saved, $k, $v );
	}
	if ( ! $id ) {
		update_post_meta( $saved, '_ssp_state', $planning ? 'planning' : 'waiting' );
		update_post_meta( $saved, '_ssp_answers', array() );
		update_post_meta( $saved, '_ssp_needs', array() );
		return array( 'id' => $saved, 'result' => 'added', 'error' => '' );
	}
	$state = (string) get_post_meta( $saved, '_ssp_state', true );
	if ( $planning ) {
		update_post_meta( $saved, '_ssp_state', 'planning' );
	} elseif ( 'waiting' !== $state ) {
		update_post_meta( $saved, '_ssp_state', 'waiting' );
		if ( 'planning' !== $state ) {
			scout_social_plan_line( $saved, array( 'what' => 'updated' ) );
		}
	}
	return array( 'id' => $saved, 'result' => 'updated', 'error' => '' );
}

function scout_social_plan_line( int $id, array $line ): void {
	$all   = (array) get_post_meta( $id, '_ssp_answers', true );
	$all[] = array_merge( array( 'at' => time() ), $line );
	update_post_meta( $id, '_ssp_answers', array_slice( $all, -20 ) );
}

/** Plans still on the page: every month from last month on, soonest first. */
function scout_social_plans(): array {
	$from = wp_date( 'Y-m', (int) strtotime( wp_date( 'Y-m-01' ) . ' -1 month' ) );
	$all  = get_posts(
		array(
			'post_type'        => SCOUT_SOCIAL_PLAN,
			'post_status'      => 'publish',
			'numberposts'      => 24,
			'meta_key'         => '_ssp_month', // phpcs:ignore WordPress.DB.SlowDBQuery -- a dozen rows at most.
			'orderby'          => 'meta_value',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	return array_values( array_filter( $all, static fn( $p ) => (string) get_post_meta( $p->ID, '_ssp_month', true ) >= $from ) );
}

/** "January", with the year added for a month more than a year off. */
function scout_social_month_name( string $month ): string {
	$ts = (int) strtotime( $month . '-01 12:00:00 UTC' );
	return gmdate( 'Y', $ts ) === wp_date( 'Y' ) || gmdate( 'n', $ts ) <= wp_date( 'n' ) ? gmdate( 'F', $ts ) : gmdate( 'F Y', $ts );
}

/** "Friday, January 8", with a no-break space so the day number never sits alone. */
function scout_social_day_text( string $ymd ): string {
	return gmdate( 'l, F', (int) strtotime( $ymd . ' 12:00:00 UTC' ) ) . "\u{00a0}" . gmdate( 'j', (int) strtotime( $ymd . ' 12:00:00 UTC' ) );
}

/** One plan as the client's page draws it. */
function scout_social_plan_data( WP_Post $p ): array {
	$id    = $p->ID;
	$month = (string) get_post_meta( $id, '_ssp_month', true );
	$items = (array) get_post_meta( $id, '_ssp_items', true );
	$dir   = scout_social_media_dir();
	$needs = (array) get_post_meta( $id, '_ssp_needs', true );
	$rows  = array();
	foreach ( $items as $it ) {
		$file   = ! empty( $it['media']['file'] ) ? basename( (string) $it['media']['file'] ) : '';
		$answer = $needs[ $it['key'] ]['what'] ?? '';
		$rows[] = array(
			'key'  => (string) $it['key'],
			'when' => scout_social_day_text( (string) $it['date'] ),
			'date' => (string) $it['date'],
			'what' => (string) $it['what'],
			'net'  => '' !== (string) ( $it['network'] ?? '' ) ? ( scout_social_networks()[ $it['network'] ][0] ?? '' ) : '',
			'img'  => '' !== $file ? $dir['url'] . '/' . rawurlencode( $file ) : '',
			'card' => '' !== $file ? '' : ( '' !== (string) $it['need'] ? ( array( 'sent' => 'Photo on its way', 'none' => 'We’ll pick a photo' )[ $answer ] ?? 'Photo needed' ) : 'Words only' ),
			'need' => (string) $it['need'],
			'got'  => $answer,
		);
	}
	$answers = (array) get_post_meta( $id, '_ssp_answers', true );
	$last    = $answers ? (array) end( $answers ) : array();
	$state   = (string) get_post_meta( $id, '_ssp_state', true );
	return array(
		'id'      => $id,
		'month'   => scout_social_month_name( $month ),
		'ym'      => $month,
		'goal'    => (string) get_post_meta( $id, '_ssp_goal', true ),
		'note'    => (string) get_post_meta( $id, '_ssp_note', true ),
		'by'      => (string) get_post_meta( $id, '_ssp_review_by', true ),
		'state'   => $state,
		'items'   => $rows,
		'updated' => 'waiting' === $state && 'updated' === ( $last['what'] ?? '' ),
		'last'    => $last,
	);
}

/**
 * Answer a plan: approved (looks good) or changes (with a note).
 *
 * @param array $who name, email, rid, via.
 */
function scout_social_plan_answer( int $id, string $what, string $note, array $who ): bool {
	if ( SCOUT_SOCIAL_PLAN !== get_post_type( $id ) || ! scout_social_mine( $id ) || 'waiting' !== get_post_meta( $id, '_ssp_state', true ) ) {
		return false;
	}
	if ( ! in_array( $what, array( 'approved', 'changes' ), true ) ) {
		return false;
	}
	$note = trim( substr( sanitize_textarea_field( $note ), 0, 2000 ) );
	if ( 'changes' === $what && '' === $note ) {
		return false;
	}
	update_post_meta( $id, '_ssp_state', $what );
	scout_social_plan_line(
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
	return true;
}

/**
 * Answer a photo ask: sent (photos came with it) or none ("I don't have one").
 *
 * @param array $who name, email, rid, via.
 */
function scout_social_need_answer( int $id, string $key, string $what, array $who ): bool {
	if ( SCOUT_SOCIAL_PLAN !== get_post_type( $id ) || ! scout_social_mine( $id ) || ! in_array( $what, array( 'sent', 'none' ), true ) ) {
		return false;
	}
	$found = false;
	foreach ( (array) get_post_meta( $id, '_ssp_items', true ) as $it ) {
		if ( (string) $it['key'] === $key && '' !== (string) $it['need'] && empty( $it['media'] ) ) {
			$found = true;
		}
	}
	$needs = (array) get_post_meta( $id, '_ssp_needs', true );
	if ( ! $found || ( isset( $needs[ $key ] ) && 'sent' !== $what ) ) {
		return false;
	}
	$needs[ $key ] = array(
		'what'  => $what,
		'at'    => time(),
		'who'   => (string) ( $who['name'] ?? '' ),
		'email' => (string) ( $who['email'] ?? '' ),
		'rid'   => (string) ( $who['rid'] ?? '' ),
	);
	update_post_meta( $id, '_ssp_needs', $needs );
	return true;
}

/**
 * Take back a plan answer, or an "I don't have one", within the hour.
 *
 * @param string $key   '' for the plan itself, or a planned post's key for its photo ask.
 * @param array  $who   name, rid, via.
 */
function scout_social_plan_undo( int $id, string $key, array $who ): bool {
	if ( SCOUT_SOCIAL_PLAN !== get_post_type( $id ) || ! scout_social_mine( $id ) ) {
		return false;
	}
	$rid = (string) ( $who['rid'] ?? '' );
	if ( '' !== $key ) {
		$needs = (array) get_post_meta( $id, '_ssp_needs', true );
		$n     = $needs[ $key ] ?? null;
		if ( ! $n || 'none' !== $n['what'] || $n['rid'] !== $rid || time() - (int) $n['at'] > HOUR_IN_SECONDS ) {
			return false;
		}
		unset( $needs[ $key ] );
		update_post_meta( $id, '_ssp_needs', $needs );
		return true;
	}
	$state   = (string) get_post_meta( $id, '_ssp_state', true );
	$answers = (array) get_post_meta( $id, '_ssp_answers', true );
	$last    = $answers ? (array) end( $answers ) : array();
	if ( ! in_array( $state, array( 'approved', 'changes' ), true ) || ( $last['what'] ?? '' ) !== $state || ( $last['rid'] ?? '' ) !== $rid || time() - (int) ( $last['at'] ?? 0 ) > HOUR_IN_SECONDS ) {
		return false;
	}
	update_post_meta( $id, '_ssp_state', 'waiting' );
	scout_social_plan_line( $id, array( 'what' => 'undone', 'who' => (string) ( $who['name'] ?? '' ), 'rid' => $rid ) );
	return true;
}

/** Remove one plan and its pictures. */
function scout_social_plan_delete( int $id ): void {
	$media = array();
	foreach ( (array) get_post_meta( $id, '_ssp_items', true ) as $it ) {
		if ( ! empty( $it['media'] ) ) {
			$media[] = $it['media'];
		}
	}
	scout_social_drop_media( $media );
	scout_social_quiet( static fn() => wp_delete_post( $id, true ) );
}

/** Daily: a month's plan leaves 30 days after the month ends. */
add_action(
	'scout_social_daily',
	static function () {
		$cut = wp_date( 'Y-m', time() - SCOUT_SOCIAL_BACK * DAY_IN_SECONDS );
		foreach ( get_posts( array( 'post_type' => SCOUT_SOCIAL_PLAN, 'post_status' => 'any', 'numberposts' => 100, 'fields' => 'ids', 'suppress_filters' => true ) ) as $id ) {
			if ( (string) get_post_meta( (int) $id, '_ssp_month', true ) < $cut ) {
				scout_social_plan_delete( (int) $id );
			}
		}
	}
);
