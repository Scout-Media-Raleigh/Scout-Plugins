<?php
/**
 * Social center setup: the operator screen under Scout → Scout tools.
 *
 * The first screen lists the clients, with what each sent us, and adds new ones. Each client's
 * screen opens on what needs doing (Site Standard rule 39): what they sent us first (answers,
 * requests, photos), then their requests to update, the photos they sent, their people and
 * sign-in, and the import that loads posts, month plans and reports by hand until the sync
 * arrives. The word "setup" in the label files it under Scout tools on every site (rule 40),
 * for Sean and Joy only.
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
		add_submenu_page( scout_social_admin_parent(), 'Social center setup', 'Social center setup', 'manage_options', SCOUT_SOCIAL_ADMIN, 'scout_social_admin_render' );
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
			wp_die( esc_html__( 'Only Scout can change the Social center.', 'scout-social' ), 403 );
		}
		check_admin_referer( 'scout_social_setup' );
		$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$rid   = isset( $_POST['rid'] ) ? sanitize_key( wp_unslash( $_POST['rid'] ) ) : '';
		$slug  = scout_social_client( isset( $_POST['client'] ) ? sanitize_key( wp_unslash( $_POST['client'] ) ) : '' );
		$flash = array();
		$back  = $slug;

		if ( 'client_add' === $do ) {
			$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
			$want  = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
			$made  = scout_social_client_add( $name, $want );
			$back  = $made['slug'];
			$flash = '' !== $made['err'] ? array( 'err' => $made['err'] ) : array( 'ok' => sprintf( '%1$s is added, at %2$s. Sign-in is off until you turn it on.', $name, scout_social_page_url( $made['slug'] ) ) );
		} elseif ( 'help_phone' === $do ) {
			$phone = isset( $_POST['phone'] ) ? trim( substr( sanitize_text_field( wp_unslash( $_POST['phone'] ) ), 0, 40 ) ) : '';
			scout_social_save_settings( array( 'help_phone' => $phone ) );
			$flash = array( 'ok' => '' !== $phone ? 'Help number saved.' : 'Help number cleared. The page now says to call whoever sent the link.' );
		} elseif ( '' === $slug ) {
			$flash = array( 'err' => 'That client is gone.' );
		} elseif ( 'links_on' === $do || 'links_off' === $do ) {
			scout_social_save_settings( array( 'links_on' => 'links_on' === $do ) );
			$flash = array( 'ok' => 'links_on' === $do ? 'Sign-in is on. Each person on the list can sign in with the link and a code we email them.' : 'Sign-in is off. Only Scout can open the page.' );
		} elseif ( 'add' === $do ) {
			$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
			$email = isset( $_POST['email'] ) ? strtolower( sanitize_email( wp_unslash( $_POST['email'] ) ) ) : '';
			$err   = scout_social_add_person( $name, $email );
			$flash = '' !== $err ? array( 'err' => $err ) : array( 'ok' => sprintf( '%s is on the list. They sign in with the link and a code sent to %s.', $name, $email ) );
		} elseif ( 'signout' === $do ) {
			scout_social_sign_out_person( $rid );
			$flash = array( 'ok' => 'Signed out on every phone and computer. Their next visit asks for a new code.' );
		} elseif ( 'remove' === $do ) {
			scout_social_remove_person( $rid );
			$flash = array( 'ok' => 'Removed. They can no longer sign in, and their answers stay in the log.' );
		} elseif ( 'details' === $do ) {
			$name = isset( $_POST['name'] ) ? trim( substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 80 ) ) : '';
			$set  = '' !== $name ? array( 'name' => $name ) : array();
			if ( ! empty( $_POST['logo_off'] ) ) {
				$set['logo'] = 0;
			} elseif ( ! empty( $_FILES['logo']['tmp_name'] ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$logo = media_handle_upload( 'logo', 0, array(), array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'svg' => 'image/svg+xml' ) ) );
				if ( is_wp_error( $logo ) ) {
					$flash = array( 'err' => 'That logo did not upload: ' . $logo->get_error_message() );
				} else {
					$set['logo'] = (int) $logo;
				}
			}
			scout_social_client_save( $slug, $set );
			$flash = $flash ? $flash : array( 'ok' => 'Saved.' );
		} elseif ( 'client_remove' === $do ) {
			if ( empty( $_POST['sure'] ) ) {
				$flash = array( 'err' => 'Tick the box to confirm, then try again. Nothing was removed.' );
			} else {
				$name = (string) ( scout_social_client_row()['name'] ?? $slug );
				scout_social_client_remove( $slug );
				$back  = '';
				$flash = array( 'ok' => sprintf( '%s and everything on their page are removed.', $name ) );
			}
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
		} elseif ( 'done' === $do ) {
			$eid = isset( $_POST['eid'] ) ? sanitize_key( wp_unslash( $_POST['eid'] ) ) : '';
			scout_social_event_done( '' !== $eid ? $eid : 'none' );
		} elseif ( 'all_done' === $do ) {
			scout_social_event_done( 'all' );
			$flash = array( 'ok' => 'Everything new is marked done. It left To do.' );
		} elseif ( 'ask_status' === $do ) {
			$aid    = isset( $_POST['aid'] ) ? (int) $_POST['aid'] : 0;
			$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			$word   = isset( $_POST['word'] ) ? trim( substr( sanitize_text_field( wp_unslash( $_POST['word'] ) ), 0, 200 ) ) : '';
			if ( scout_social_mine( $aid ) && SCOUT_SOCIAL_ASK === get_post_type( $aid ) && isset( scout_social_ask_states()[ $status ] ) ) {
				update_post_meta( $aid, '_ssa_status', $status );
				update_post_meta( $aid, '_ssa_word', $word );
				$flash = array( 'ok' => 'Request updated. The client sees: ' . scout_social_ask_states()[ $status ][1] . ( '' !== $word ? ' ' . $word : '' ) );
			}
		} elseif ( 'file_remove' === $do ) {
			$fid = isset( $_POST['fid'] ) ? (int) $_POST['fid'] : 0;
			if ( scout_social_mine( $fid ) && SCOUT_SOCIAL_UPLOAD === get_post_type( $fid ) ) {
				scout_social_file_delete( $fid );
				$flash = array( 'ok' => 'File removed from the site.' );
			}
		} elseif ( 'report_remove' === $do ) {
			$ym    = isset( $_POST['ym'] ) ? sanitize_text_field( wp_unslash( $_POST['ym'] ) ) : '';
			$flash = scout_social_report_delete( $ym ) ? array( 'ok' => sprintf( 'The %s report is off the page.', scout_social_report_month( $ym ) ) ) : array( 'err' => 'That report is already gone.' );
		} elseif ( 'clear' === $do ) {
			if ( empty( $_POST['sure'] ) ) {
				$flash = array( 'err' => 'Tick the box to confirm, then try again. Nothing was removed.' );
			} else {
				$ids = get_posts( array( 'post_type' => SCOUT_SOCIAL_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
				foreach ( $ids as $id ) {
					scout_social_delete( (int) $id );
				}
				$plans = get_posts( array( 'post_type' => SCOUT_SOCIAL_PLAN, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
				foreach ( $plans as $id ) {
					scout_social_plan_delete( (int) $id );
				}
				$flash = array( 'ok' => sprintf( 'Removed %1$d posts and %2$d plans, with their pictures.', count( $ids ), count( $plans ) ) );
			}
		}
		scout_social_flash( $flash );
		wp_safe_redirect( scout_social_admin_url( '' !== $back ? array( 'client' => $back ) : array() ) );
		exit;
	}
);

/** A photo or video the client sent, for operators only: streamed, so its address is never shown. */
add_action(
	'admin_post_scout_social_file',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || ! Scout_Admin_UI::is_operator() ) {
			wp_die( esc_html__( 'Only Scout can open these files.', 'scout-social' ), 403 );
		}
		$fid = isset( $_GET['fid'] ) ? (int) $_GET['fid'] : 0;
		check_admin_referer( 'scout_social_file_' . $fid );
		$file = basename( (string) get_post_meta( $fid, '_ssf_file', true ) );
		$path = scout_social_inbox_dir()['dir'] . '/' . $file;
		if ( SCOUT_SOCIAL_UPLOAD !== get_post_type( $fid ) || '' === $file || ! is_file( $path ) ) {
			wp_die( esc_html__( 'That file is gone. Files leave the site 90 days after they arrive.', 'scout-social' ), 404 );
		}
		$name = (string) get_post_meta( $fid, '_ssf_name', true );
		$ext  = pathinfo( $file, PATHINFO_EXTENSION );
		$name = '' !== $name ? $name : 'from-client.' . $ext;
		$type = array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm' )[ $ext ] ?? 'application/octet-stream';
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: ' . ( empty( $_GET['view'] ) ? 'attachment' : 'inline' ) . '; filename="' . str_replace( '"', '', $name ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
);

