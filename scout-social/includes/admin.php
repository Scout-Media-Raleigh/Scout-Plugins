<?php
/**
 * Social review setup: the operator screen under Scout → Scout tools.
 *
 * Opens on what needs doing (Site Standard rule 39): change requests first, then reviewers and
 * their private links, campaign goal lines, and the import that loads posts by hand until the
 * sync arrives in step 2. The word "setup" in the label files it under Scout tools on every
 * site (rule 40), for Sean and Joy only.
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SCOUT_SOCIAL_ADMIN = 'scout-social-setup';

function scout_social_admin_parent(): string {
	if ( method_exists( 'Scout_Admin_UI', 'parent' ) ) {
		return Scout_Admin_UI::parent();
	}
	return 'options-general.php';
}

/**
 * The setup screen's address. Always admin.php?page=, which WordPress resolves under any parent.
 * The parent is unknown on admin-post.php (the menu is not built there), so it is never used here.
 */
function scout_social_admin_url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => SCOUT_SOCIAL_ADMIN ), $args ), admin_url( 'admin.php' ) );
}

add_action(
	'admin_menu',
	static function () {
		if ( ! Scout_Admin_UI::is_operator() ) {
			return;
		}
		add_submenu_page( scout_social_admin_parent(), 'Social review setup', 'Social review setup', 'manage_options', SCOUT_SOCIAL_ADMIN, 'scout_social_admin_render' );
	},
	30
);

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ) {
		if ( false !== strpos( $hook, SCOUT_SOCIAL_ADMIN ) ) {
			Scout_Admin_UI::enqueue( SCOUT_SOCIAL_URL . 'assets/scout-admin.css' );
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( SCOUT_SOCIAL_FILE ),
	static function ( array $links ): array {
		if ( Scout_Admin_UI::is_operator() ) {
			array_unshift( $links, '<a href="' . esc_url( scout_social_admin_url() ) . '">Setup</a>' );
		}
		return $links;
	}
);

/** A message for the next screen load (the new link is shown once, then forgotten). */
function scout_social_flash( ?array $set = null ): array {
	$key = 'scout_social_flash_' . get_current_user_id();
	if ( null !== $set ) {
		set_transient( $key, $set, 10 * MINUTE_IN_SECONDS );
		return $set;
	}
	$got = get_transient( $key );
	delete_transient( $key );
	return is_array( $got ) ? $got : array();
}

/* ------------------------------------------------------------------ */
/* Actions                                                             */
/* ------------------------------------------------------------------ */

add_action(
	'admin_post_scout_social_setup',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || ! Scout_Admin_UI::is_operator() ) {
			wp_die( esc_html__( 'Only Scout can change Social review.', 'scout-social' ), 403 );
		}
		check_admin_referer( 'scout_social_setup' );
		$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$rid   = isset( $_POST['rid'] ) ? sanitize_key( wp_unslash( $_POST['rid'] ) ) : '';
		$flash = array();

		if ( 'links_on' === $do || 'links_off' === $do ) {
			scout_social_save_settings( array( 'links_on' => 'links_on' === $do ) );
			$flash = array( 'ok' => 'links_on' === $do ? 'Reviewer links are on. Each reviewer can open the page from their own link.' : 'Reviewer links are off. Only Scout can open the page.' );
		} elseif ( 'add' === $do ) {
			$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
			$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			$made  = scout_social_add_reviewer( $name, $email );
			$flash = $made ? array( 'link' => $made['link'], 'for' => $name ) : array( 'err' => 'Add a name and a real email address.' );
		} elseif ( 'new_link' === $do ) {
			$link  = scout_social_new_link( $rid );
			$all   = scout_social_reviewers();
			$flash = $link ? array( 'link' => $link, 'for' => (string) ( $all[ $rid ]['name'] ?? '' ), 'replaced' => true ) : array( 'err' => 'That reviewer is gone.' );
		} elseif ( 'remove' === $do ) {
			scout_social_remove_reviewer( $rid );
			$flash = array( 'ok' => 'Reviewer removed. Their link stopped working.' );
		} elseif ( 'goals' === $do ) {
			$goals = isset( $_POST['goal'] ) && is_array( $_POST['goal'] ) ? wp_unslash( $_POST['goal'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cleaned below.
			$clean = array();
			foreach ( $goals as $name => $goal ) {
				$name = sanitize_text_field( (string) $name );
				$goal = trim( substr( sanitize_text_field( (string) $goal ), 0, 160 ) );
				if ( '' !== $name && '' !== $goal ) {
					$clean[ $name ] = $goal;
				}
			}
			scout_social_save_settings( array( 'campaigns' => $clean ) );
			$flash = array( 'ok' => 'Campaign goals saved.' );
		} elseif ( 'import' === $do ) {
			$flash = scout_social_import_upload();
		} elseif ( 'clear' === $do ) {
			if ( empty( $_POST['sure'] ) ) {
				$flash = array( 'err' => 'Tick the box to confirm, then try again. Nothing was removed.' );
			} else {
				$ids = get_posts( array( 'post_type' => SCOUT_SOCIAL_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
				foreach ( $ids as $id ) {
					scout_social_delete( (int) $id );
				}
				$flash = array( 'ok' => sprintf( 'Removed %d posts and their pictures.', count( $ids ) ) );
			}
		}
		scout_social_flash( $flash );
		wp_safe_redirect( scout_social_admin_url() );
		exit;
	}
);

/**
 * Load posts from an uploaded .json file, or a .zip holding posts.json and its pictures.
 * The file format is in the README.
 */
function scout_social_import_upload(): array {
	$file = $_FILES['posts'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked below, read as data, never served.
	if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return array( 'err' => 'Choose a .json or .zip file first.' );
	}
	$ext   = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
	$files = '';
	if ( 'zip' === $ext ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array( 'err' => 'This host cannot open .zip files. Upload the .json with picture links instead.' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $file['tmp_name'] ) ) {
			return array( 'err' => 'That .zip could not be opened.' );
		}
		$files = trailingslashit( get_temp_dir() ) . 'scout-social-' . bin2hex( random_bytes( 6 ) );
		wp_mkdir_p( $files );
		$json = '';
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			$base = basename( $name );
			if ( '' === $base || '/' === substr( $name, -1 ) || 0 === strpos( $base, '.' ) || false !== strpos( $name, '__MACOSX' ) ) {
				continue;
			}
			$lower = strtolower( $base );
			if ( 'posts.json' === $lower ) {
				$json = (string) $zip->getFromIndex( $i );
			} elseif ( preg_match( '/\.(jpe?g|png|webp|gif|mp4|mov|webm)$/', $lower ) ) {
				// Flattened by name, so nothing in the zip can write outside the temp folder.
				file_put_contents( $files . '/' . $base, (string) $zip->getFromIndex( $i ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		$zip->close();
		if ( '' === $json ) {
			scout_social_rmdir( $files );
			return array( 'err' => 'The .zip has no posts.json at its top level.' );
		}
	} elseif ( 'json' === $ext ) {
		$json = (string) file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded temp file.
	} else {
		return array( 'err' => 'Upload a .json or .zip file.' );
	}

	$data = json_decode( $json, true );
	if ( ! is_array( $data ) || empty( $data['posts'] ) || ! is_array( $data['posts'] ) ) {
		if ( '' !== $files ) {
			scout_social_rmdir( $files );
		}
		return array( 'err' => 'That file has no posts Social review can read. See the format in the plugin README.' );
	}
	$report = scout_social_import( $data, $files );
	if ( '' !== $files ) {
		scout_social_rmdir( $files );
	}
	return $report;
}

/** Import parsed data: campaigns (name, goal) and posts. Returns a message for the screen. */
function scout_social_import( array $data, string $files = '' ): array {
	$settings = scout_social_settings();
	foreach ( (array) ( $data['campaigns'] ?? array() ) as $c ) {
		$name = trim( sanitize_text_field( (string) ( $c['name'] ?? '' ) ) );
		$goal = trim( substr( sanitize_text_field( (string) ( $c['goal'] ?? '' ) ), 0, 160 ) );
		if ( '' !== $name && '' !== $goal ) {
			$settings['campaigns'][ $name ] = $goal;
		}
	}
	$count  = array( 'added' => 0, 'updated' => 0, 'same' => 0, 'skipped' => 0 );
	$errors = array();
	foreach ( $data['posts'] as $row ) {
		$r = scout_social_upsert( is_array( $row ) ? $row : array(), $files );
		++$count[ $r['result'] ];
		if ( '' !== $r['error'] ) {
			$errors[] = $r['error'];
		}
	}
	scout_social_save_settings( array( 'campaigns' => $settings['campaigns'], 'updated_at' => time() ) );
	$line = sprintf( 'Imported: %d new, %d changed, %d the same, %d skipped.', $count['added'], $count['updated'], $count['same'], $count['skipped'] );
	return $errors ? array( 'err' => $line, 'list' => array_slice( $errors, 0, 20 ) ) : array( 'ok' => $line );
}

function scout_social_rmdir( string $dir ): void {
	foreach ( (array) glob( $dir . '/*' ) as $f ) {
		wp_delete_file( (string) $f );
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own temp folder.
}

/* ------------------------------------------------------------------ */
/* The screen                                                          */
/* ------------------------------------------------------------------ */

function scout_social_form_open( string $do, bool $upload = false ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $upload ? ' enctype="multipart/form-data"' : '' ) . '>';
	wp_nonce_field( 'scout_social_setup' );
	echo '<input type="hidden" name="action" value="scout_social_setup"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
}

function scout_social_admin_render(): void {
	if ( ! current_user_can( 'manage_options' ) || ! Scout_Admin_UI::is_operator() ) {
		return;
	}
	$flash     = scout_social_flash();
	$settings  = scout_social_settings();
	$reviewers = scout_social_reviewers();
	$posts     = scout_social_window();
	$count     = scout_social_counts();

	Scout_Admin_UI::open( 'Social review setup', 'The private page where a client approves the social posts we made for them, or asks for changes.' );

	if ( ! empty( $flash['ok'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $flash['ok'] ) . '</p></div>';
	}
	if ( ! empty( $flash['err'] ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $flash['err'] ) . '</p>';
		if ( ! empty( $flash['list'] ) ) {
			echo '<ul>';
			foreach ( (array) $flash['list'] as $line ) {
				echo '<li>' . esc_html( (string) $line ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	// What needs doing, in words and a shape.
	if ( ! $posts ) {
		Scout_Admin_UI::status( 'warn', 'No posts on the page yet.', 'Import posts below to fill it.' );
	} elseif ( $count['changes'] + $count['skipped'] ) {
		$back = $count['changes'] + $count['skipped'];
		Scout_Admin_UI::status( 'warn', sprintf( '%d %s sent back.', $back, 1 === $back ? 'post was' : 'posts were' ), 'Read the notes below. Make new versions of the changes, and take the “Don’t post this” ones off the schedule.' );
	} elseif ( $count['waiting'] ) {
		Scout_Admin_UI::status( $count['late'] ? 'warn' : 'good', sprintf( '%d %s waiting on reviewers.', $count['waiting'], 1 === $count['waiting'] ? 'post is' : 'posts are' ), $count['late'] ? sprintf( '%d past the review-by date.', $count['late'] ) : 'None are late.' );
	} else {
		Scout_Admin_UI::status( 'good', 'Every post on the page is answered.' );
	}

	if ( ! empty( $flash['link'] ) ) {
		echo '<section class="sh-box"><h2 class="sh-title">' . esc_html( sprintf( 'Private link for %s', (string) $flash['for'] ) ) . '</h2>';
		echo '<p><input type="text" class="large-text code" id="ss-link" readonly value="' . esc_attr( (string) $flash['link'] ) . '" onfocus="this.select()"></p>';
		echo '<p><button type="button" class="button button-primary" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(\'ss-link\').value).then(function(){this.textContent=\'Copied\'}.bind(this))">Copy the link</button></p>';
		echo '<p class="description">Copy it now: it is shown this once. Lost it? Make a new one below.' . ( ! empty( $flash['replaced'] ) ? ' The old link stopped working.' : '' ) . ' Nothing is sent to anyone from here.</p></section>';
	}

	// Change requests first: they wait on us.
	$asked = array_filter( $posts, static fn( $p ) => in_array( get_post_meta( $p->ID, '_ss_state', true ), array( 'changes', 'skipped' ), true ) );
	if ( $asked ) {
		echo '<section class="sh-box"><h2 class="sh-title">Sent back</h2><ul>';
		foreach ( $asked as $p ) {
			$c    = scout_social_card_data( $p, wp_date( 'Y-m-d' ) );
			$what = 'skipped' === $c['state'] ? 'Don’t post this' : 'Changes';
			$note = $c['answer'] ? $c['answer']['who'] . ' on ' . $c['answer']['on'] . ( '' !== $c['answer']['note'] ? ': “' . $c['answer']['note'] . '”' : '.' ) : '';
			echo '<li><strong>' . esc_html( $what . '. ' . $c['network'] . ', ' . $c['when'] ) . '.</strong> ' . esc_html( $note ) . '</li>';
		}
		echo '</ul><p class="description">Changes: make the new version, then import it with the same id, and it goes back to the reviewer as updated. Don’t post this: take it off the schedule in Vista Social. It stays on the client’s page marked Not posting.</p></section>';
	}

	// Reviewers and the on switch.
	echo '<section class="sh-box"><h2 class="sh-title">Reviewers</h2>';
	if ( $settings['links_on'] ) {
		echo '<p class="sh-status is-good"><span class="sh-dot" aria-hidden="true"></span><strong>Reviewer links are on.</strong> <span>Each reviewer opens the page from their own link.</span></p>';
	} else {
		echo '<p class="sh-status is-off"><span class="sh-dot" aria-hidden="true"></span><strong>Reviewer links are off.</strong> <span>Only Scout can open the page. Turn links on when Joy says the work is ready to show.</span></p>';
	}
	if ( $reviewers ) {
		echo '<table class="widefat striped"><thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Last opened</th><th scope="col"><span class="screen-reader-text">Actions</span></th></tr></thead><tbody>';
		foreach ( $reviewers as $rid => $r ) {
			echo '<tr><td>' . esc_html( (string) $r['name'] ) . '</td><td>' . esc_html( (string) $r['email'] ) . '</td><td>' . esc_html( $r['seen'] ? wp_date( 'M j, g:i a', (int) $r['seen'] ) : 'Not yet' ) . '</td><td>';
			scout_social_form_open( 'new_link' );
			echo '<input type="hidden" name="rid" value="' . esc_attr( (string) $rid ) . '"><button type="submit" class="button">Make a new link</button></form> ';
			scout_social_form_open( 'remove' );
			echo '<input type="hidden" name="rid" value="' . esc_attr( (string) $rid ) . '"><button type="submit" class="button-link button-link-delete">Remove</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p>No reviewers yet. Add the person who approves posts for this brand.</p>';
	}
	scout_social_form_open( 'add' );
	echo '<p><label for="ss-name">Name</label><br><input type="text" id="ss-name" name="name" class="regular-text" autocomplete="off"></p>';
	echo '<p><label for="ss-email">Email</label><br><input type="email" id="ss-email" name="email" class="regular-text" autocomplete="off"></p>';
	echo '<p><button type="submit" class="button' . ( $reviewers ? '' : ' button-primary' ) . '">Add reviewer</button></p></form>';
	scout_social_form_open( $settings['links_on'] ? 'links_off' : 'links_on' );
	echo '<p><button type="submit" class="button">' . ( $settings['links_on'] ? 'Turn reviewer links off' : 'Turn reviewer links on' ) . '</button></p></form>';
	echo '</section>';

	// Campaign goal lines (Vista has no readable home for them yet; spec, 2026-12-03).
	$names = array();
	foreach ( $posts as $p ) {
		$n = (string) get_post_meta( $p->ID, '_ss_campaign', true );
		if ( '' !== $n ) {
			$names[ $n ] = true;
		}
	}
	if ( $names ) {
		echo '<section class="sh-box"><h2 class="sh-title">Campaign goals</h2><p class="description">One line under each campaign on the client’s page, such as “Fill the open December Saturdays.”</p>';
		scout_social_form_open( 'goals' );
		$i = 0;
		foreach ( array_keys( $names ) as $n ) {
			++$i;
			echo '<p><label for="ss-goal-' . (int) $i . '">' . esc_html( $n ) . '</label><br><input type="text" class="large-text" id="ss-goal-' . (int) $i . '" name="goal[' . esc_attr( $n ) . ']" value="' . esc_attr( (string) ( $settings['campaigns'][ $n ] ?? '' ) ) . '"></p>';
		}
		echo '<p><button type="submit" class="button">Save goals</button></p></form></section>';
	}

	// Import: open when the page is empty, folded once it has posts.
	if ( $posts ) {
		Scout_Admin_UI::fold_open( 'Import posts' );
	} else {
		echo '<section class="sh-box"><h2 class="sh-title">Import posts</h2>';
	}
	echo '<p>Upload <code>posts.json</code>, or a .zip with <code>posts.json</code> and its pictures. A post with an id already here is updated; if someone had answered it, it goes back to them marked “We updated this post.”</p>';
	scout_social_form_open( 'import', true );
	echo '<p><label for="ss-file">File (.json or .zip)</label><br><input type="file" id="ss-file" name="posts" accept=".json,.zip,application/json,application/zip"></p>';
	echo '<p><button type="submit" class="button' . ( $posts ? '' : ' button-primary' ) . '">Import</button></p></form>';
	echo '<p class="description">The format is in the Social review README. From step 2, Scout’s sync fills the page from Vista Social on its own.</p>';
	echo $posts ? '</details>' : '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.

	Scout_Admin_UI::fold_open( 'Remove every post' );
	echo '<p>Takes every post and picture off the page, answered or not. Use it to clear sample posts.</p>';
	scout_social_form_open( 'clear' );
	echo '<p><label><input type="checkbox" name="sure" value="1"> Yes, remove all ' . (int) count( get_posts( array( 'post_type' => SCOUT_SOCIAL_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) ) . ' posts</label></p>';
	echo '<p><button type="submit" class="button button-link-delete">Remove every post</button></p></form>';
	Scout_Admin_UI::fold_close();

	echo '<section class="sh-box"><h2 class="sh-title">Where this shows</h2><p><a href="' . esc_url( scout_social_page_url() ) . '" target="_blank" rel="noopener">' . esc_html( scout_social_page_url() ) . '</a>. Signed in as Scout, you see it as a preview. Reviewers open it from their private link, with no password. It is hidden from Google, has no site menu, and loads no tracking.</p></section>';

	Scout_Admin_UI::close();
}