function scout_social_file_url( int $fid, bool $view = false ): string {
	return wp_nonce_url( add_query_arg( array( 'action' => 'scout_social_file', 'fid' => $fid, 'view' => $view ? 1 : 0 ), admin_url( 'admin-post.php' ) ), 'scout_social_file_' . $fid );
}

/**
 * Load posts and month plans from an uploaded .json file, or a .zip holding posts.json and its
 * pictures. The file format is in the README.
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
	if ( ! is_array( $data ) || ( empty( $data['posts'] ) && empty( $data['plan'] ) ) || ! is_array( $data['posts'] ?? array() ) || ! is_array( $data['plan'] ?? array() ) ) {
		if ( '' !== $files ) {
			scout_social_rmdir( $files );
		}
		return array( 'err' => 'That file has no posts or plans the Social center can read. See the format in the plugin README.' );
	}
	$report = scout_social_import( $data, $files );
	if ( '' !== $files ) {
		scout_social_rmdir( $files );
	}
	return $report;
}

/** Import parsed data: campaigns (name, goal), posts, plan months and monthly reports. Returns a message for the screen. */
function scout_social_import( array $data, string $files = '' ): array {
	$settings = scout_social_settings();
	foreach ( (array) ( $data['campaigns'] ?? array() ) as $c ) {
		$name = trim( sanitize_text_field( (string) ( $c['name'] ?? '' ) ) );
		$goal = trim( substr( sanitize_text_field( (string) ( $c['goal'] ?? '' ) ), 0, 160 ) );
		if ( '' !== $name && '' !== $goal ) {
			$settings['campaigns'][ $name ] = $goal;
		}
	}
	$count   = array( 'added' => 0, 'updated' => 0, 'same' => 0, 'skipped' => 0 );
	$plans   = array( 'added' => 0, 'updated' => 0, 'same' => 0, 'skipped' => 0 );
	$reports = array( 'added' => 0, 'updated' => 0, 'same' => 0, 'skipped' => 0 );
	$errors = array();
	foreach ( (array) ( $data['posts'] ?? array() ) as $row ) {
		$r = scout_social_upsert( is_array( $row ) ? $row : array(), $files );
		++$count[ $r['result'] ];
		if ( '' !== $r['error'] ) {
			$errors[] = $r['error'];
		}
	}
	foreach ( (array) ( $data['plan'] ?? array() ) as $row ) {
		$r = scout_social_plan_upsert( is_array( $row ) ? $row : array(), $files );
		++$plans[ $r['result'] ];
		if ( '' !== $r['error'] ) {
			$errors[] = $r['error'];
		}
	}
	foreach ( (array) ( $data['report'] ?? array() ) as $row ) {
		$r = scout_social_report_upsert( is_array( $row ) ? $row : array(), $files );
		++$reports[ $r['result'] ];
		if ( '' !== $r['error'] ) {
			$errors[] = $r['error'];
		}
	}
	scout_social_save_settings( array( 'campaigns' => $settings['campaigns'], 'updated_at' => time() ) );
	$line = sprintf( 'Posts: %d new, %d changed, %d the same, %d skipped.', $count['added'], $count['updated'], $count['same'], $count['skipped'] );
	if ( array_sum( $plans ) ) {
		$line .= sprintf( ' Plans: %d new, %d changed, %d the same, %d skipped.', $plans['added'], $plans['updated'], $plans['same'], $plans['skipped'] );
	}
	if ( array_sum( $reports ) ) {
		$line .= sprintf( ' Reports: %d new, %d changed, %d the same, %d skipped.', $reports['added'], $reports['updated'], $reports['same'], $reports['skipped'] );
	}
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
	echo '<input type="hidden" name="client" value="' . esc_attr( scout_social_client() ) . '">';
}

/** A read-only box with a Copy button. */
function scout_social_copy_box( string $id, string $value, string $button ): void {
	echo '<p><input type="text" class="large-text code" id="' . esc_attr( $id ) . '" readonly value="' . esc_attr( $value ) . '" onfocus="this.select()"></p>';
	echo '<p><button type="button" class="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(\'' . esc_attr( $id ) . '\').value).then(function(){this.textContent=\'Copied\'}.bind(this))">' . esc_html( $button ) . '</button></p>';
}

/** The flash message from the last action. */
function scout_social_flash_render( array $flash ): void {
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
}

/** The first screen: every client, what each sent us, and Add a client. */
function scout_social_admin_clients( array $flash ): void {
	$clients = scout_social_clients();
	$events  = scout_social_open_events();
	$people  = scout_social_all_people();
	Scout_Admin_UI::open( 'Social center setup', 'A private page for each client on this site, where they say yes to the posts and plans we made for them, send photos and ask for posts.' );
	scout_social_flash_render( $flash );
	if ( $events ) {
		Scout_Admin_UI::status( 'warn', sprintf( '%d new from clients.', count( $events ) ), 'Open the client to read each one and mark it done.' );
	} elseif ( ! $clients ) {
		Scout_Admin_UI::status( 'warn', 'No clients yet.', 'Add the first one below.' );
	} else {
		Scout_Admin_UI::status( 'good', 'Nothing new from clients.' );
	}
	if ( $clients ) {
		echo '<section class="sh-box"><h2 class="sh-title">Clients</h2><div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th scope="col">Client</th><th scope="col">Their link</th><th scope="col">People</th><th scope="col">Sign-in</th><th scope="col">New</th></tr></thead><tbody>';
		foreach ( array_keys( $clients ) as $slug ) {
			$row = scout_social_client_row( (string) $slug );
			$new = count( array_filter( $events, static fn( $e ) => ( $e['client'] ?? '' ) === $slug ) );
			$ppl = count( array_filter( $people, static fn( $p ) => ( $p['client'] ?? '' ) === $slug ) );
			echo '<tr><td><a href="' . esc_url( scout_social_admin_url( array( 'client' => $slug ) ) ) . '"><strong>' . esc_html( $row['name'] ) . '</strong></a></td><td><code>' . esc_html( scout_social_page_path( (string) $slug ) ) . '</code></td><td>' . (int) $ppl . '</td><td>' . ( $row['on'] ? 'On' : 'Off' ) . '</td><td>' . ( $new ? '<strong>' . (int) $new . ' new</strong>' : 'None' ) . '</td></tr>';
		}
		echo '</tbody></table></div></section>';
	}
	echo '<section class="sh-box"><h2 class="sh-title">Add a client</h2>';
	scout_social_form_open( 'client_add' );
	echo '<p><label for="ss-cname">Client name, as they say it</label><br><input type="text" id="ss-cname" name="name" class="regular-text" autocomplete="off"></p>';
	echo '<p><label for="ss-cslug">Their address (optional)</label><br><code>' . esc_html( home_url( '/' . scout_social_base() . '/' ) ) . '</code><input type="text" id="ss-cslug" name="slug" class="regular-text" autocomplete="off" placeholder="made from the name"></p>';
	echo '<p><button type="submit" class="button' . ( $clients ? '' : ' button-primary' ) . '">Add client</button></p></form></section>';
	$settings = scout_social_settings();
	Scout_Admin_UI::fold_open( 'Help number' );
	echo '<p>Every client’s page ends every screen with “Stuck? Call or text us at” this number, and the sign-in email ends with it. Leave it empty and the page says to call whoever sent the link.</p>';
	scout_social_form_open( 'help_phone' );
	echo '<p><label for="ss-phone">Phone</label><br><input type="text" id="ss-phone" name="phone" class="regular-text" value="' . esc_attr( $settings['help_phone'] ) . '"></p><p><button type="submit" class="button">Save</button></p></form>';
	Scout_Admin_UI::fold_close();
	echo '<section class="sh-box"><h2 class="sh-title">Where this shows</h2><p>Each client’s page is at <code>' . esc_html( home_url( '/' . scout_social_base() . '/' ) ) . '</code> plus their address. Their people sign in with their email and a 6-digit code we send them, so every answer, request and photo is logged under the person who sent it. Signed in as Scout, you see any client’s page as a preview. The pages are hidden from Google, have no site menu, and load no tracking.</p></section>';
	Scout_Admin_UI::close();
}

function scout_social_admin_render(): void {
	if ( ! current_user_can( 'manage_options' ) || ! Scout_Admin_UI::is_operator() ) {
		return;
	}
	$flash = scout_social_flash();
	$slug  = scout_social_client( isset( $_GET['client'] ) ? sanitize_key( wp_unslash( $_GET['client'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing which client to show.
	if ( '' === $slug ) {
		scout_social_admin_clients( $flash );
		return;
	}
	$row       = scout_social_client_row();
	$settings  = scout_social_settings();
	$reviewers = scout_social_people();
	$posts     = scout_social_window();
	$plans     = scout_social_plans();
	$count     = scout_social_counts();
	$events    = scout_social_open_events();
	$asks      = scout_social_asks();
	$files     = scout_social_files();
	$states    = scout_social_ask_states();
	$open_asks = array_filter( $asks, static fn( $a ) => ! in_array( get_post_meta( $a->ID, '_ssa_status', true ), array( 'posted' ), true ) );

	Scout_Admin_UI::open( 'Social center: ' . $row['name'], 'Their private page, where they say yes to the social posts and plans we made for them, send photos and ask for posts.' );
	echo '<p><a href="' . esc_url( scout_social_admin_url() ) . '">All clients</a></p>';
	scout_social_flash_render( $flash );

	// What needs doing, in words and a shape.
	if ( $events ) {
		Scout_Admin_UI::status( 'warn', sprintf( '%d new from the client.', count( $events ) ), 'Read each one below, do what it asks, then mark it done.' );
	} elseif ( ! $posts && ! $plans ) {
		Scout_Admin_UI::status( 'warn', 'Nothing on the page yet.', 'Import posts or a month’s plan below to fill it.' );
	} elseif ( $count['waiting'] ) {
		Scout_Admin_UI::status( $count['late'] ? 'warn' : 'good', sprintf( '%d %s waiting on the client.', $count['waiting'], 1 === $count['waiting'] ? 'post is' : 'posts are' ), $count['late'] ? sprintf( '%d past the review-by date.', $count['late'] ) : 'None are late.' );
	} else {
		Scout_Admin_UI::status( 'good', 'Nothing waits on us. Every post on the page is answered.' );
	}

	// New from the client: every answer, request and photo, until we mark it done.
	if ( $events ) {
		echo '<section class="sh-box" id="ss-new"><h2 class="sh-title">New from the client</h2><ul class="ss-events">';
		foreach ( $events as $e ) {
			echo '<li><strong>' . esc_html( wp_date( 'M j, g:i a', (int) $e['at'] ) ) . '.</strong> ' . esc_html( scout_social_event_text( $e, true, true ) ) . ' ';
			scout_social_form_open( 'done' );
			echo '<input type="hidden" name="eid" value="' . esc_attr( (string) $e['id'] ) . '"><button type="submit" class="button-link">Done</button></form></li>';
		}
		echo '</ul>';
		scout_social_form_open( 'all_done' );
		echo '<p><button type="submit" class="button button-primary">Mark all done</button></p></form>';
		echo '<p class="description">Each one is also a row in To do, and Scout got one email for them. Changes to a post: make the new version and import it with the same id, and it goes back to them. Don’t post it: take it off the schedule in Vista Social. Their words go in the client repo before we use them (button below).</p></section>';
	}

	// Their requests, with the status they see.
	if ( $open_asks ) {
		echo '<section class="sh-box"><h2 class="sh-title">Their requests</h2><p class="description">Check each one against the client’s plan. Anything the plan doesn’t cover goes to Joy before anyone builds it; set it to “We’ll call them about it.”</p>';
		foreach ( $open_asks as $a ) {
			$st = (string) get_post_meta( $a->ID, '_ssa_status', true );
			$email = (string) get_post_meta( $a->ID, '_ssa_email', true );
			echo '<div class="ss-ask"><p><strong>' . esc_html( (string) get_post_meta( $a->ID, '_ssa_who', true ) . ( '' !== $email ? ' (' . $email . ')' : '' ) ) . ', ' . esc_html( wp_date( 'M j', (int) get_post_meta( $a->ID, '_ssa_at', true ) ) ) . ':</strong> “' . esc_html( (string) $a->post_content ) . '”</p>';
			scout_social_form_open( 'ask_status' );
			echo '<input type="hidden" name="aid" value="' . (int) $a->ID . '"><p><label for="ss-st-' . (int) $a->ID . '">Where it stands</label><br><select id="ss-st-' . (int) $a->ID . '" name="status">';
			foreach ( $states as $k => $v ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $st, $k, false ) . '>' . esc_html( $v[0] ) . '</option>';
			}
			echo '</select></p><p><label for="ss-w-' . (int) $a->ID . '">A word from us (optional, they see it as written)</label><br><input type="text" class="large-text" id="ss-w-' . (int) $a->ID . '" name="word" value="' . esc_attr( (string) get_post_meta( $a->ID, '_ssa_word', true ) ) . '"></p><p><button type="submit" class="button">Save</button></p></form></div>';
		}
		echo '</section>';
	}

	// Photos and videos they sent.
	if ( $files ) {
		Scout_Admin_UI::fold_open( sprintf( 'Photos and videos they sent (%d)', count( $files ) ), (bool) $events );
		echo '<p>Copy them into the client’s files with Scout, then leave them: each one leaves the site 90 days after it arrives. Location data was taken out when it arrived.</p><ul class="ss-files">';
		foreach ( $files as $f ) {
			$for  = (string) get_post_meta( $f->ID, '_ssf_for', true );
			$from = (string) get_post_meta( $f->ID, '_ssf_from', true );
			echo '<li><a href="' . esc_url( scout_social_file_url( $f->ID, true ) ) . '" target="_blank" rel="noopener">' . esc_html( (string) get_post_meta( $f->ID, '_ssf_name', true ) ?: 'File' ) . '</a> · ' .
				esc_html( (string) get_post_meta( $f->ID, '_ssf_who', true ) . ( '' !== (string) get_post_meta( $f->ID, '_ssf_email', true ) ? ' (' . get_post_meta( $f->ID, '_ssf_email', true ) . ')' : '' ) . ', ' . wp_date( 'M j', (int) get_post_meta( $f->ID, '_ssf_at', true ) ) ) . ' · <strong>' . esc_html( scout_social_people_text( $f->ID ) ) . '</strong>' .
				( '' !== $for ? ' · ' . esc_html( $for ) : '' ) . ( '' !== $from ? ' · From: “' . esc_html( $from ) . '”' : '' ) .
				' · <a href="' . esc_url( scout_social_file_url( $f->ID ) ) . '">Download</a> ';
			scout_social_form_open( 'file_remove' );
			echo '<input type="hidden" name="fid" value="' . (int) $f->ID . '"><button type="submit" class="button-link button-link-delete">Remove</button></form></li>';
		}
		echo '</ul>';
		Scout_Admin_UI::fold_close();
	}

	// Their words, dated, for the client repo (content playbook 2.2; Part 4, item 13).
	$notes = scout_social_notes_for_repo();
	if ( '' !== $notes ) {
		Scout_Admin_UI::fold_open( 'Copy notes for the client repo' );
		echo '<p>Every note, change and request in their own words, dated. Paste them into the client repo’s inputs or critique log, and run the claims check before any fact from them goes in a post.</p>';
		echo '<p><textarea class="large-text code" id="ss-notes" rows="8" readonly>' . esc_textarea( $notes ) . '</textarea></p>';
		echo '<p><button type="button" class="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(\'ss-notes\').value).then(function(){this.textContent=\'Copied\'}.bind(this))">Copy the notes</button></p>';
		Scout_Admin_UI::fold_close();
	}

	// Plans on the page.
	if ( $plans ) {
		$words = array( 'waiting' => 'Waiting on the client', 'approved' => 'They said it looks good', 'changes' => 'They want changes', 'planning' => 'Still planning (shown, not asked)' );
		echo '<section class="sh-box"><h2 class="sh-title">Month plans</h2><ul>';
		foreach ( $plans as $p ) {
			$d = scout_social_plan_data( $p );
			$n = count( array_filter( $d['items'], static fn( $r ) => '' !== $r['need'] && '' === $r['img'] && '' === $r['got'] ) );
			echo '<li><strong>' . esc_html( $d['month'] ) . ':</strong> ' . esc_html( $words[ $d['state'] ] ?? $d['state'] ) . '. ' . esc_html( sprintf( '%d planned posts', count( $d['items'] ) ) ) . ( $n ? esc_html( sprintf( ', %d photo %s waiting.', $n, 1 === $n ? 'ask' : 'asks' ) ) : '.' ) . '</li>';
		}
		echo '</ul><p class="description">Saying yes to a plan says yes to the ideas. Each finished post still waits for its own yes. A plan nobody answers by its date: we keep going.</p></section>';
	}

	// Monthly reports on the page.
	$reports = scout_social_reports();
	if ( $reports ) {
		echo '<section class="sh-box"><h2 class="sh-title">Monthly reports</h2><p>The newest shows on the client’s Home; every month opens from it. The last 12 months stay.</p><ul>';
		foreach ( $reports as $ym => $r ) {
			$bits = array();
			foreach ( scout_social_report_row( (array) $r['totals'], array(), '' ) as $n ) {
				$bits[] = $n['value'] . ' ' . $n['after'];
			}
			echo '<li><strong>' . esc_html( scout_social_report_month( (string) $ym ) ) . ':</strong> ' . esc_html( implode( ', ', $bits ) ) . '. ';
			scout_social_form_open( 'report_remove' );
			echo '<input type="hidden" name="ym" value="' . esc_attr( (string) $ym ) . '"><button type="submit" class="button-link button-link-delete">Remove this report</button></form></li>';
		}
		echo '</ul><p class="description">Import a month again to replace it. The numbers come from each network’s own counts (Scout reads them from Vista Social).</p></section>';
	}

	// People and sign-in.
	echo '<section class="sh-box"><h2 class="sh-title">People and sign-in</h2>';
	if ( $settings['links_on'] ) {
		echo '<p class="sh-status is-good"><span class="sh-dot" aria-hidden="true"></span><strong>Sign-in is on.</strong> <span>Each person below signs in with the link and a code we email them.</span></p>';
	} else {
		echo '<p class="sh-status is-off"><span class="sh-dot" aria-hidden="true"></span><strong>Sign-in is off.</strong> <span>Only Scout can open the page. Turn it on when Joy says the work is ready to show.</span></p>';
	}
	echo '<p><strong>Their link</strong></p>';
	scout_social_copy_box( 'ss-link', scout_social_page_url(), 'Copy the link' );
	echo '<p class="description">Nothing is sent to anyone from here. Send the link yourself when the work is ready to show. They type their email, we email them a 6-digit code, and their phone stays signed in for 90 days after their last visit.</p>';
	if ( $reviewers ) {
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Last opened</th><th scope="col"><span class="screen-reader-text">Actions</span></th></tr></thead><tbody>';
		foreach ( $reviewers as $rid => $r ) {
			echo '<tr><td>' . esc_html( (string) $r['name'] ) . '</td><td>' . esc_html( (string) $r['email'] ) . '</td><td>' . esc_html( $r['seen'] ? wp_date( 'M j, g:i a', (int) $r['seen'] ) : 'Not yet' ) . '</td><td>';
			scout_social_form_open( 'signout' );
			echo '<input type="hidden" name="rid" value="' . esc_attr( (string) $rid ) . '"><button type="submit" class="button">Sign them out</button></form> ';
			scout_social_form_open( 'remove' );
			echo '<input type="hidden" name="rid" value="' . esc_attr( (string) $rid ) . '"><button type="submit" class="button-link button-link-delete">Remove</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	} else {
		echo '<p>Nobody yet. Add each person who says yes to posts for this client. The page greets them by their first name, and everything they do is logged under their name and email.</p>';
	}
	scout_social_form_open( 'add' );
	echo '<p><label for="ss-name">Name</label><br><input type="text" id="ss-name" name="name" class="regular-text" autocomplete="off"></p>';
	echo '<p><label for="ss-email">Email</label><br><input type="email" id="ss-email" name="email" class="regular-text" autocomplete="off"></p>';
	echo '<p><button type="submit" class="button' . ( $reviewers ? '' : ' button-primary' ) . '">Add person</button></p></form>';
	scout_social_form_open( $settings['links_on'] ? 'links_off' : 'links_on' );
	echo '<p><button type="submit" class="button">' . ( $settings['links_on'] ? 'Turn sign-in off' : 'Turn sign-in on' ) . '</button></p></form>';
	echo '</section>';

	// Campaign goal lines: Scout's side only; the client sees one post at a time.
	$names = array();
	foreach ( $posts as $p ) {
		$n = (string) get_post_meta( $p->ID, '_ss_campaign', true );
		if ( '' !== $n ) {
			$names[ $n ] = true;
		}
	}
	if ( $names ) {
		Scout_Admin_UI::fold_open( 'Campaign goals' );
		echo '<p class="description">For Scout’s own notes. The client’s page shows one post at a time and never shows campaigns.</p>';
		scout_social_form_open( 'goals' );
		$i = 0;
		foreach ( array_keys( $names ) as $n ) {
			++$i;
			echo '<p><label for="ss-goal-' . (int) $i . '">' . esc_html( $n ) . '</label><br><input type="text" class="large-text" id="ss-goal-' . (int) $i . '" name="goal[' . esc_attr( $n ) . ']" value="' . esc_attr( (string) ( $settings['campaigns'][ $n ] ?? '' ) ) . '"></p>';
		}
		echo '<p><button type="submit" class="button">Save goals</button></p></form>';
		Scout_Admin_UI::fold_close();
	}

	// Import: open when the page is empty, folded once it has posts.
	$empty = ! $posts && ! $plans;
	if ( $empty ) {
		echo '<section class="sh-box"><h2 class="sh-title">Import posts, plans and reports</h2>';
	} else {
		Scout_Admin_UI::fold_open( 'Import posts, plans and reports' );
	}
	echo '<p>Upload <code>posts.json</code>, or a .zip with <code>posts.json</code> and its pictures. It can hold posts, month plans, monthly reports or any mix. A post or plan already here is updated; if someone had answered it, it goes back to them marked as changed.</p>';
	scout_social_form_open( 'import', true );
	echo '<p><label for="ss-file">File (.json or .zip)</label><br><input type="file" id="ss-file" name="posts" accept=".json,.zip,application/json,application/zip"></p>';
	echo '<p><button type="submit" class="button' . ( $empty ? ' button-primary' : '' ) . '">Import</button></p></form>';
	echo '<p class="description">The format is in the plugin README. Plans start in the client repo, beside the client’s post sets.</p>';
	echo $empty ? '</section>' : '</details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.

	Scout_Admin_UI::fold_open( 'Client name and logo' );
	scout_social_form_open( 'details', true );
	echo '<p><label for="ss-dname">Name, as the page shows it</label><br><input type="text" id="ss-dname" name="name" class="regular-text" value="' . esc_attr( $row['name'] ) . '"></p>';
	$logo = scout_social_client_logo( $row );
	if ( '' !== $logo ) {
		echo '<p><img src="' . esc_url( $logo ) . '" alt="" style="max-height:48px;width:auto"></p><p><label><input type="checkbox" name="logo_off" value="1"> Take the logo off</label></p>';
	}
	echo '<p><label for="ss-logo">' . ( '' !== $logo ? 'New logo' : 'Logo' ) . ' (PNG, JPG, WebP or SVG)</label><br><input type="file" id="ss-logo" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml"></p>';
	echo '<p><button type="submit" class="button">Save</button></p></form>';
	Scout_Admin_UI::fold_close();

	Scout_Admin_UI::fold_open( 'Remove every post and plan' );
	echo '<p>Takes every post, month plan and their pictures off this client’s page, answered or not. Use it to clear sample posts. Requests and photos they sent stay.</p>';
	scout_social_form_open( 'clear' );
	echo '<p><label><input type="checkbox" name="sure" value="1"> Yes, remove them all</label></p>';
	echo '<p><button type="submit" class="button button-link-delete">Remove every post and plan</button></p></form>';
	Scout_Admin_UI::fold_close();

	Scout_Admin_UI::fold_open( 'Remove this client' );
	echo '<p>Removes ' . esc_html( $row['name'] ) . ' and everything on their page: posts, plans, reports, requests, the photos and videos they sent, and their people. Copy anything you need into the client repo first.</p>';
	scout_social_form_open( 'client_remove' );
	echo '<p><label><input type="checkbox" name="sure" value="1"> Yes, remove ' . esc_html( $row['name'] ) . '</label></p>';
	echo '<p><button type="submit" class="button button-link-delete">Remove this client</button></p></form>';
	Scout_Admin_UI::fold_close();

	echo '<section class="sh-box"><h2 class="sh-title">Where this shows</h2><p><a href="' . esc_url( scout_social_page_url() ) . '" target="_blank" rel="noopener">' . esc_html( scout_social_page_url() ) . '</a>. Signed in as Scout, you see it as a preview: your answers change the page and show in To do, and send no email. Their people sign in with their email and a code we send them. It is hidden from Google, has no site menu, and loads no tracking.</p></section>';

	Scout_Admin_UI::close();
}
