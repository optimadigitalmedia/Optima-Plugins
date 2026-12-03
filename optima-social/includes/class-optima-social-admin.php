<?php
/**
 * Optima → Content → Social: the firms, their people and private links, the
 * approval order, the on switch, and everything a firm did that waits on us.
 *
 * The screen opens on what needs doing (rule 52). A firm's own view holds its
 * people, posts, requests, approval record and today's email.
 *
 * Every change posts to admin-post.php with a nonce and an operator check,
 * then returns to the screen it came from.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Admin {

	const SLUG   = 'optima-social';
	const ACTION = 'optima_social_do';

	public static function boot(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'act' ) );
		add_filter( 'optima_admin_nav_group', array( __CLASS__, 'nav_group' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( OPTIMA_SOCIAL_FILE ), array( __CLASS__, 'action_link' ) );
	}

	/* ---- Shared ------------------------------------------------------- */

	/** Nest under the site's Optima menu; fall back to Settings. */
	public static function parent(): string {
		global $admin_page_hooks;
		foreach ( array( 'optima-build', 'recon-build', 'site-build', 'optima' ) as $slug ) {
			if ( isset( $admin_page_hooks[ $slug ] ) ) {
				return $slug;
			}
		}
		return 'options-general.php';
	}

	/** Content is this screen's group, for an admin kit that does not list it yet. */
	public static function nav_group( $group, $slug ) {
		$slug = strtok( (string) $slug, '&' );
		if ( self::SLUG === $slug && ( ! method_exists( 'Optima_Admin_UI', 'listed' ) || '' === Optima_Admin_UI::listed( $slug ) ) ) {
			return 'content';
		}
		return $group;
	}

	public static function url( array $args = array() ): string {
		$base = admin_url( 'admin.php?page=' . self::SLUG );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	public static function menu(): void {
		add_submenu_page( self::parent(), __( 'Social', 'optima-social' ), __( 'Social', 'optima-social' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function assets( string $hook ): void {
		if ( false !== strpos( $hook, self::SLUG ) ) {
			Optima_Admin_UI::enqueue( OPTIMA_SOCIAL_URL . 'assets/optima-admin.css' );
		}
	}

	public static function action_link( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Social', 'optima-social' ) . '</a>' );
		return $links;
	}

	private static function status_line( string $state, string $value, string $note = '' ): void {
		echo '<section class="sh-box"><div class="sh-status' . ( '' !== $state ? ' is-' . esc_attr( $state ) : '' ) . '"><span class="sh-dot" aria-hidden="true"></span>';
		echo '<p class="sh-value">' . esc_html( $value ) . '</p>';
		if ( '' !== $note ) {
			echo '<p class="sh-note">' . esc_html( $note ) . '</p>';
		}
		echo '</div></section>';
	}

	/** A small form that does one thing: hidden fields and one button. */
	private static function button( string $do, array $fields, string $label, string $class = 'button' ): string {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 6px 6px 0">';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		$html .= wp_nonce_field( self::ACTION, '_wpnonce', true, false );
		foreach ( $fields as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		return $html . '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function form_open( string $do, array $fields = array() ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		wp_nonce_field( self::ACTION );
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
	}

	private static function when( int $time ): string {
		return $time ? wp_date( 'M j, Y g:i a', $time ) : '';
	}

	/** What each line of the approval record means, in plain words. */
	private static function kinds(): array {
		return array(
			'yes'                => __( 'Said yes', 'optima-social' ),
			'change'             => __( 'Asked for a change', 'optima-social' ),
			'dont'               => __( 'Said not to post', 'optima-social' ),
			'undo'               => __( 'Took back an answer', 'optima-social' ),
			'void'               => __( 'Yes no longer counts (the post changed)', 'optima-social' ),
			'version'            => __( 'New version arrived', 'optima-social' ),
			'reset'              => __( 'Asked again (the approval order changed)', 'optima-social' ),
			'second_on'          => __( 'Marked for a second look', 'optima-social' ),
			'second_off'         => __( 'Second look taken off', 'optima-social' ),
			'posted'             => __( 'Went out', 'optima-social' ),
			'posted_unseen'      => __( 'Already out when first seen here', 'optima-social' ),
			'posted_without_yes' => __( 'Went out WITHOUT the firm’s yes', 'optima-social' ),
		);
	}

	private static function states(): array {
		return array(
			'writing'  => __( 'With us (not ready to show)', 'optima-social' ),
			'waiting'  => __( 'Waiting for the firm', 'optima-social' ),
			'changes'  => __( 'Change asked for', 'optima-social' ),
			'approved' => __( 'Approved', 'optima-social' ),
			'declined' => __( 'Firm said not to post', 'optima-social' ),
			'posted'   => __( 'Posted', 'optima-social' ),
		);
	}

	/* ---- The screen --------------------------------------------------- */

	public static function render(): void {
		if ( ! Optima_Social::operator() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading which view to show.
		$firm_id = isset( $_GET['firm'] ) ? absint( $_GET['firm'] ) : 0;
		$msg     = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( (string) $_GET['done'] ) ) : '';
		// phpcs:enable
		$firm = $firm_id ? Optima_Social_Store::firm( $firm_id ) : null;

		Optima_Admin_UI::open(
			$firm ? $firm['name'] : __( 'Social', 'optima-social' ),
			$firm
				? __( 'This firm’s people, posts, requests and approval record.', 'optima-social' )
				: __( 'One private page per firm for its social posts: they say yes, ask for a change, or ask for a post. Everything they do that needs us shows here first.', 'optima-social' ),
			'',
			self::SLUG
		);
		$texts = array(
			'saved'  => array( 'success', __( 'Saved.', 'optima-social' ) ),
			'mailed' => array( 'success', sprintf( /* translators: %s: email address */ __( 'Sent. If the firm is not on, it went to %s instead.', 'optima-social' ), Optima_Social::notice() ) ),
			'nomail' => array( 'error', __( 'The email could not be sent. Check the site’s email setup.', 'optima-social' ) ),
			'bad'    => array( 'error', __( 'That did not save. Check the name and the email address.', 'optima-social' ) ),
			'ready'  => array( 'error', __( 'Tick the box to confirm before turning a firm on.', 'optima-social' ) ),
		);
		if ( isset( $texts[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $texts[ $msg ][0] ), esc_html( $texts[ $msg ][1] ) );
		}
		if ( $firm ) {
			self::firm_view( $firm );
		} else {
			self::home();
		}
		Optima_Admin_UI::close();
	}

	private static function waiting_box( array $rows ): void {
		echo '<section class="sh-box"><h2 class="sh-title">' . esc_html__( 'Waiting on us', 'optima-social' ) . '</h2>';
		echo '<table class="sh-table"><thead><tr><th>' . esc_html__( 'Firm', 'optima-social' ) . '</th><th>' . esc_html__( 'What', 'optima-social' ) . '</th><th>' . esc_html__( 'Details', 'optima-social' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row['firm'] ) . '</td><td><a href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['title'] ) . '</a></td><td>' . esc_html( $row['note'] ) . '</td><td>';
			if ( 'request' === $row['kind'] ) {
				echo self::button( 'request_state', array( 'id' => $row['id'], 'state' => 'working' ), __( 'We’re on it', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in button().
			} elseif ( 'ask' === $row['kind'] ) {
				echo self::button( 'request_answered', array( 'id' => $row['id'] ), __( 'Answered by email', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo self::button( 'handled', array( 'id' => $row['id'] ), __( 'Handled', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></section>';
	}

	private static function home(): void {
		$firms   = Optima_Social_Store::firms();
		$waiting = Optima_Social_Inbox::waiting();
		$real    = array_filter( $firms, static fn( $f ) => ! $f['sample'] );
		$on      = count( array_filter( $real, static fn( $f ) => $f['on'] ) );

		if ( $waiting ) {
			/* translators: %d: things waiting. */
			self::status_line( 'warn', sprintf( _n( '%d thing waits on us.', '%d things wait on us.', count( $waiting ), 'optima-social' ), count( $waiting ) ), __( 'A firm asked for something, or answered a post. Start with the list below.', 'optima-social' ) );
			self::waiting_box( $waiting );
		} elseif ( ! $real ) {
			self::status_line( '', __( 'No firm is set up yet.', 'optima-social' ), __( 'Add the sample firm to try the whole page, then add a real firm when you are ready.', 'optima-social' ) );
		} else {
			/* translators: 1: firms on, 2: firms set up. */
			self::status_line( '', __( 'Nothing waits on us.', 'optima-social' ), sprintf( __( '%1$d of %2$d firms are on.', 'optima-social' ), $on, count( $real ) ) );
		}

		echo '<section class="sh-box"><h2 class="sh-title">' . esc_html__( 'Firms', 'optima-social' ) . '</h2>';
		if ( $firms ) {
			echo '<table class="sh-table"><thead><tr><th>' . esc_html__( 'Firm', 'optima-social' ) . '</th><th>' . esc_html__( 'Page', 'optima-social' ) . '</th><th>' . esc_html__( 'People', 'optima-social' ) . '</th><th>' . esc_html__( 'Waiting for the firm', 'optima-social' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $firms as $firm ) {
				$posts = Optima_Social_Store::posts( $firm['id'] );
				$n     = count( array_filter( $posts, static fn( $p ) => 'waiting' === $p['state'] ) );
				echo '<tr><td><a href="' . esc_url( self::url( array( 'firm' => $firm['id'] ) ) ) . '"><strong>' . esc_html( $firm['name'] ) . '</strong></a></td>';
				echo '<td>' . esc_html( $firm['sample'] ? __( 'Sample (operators only)', 'optima-social' ) : ( $firm['on'] ? __( 'On', 'optima-social' ) : __( 'Off: the firm cannot open it yet', 'optima-social' ) ) ) . '</td>';
				echo '<td>' . esc_html( (string) count( Optima_Social_Store::people( $firm['id'] ) ) ) . '</td><td>' . esc_html( (string) $n ) . '</td>';
				echo '<td><a class="button" href="' . esc_url( self::url( array( 'firm' => $firm['id'] ) ) ) . '">' . esc_html__( 'Open', 'optima-social' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="sh-note">' . esc_html__( 'No firms yet.', 'optima-social' ) . '</p>';
		}
		self::form_open( 'firm_add' );
		echo '<p><label for="os-firm-name"><strong>' . esc_html__( 'Add a firm', 'optima-social' ) . '</strong></label><br>';
		echo '<input type="text" id="os-firm-name" name="name" class="regular-text" placeholder="' . esc_attr__( 'The firm’s name, as its people know it', 'optima-social' ) . '" required> ';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Add the firm', 'optima-social' ) . '</button></p>';
		echo '<p class="sh-note">' . esc_html__( 'A new firm starts off. Nothing reaches its people until you turn it on.', 'optima-social' ) . '</p></form>';
		echo '<p>';
		echo self::button( 'sample_make', array(), Optima_Social_Sample::find() ? __( 'Reset the sample firm', 'optima-social' ) : __( 'Add the sample firm', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( Optima_Social_Sample::find() ) {
			echo self::button( 'sample_remove', array(), __( 'Remove the sample firm', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</p><p class="sh-note">' . esc_html__( 'The sample firm has made-up posts, requests and numbers so you can press every button. It never emails anyone but us.', 'optima-social' ) . '</p>';
		echo '</section>';

		self::options();
	}

	private static function options(): void {
		$s   = Optima_Social::all();
		$key = get_transient( 'optima_social_key_' . get_current_user_id() );
		if ( $key ) {
			delete_transient( 'optima_social_key_' . get_current_user_id() );
			echo '<section class="sh-box"><h2 class="sh-title">' . esc_html__( 'The routine’s new key', 'optima-social' ) . '</h2>';
			echo '<p><input type="text" class="large-text code" readonly value="' . esc_attr( (string) $key ) . '" onfocus="this.select()"></p>';
			echo '<p class="sh-note">' . esc_html__( 'Copy it now and save it where the routine reads its secrets. It is shown once and is not kept here in a form anyone can read. Never put it in a repo.', 'optima-social' ) . '</p></section>';
		}
		echo '<details class="sh-box"><summary class="sh-title">' . esc_html__( 'More options: page address, email, codes, files and the routine’s key', 'optima-social' ) . '</summary>';
		self::form_open( 'settings' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="os-base">' . esc_html__( 'Page address starts with', 'optima-social' ) . '</label></th><td><code>' . esc_html( home_url( '/' ) ) . '</code><input type="text" id="os-base" name="base" value="' . esc_attr( (string) $s['base'] ) . '" class="regular-text" style="max-width:12em"><code>/…</code><p class="description">' . esc_html__( 'Changing this ends every link already sent.', 'optima-social' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="os-notice">' . esc_html__( 'Our email address', 'optima-social' ) . '</label></th><td><input type="email" id="os-notice" name="notice" value="' . esc_attr( (string) $s['notice'] ) . '" class="regular-text" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '"><p class="description">' . esc_html__( 'Replies from firms come here. So does every email for a firm that is not on yet.', 'optima-social' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'New device', 'optima-social' ) . '</th><td><label><input type="checkbox" name="code" value="1" ' . checked( ! empty( $s['code'] ), true, false ) . '> ' . esc_html__( 'Email a six-digit code the first time a link opens on a new phone or computer', 'optima-social' ) . '</label><p class="description">' . esc_html__( 'Keeps a forwarded link from being used by someone else. The device is remembered for 180 days.', 'optima-social' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="os-hour">' . esc_html__( 'Daily email goes from', 'optima-social' ) . '</label></th><td><input type="number" id="os-hour" name="mail_hour" min="0" max="23" value="' . esc_attr( (string) $s['mail_hour'] ) . '" class="small-text"> ' . esc_html__( 'o’clock, site time (0 to 23). One email a day at most per person.', 'optima-social' ) . '</td></tr>';
		echo '<tr><th scope="row"><label for="os-days">' . esc_html__( 'Keep a firm’s files for', 'optima-social' ) . '</label></th><td><input type="number" id="os-days" name="file_days" min="1" max="365" value="' . esc_attr( (string) $s['file_days'] ) . '" class="small-text"> ' . esc_html__( 'days after the post goes out. The approval record stays.', 'optima-social' ) . '</td></tr>';
		echo '<tr><th scope="row"><label for="os-mb">' . esc_html__( 'Largest file', 'optima-social' ) . '</label></th><td><input type="number" id="os-mb" name="max_mb" min="1" max="50" value="' . esc_attr( (string) $s['max_mb'] ) . '" class="small-text"> MB. ' . esc_html__( 'Pictures, PDFs and Word files only.', 'optima-social' ) . '</td></tr>';
		echo '</tbody></table><p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'optima-social' ) . '</button></p></form>';

		echo '<h3>' . esc_html__( 'The routine’s key', 'optima-social' ) . '</h3>';
		echo '<p class="sh-note">' . esc_html( Optima_Social_Sync::has_key() ? __( 'A key is set. The scheduled routine uses it to bring posts in and take answers out. This site never holds a key to the scheduling tool.', 'optima-social' ) : __( 'No key yet. Make one when the routine is ready. This site never holds a key to the scheduling tool.', 'optima-social' ) ) . '</p><p>';
		echo self::button( 'key_new', array(), Optima_Social_Sync::has_key() ? __( 'Make a new key (the old one stops working)', 'optima-social' ) : __( 'Make a key', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( Optima_Social_Sync::has_key() ) {
			echo self::button( 'key_revoke', array(), __( 'Turn the key off', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</p></details>';
	}

	/* ---- One firm ----------------------------------------------------- */

	private static function firm_view( array $firm ): void {
		$id       = $firm['id'];
		$people   = Optima_Social_Store::people( $id );
		$posts    = Optima_Social_Store::posts( $id );
		$requests = Optima_Social_Store::requests( $id );
		$waiting  = array_values( array_filter( Optima_Social_Inbox::waiting(), static fn( $r ) => $r['firm'] === $firm['name'] ) );
		$mine     = array( 'firm' => $id );

		echo '<p><a href="' . esc_url( self::url() ) . '">&lsaquo; ' . esc_html__( 'All firms', 'optima-social' ) . '</a></p>';

		if ( $firm['sample'] ) {
			self::status_line( '', __( 'This is the sample firm.', 'optima-social' ), __( 'Open Dana’s page below while you are signed in and press anything. It never emails anyone but us.', 'optima-social' ) );
		} elseif ( $waiting ) {
			/* translators: %d: things waiting. */
			self::status_line( 'warn', sprintf( _n( '%d thing waits on us.', '%d things wait on us.', count( $waiting ), 'optima-social' ), count( $waiting ) ) );
			self::waiting_box( $waiting );
		} elseif ( ! $people ) {
			self::status_line( 'warn', __( 'Add the first person.', 'optima-social' ), __( 'A post can only be shown to the firm once someone can answer it.', 'optima-social' ) );
		} elseif ( ! $firm['on'] ) {
			self::status_line( 'warn', __( 'This firm is off.', 'optima-social' ), __( 'Its people cannot open their links, and every email comes to us instead. Turn it on when the work is ready to show.', 'optima-social' ) );
		} else {
			self::status_line( '', __( 'This firm is on. Nothing waits on us.', 'optima-social' ) );
		}

		// People.
		echo '<section class="sh-box"><h2 class="sh-title">' . esc_html__( 'People and their private links', 'optima-social' ) . '</h2>';
		echo '<p class="sh-note">' . esc_html__( 'Each person has their own link, so every answer carries a name. Step 1 looks first. If anyone is at step 2, they look after step 1 says yes. Opened while you are signed in, a link is a preview and saves nothing.', 'optima-social' ) . '</p>';
		if ( $people ) {
			echo '<table class="sh-table"><thead><tr><th>' . esc_html__( 'Person', 'optima-social' ) . '</th><th>' . esc_html__( 'Step', 'optima-social' ) . '</th><th>' . esc_html__( 'Private link', 'optima-social' ) . '</th><th>' . esc_html__( 'Last opened', 'optima-social' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $people as $person ) {
				$link = Optima_Social_Access::url( $person );
				$who  = array( 'firm' => $id, 'id' => $person['id'] );
				echo '<tr><td><strong>' . esc_html( $person['name'] ) . '</strong><br>' . esc_html( $person['email'] ) . '</td><td>' . esc_html( (string) $person['step'] ) . '</td><td>';
				if ( $person['off'] ) {
					echo esc_html__( 'Off', 'optima-social' );
				} else {
					echo '<input type="text" class="code" readonly value="' . esc_attr( $link ) . '" onfocus="this.select()" style="width:100%;min-width:16em" aria-label="' . esc_attr__( 'Private link', 'optima-social' ) . '"><br><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open as a preview', 'optima-social' ) . '</a>';
				}
				echo '</td><td>' . esc_html( $person['seen'] ? self::when( $person['seen'] ) : __( 'Never', 'optima-social' ) ) . '</td><td>';
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in button().
				echo self::button( 'person_step', array_merge( $who, array( 'step' => 1 === $person['step'] ? 2 : 1 ) ), 1 === $person['step'] ? __( 'Move to step 2', 'optima-social' ) : __( 'Move to step 1', 'optima-social' ) );
				echo self::button( $person['off'] ? 'person_on' : 'person_off', $who, $person['off'] ? __( 'Turn the link on', 'optima-social' ) : __( 'Turn the link off', 'optima-social' ) );
				echo self::button( 'person_relink', $who, __( 'New link', 'optima-social' ) );
				echo self::button( 'mail_now', $who, __( 'Send today’s email', 'optima-social' ) );
				echo self::button( 'person_delete', $who, __( 'Remove', 'optima-social' ) );
				// phpcs:enable
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		self::form_open( 'person_add', $mine );
		echo '<p><strong>' . esc_html__( 'Add a person', 'optima-social' ) . '</strong><br>';
		echo '<input type="text" name="name" placeholder="' . esc_attr__( 'Full name', 'optima-social' ) . '" aria-label="' . esc_attr__( 'Full name', 'optima-social' ) . '" required> ';
		echo '<input type="email" name="email" placeholder="' . esc_attr__( 'Their own email', 'optima-social' ) . '" aria-label="' . esc_attr__( 'Their own email', 'optima-social' ) . '" required> ';
		echo '<select name="step" aria-label="' . esc_attr__( 'Approval step', 'optima-social' ) . '"><option value="1">' . esc_html__( 'Step 1: looks first', 'optima-social' ) . '</option><option value="2">' . esc_html__( 'Step 2: looks after step 1 says yes', 'optima-social' ) . '</option></select> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Add', 'optima-social' ) . '</button></p></form></section>';

		// Today's email.
		foreach ( $people as $person ) {
			$wait = Optima_Social_Mail::waiting( $firm, $person );
			if ( $person['off'] || ! $wait ) {
				continue;
			}
			list( $subject, $html ) = Optima_Social_Mail::daily( $firm, $person, $wait );
			echo '<details class="sh-box"><summary class="sh-title">' . esc_html( sprintf( /* translators: %s: person's name */ __( 'The email %s gets', 'optima-social' ), $person['name'] ) ) . '</summary>';
			echo '<p><strong>' . esc_html__( 'Subject:', 'optima-social' ) . '</strong> ' . esc_html( $subject ) . '</p>' . wp_kses_post( $html );
			echo '<p class="sh-note">' . esc_html__( 'One email a day at most. It has one button, and the button only opens the page: an email never approves anything.', 'optima-social' ) . '</p></details>';
		}

		// Posts.
		echo '<section class="sh-box"><h2 class="sh-title">' . esc_html__( 'Posts', 'optima-social' ) . '</h2>';
		if ( $posts ) {
			$states = self::states();
			// Step 2 looks at marked posts only, and someone is on each step: each post gets its own switch.
			$pick = ! $firm['sample'] && 'some' === $firm['second'] && array( 1, 2 ) === Optima_Social_Store::order( $id );
			usort( $posts, static fn( $a, $b ) => strcmp( $b['when'], $a['when'] ) );
			echo '<table class="sh-table"><thead><tr><th>' . esc_html__( 'Post', 'optima-social' ) . '</th><th>' . esc_html__( 'Goes out', 'optima-social' ) . '</th><th>' . esc_html__( 'Where it stands', 'optima-social' ) . '</th><th>' . esc_html__( 'Version', 'optima-social' ) . '</th><th>' . esc_html__( 'Firm’s note', 'optima-social' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $posts, 0, 40 ) as $post ) {
				$stand = $states[ $post['state'] ] ?? $post['state'];
				if ( 'waiting' === $post['state'] ) {
					/* translators: 1: step number, 2: date. */
					$stand .= ' ' . sprintf( __( '(step %1$d, look by %2$s)', 'optima-social' ), $post['step'], Optima_Social::day( Optima_Social::ymd( $post['due'] ) ) );
				}
				$look = '';
				if ( $pick && 'posted' !== $post['state'] ) {
					$look  = '<br>' . ( $post['second'] ? '<strong>' . esc_html__( 'Marked for a second look.', 'optima-social' ) . '</strong> ' : '' );
					$look .= self::button( 'post_second', array_merge( $mine, array( 'id' => $post['id'], 'on' => $post['second'] ? 0 : 1 ) ), $post['second'] ? __( 'Take the second look off', 'optima-social' ) : __( 'Add a second look', 'optima-social' ) );
				}
				echo '<tr><td>' . esc_html( $post['title'] ) . '</td><td>' . esc_html( Optima_Social::day( $post['when'] ) ) . '</td><td>' . esc_html( $stand ) . $look . '</td><td>' . esc_html( (string) $post['version'] ) . '</td><td>' . esc_html( $post['note'] );
				foreach ( $post['files'] as $file ) {
					$url = Optima_Social_Files::url( $file );
					echo '' !== $url ? ' <a href="' . esc_url( $url ) . '">' . esc_html( (string) $file['name'] ) . '</a>' : ' ' . esc_html__( '(file removed)', 'optima-social' );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="sh-note">' . esc_html__( 'No posts yet. They arrive from the scheduling tool through the routine.', 'optima-social' ) . '</p>';
		}
		echo '</section>';

		// Requests.
		echo '<section class="sh-box"><h2 class="sh-title">' . esc_html__( 'Requests', 'optima-social' ) . '</h2>';
		if ( $requests ) {
			$whens = array(
				'soon' => __( 'As soon as it’s ready', 'optima-social' ),
				'pick' => __( 'We pick the day', 'optima-social' ),
			);
			foreach ( array_slice( $requests, 0, 30 ) as $r ) {
				echo '<div style="border-top:1px solid var(--optima-line);padding:14px 0"><p><strong>' . esc_html( $r['title'] ) . '</strong><br>';
				echo esc_html( sprintf( /* translators: 1: name, 2: date and time */ __( 'From %1$s, %2$s.', 'optima-social' ), $r['name'], self::when( $r['at'] ) ) ) . ' ';
				echo esc_html( 'day' === $r['when'] ? sprintf( /* translators: %s: date */ __( 'Wanted on %s.', 'optima-social' ), Optima_Social::day( $r['date'] ) ) : ( $whens[ $r['when'] ] ?? '' ) ) . '</p>';
				if ( $r['what'] !== $r['title'] ) {
					echo '<p>' . nl2br( esc_html( $r['what'] ) ) . '</p>';
				}
				if ( $r['below'] ) {
					echo '<p><strong>' . esc_html__( 'It names a result under the firm’s line. Do not draft it.', 'optima-social' ) . '</strong></p>';
				}
				if ( $r['files'] ) {
					$shows = array(
						'no'     => __( 'No client is in these.', 'optima-social' ),
						'ok'     => __( 'A client is in these, with written permission.', 'optima-social' ),
						'unsure' => __( 'A client may be in these and permission is not confirmed. Hold the files until it is.', 'optima-social' ),
					);
					echo '<p>';
					foreach ( $r['files'] as $file ) {
						$url = Optima_Social_Files::url( $file );
						echo '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( (string) $file['name'] ) . '</a> ' : esc_html( (string) $file['name'] ) . ' ' . esc_html__( '(removed)', 'optima-social' ) . ' ';
					}
					echo '<br>' . ( 'unsure' === $r['shows'] ? '<strong>' . esc_html( $shows['unsure'] ) . '</strong>' : esc_html( $shows[ $r['shows'] ] ?? '' ) ) . '</p>';
				}
				foreach ( $r['asks'] as $ask ) {
					echo '<p class="sh-note">' . esc_html( sprintf( /* translators: 1: name, 2: date, 3: question */ __( '%1$s asked on %2$s: %3$s', 'optima-social' ), (string) $ask['name'], self::when( (int) $ask['at'] ), (string) $ask['text'] ) ) . ( empty( $ask['answered'] ) ? '' : ' ' . esc_html__( '(answered)', 'optima-social' ) ) . '</p>';
				}
				self::form_open( 'request_state', array_merge( $mine, array( 'id' => $r['id'] ) ) );
				echo '<p><select name="state" aria-label="' . esc_attr__( 'Where it stands', 'optima-social' ) . '">';
				foreach ( array( 'new' => __( 'New', 'optima-social' ), 'working' => __( 'We’re working on it', 'optima-social' ), 'closed' => __( 'Closed', 'optima-social' ) ) as $key => $label ) {
					echo '<option value="' . esc_attr( $key ) . '" ' . selected( $r['state'], $key, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select> <input type="text" name="say" value="' . esc_attr( $r['say'] ) . '" class="regular-text" placeholder="' . esc_attr__( 'One sentence the firm sees (leave empty for the usual one)', 'optima-social' ) . '" aria-label="' . esc_attr__( 'One sentence the firm sees', 'optima-social' ) . '"> ';
				echo '<button type="submit" class="button">' . esc_html__( 'Save', 'optima-social' ) . '</button></p></form></div>';
			}
		} else {
			echo '<p class="sh-note">' . esc_html__( 'No requests yet.', 'optima-social' ) . '</p>';
		}
		echo '</section>';

		// Approval record.
		$record = Optima_Social_Store::record( $id );
		$kinds  = self::kinds();
		echo '<section class="sh-box"><h2 class="sh-title">' . esc_html__( 'Approval record', 'optima-social' ) . '</h2>';
		echo '<p class="sh-note">' . esc_html__( 'Who answered, when, and which exact version. A yes belongs to one version: when the words or the art change, it no longer counts and the firm is asked again. Lines are only ever added, and stay until the firm is removed.', 'optima-social' ) . '</p>';
		if ( $record ) {
			echo '<table class="sh-table"><thead><tr><th>' . esc_html__( 'When', 'optima-social' ) . '</th><th>' . esc_html__( 'What', 'optima-social' ) . '</th><th>' . esc_html__( 'Who', 'optima-social' ) . '</th><th>' . esc_html__( 'Post', 'optima-social' ) . '</th><th>' . esc_html__( 'Version', 'optima-social' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( array_reverse( $record ), 0, 15 ) as $line ) {
				echo '<tr><td>' . esc_html( self::when( (int) $line['at'] ) ) . '</td><td>' . esc_html( $kinds[ $line['kind'] ] ?? (string) $line['kind'] ) . '</td><td>' . esc_html( (string) $line['name'] ) . '</td><td>' . esc_html( (string) $line['title'] ) . '</td><td>' . esc_html( (string) $line['version'] ) . '</td></tr>';
			}
			echo '</tbody></table><p>';
			echo self::button( 'export', $mine, __( 'Download the whole record', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</p>';
		} else {
			echo '<p class="sh-note">' . esc_html__( 'Nothing yet.', 'optima-social' ) . '</p>';
		}
		echo '</section>';

		// Settings for this firm.
		echo '<details class="sh-box"' . ( ! $firm['sample'] && '' === $firm['ref'] ? ' open' : '' ) . '><summary class="sh-title">' . esc_html__( 'More options: this firm’s settings and on switch', 'optima-social' ) . '</summary>';
		if ( ! $firm['sample'] ) {
			self::form_open( 'firm_save', $mine );
			echo '<table class="form-table" role="presentation"><tbody>';
			echo '<tr><th scope="row"><label for="os-name">' . esc_html__( 'Name', 'optima-social' ) . '</label></th><td><input type="text" id="os-name" name="name" value="' . esc_attr( $firm['name'] ) . '" class="regular-text" required></td></tr>';
			echo '<tr><th scope="row"><label for="os-ref">' . esc_html__( 'Its id in the scheduling tool', 'optima-social' ) . '</label></th><td><input type="text" id="os-ref" name="ref" value="' . esc_attr( $firm['ref'] ) . '" class="regular-text"><p class="description">' . esc_html__( 'How the routine knows which posts are this firm’s. Letters, numbers, dots, dashes.', 'optima-social' ) . '</p></td></tr>';
			echo '<tr><th scope="row">' . esc_html__( 'Time to answer', 'optima-social' ) . '</th><td><label>' . esc_html__( 'Step 1:', 'optima-social' ) . ' <input type="number" name="hours1" min="1" max="720" value="' . esc_attr( (string) $firm['hours'][1] ) . '" class="small-text"></label> <label>' . esc_html__( 'Step 2:', 'optima-social' ) . ' <input type="number" name="hours2" min="1" max="720" value="' . esc_attr( (string) $firm['hours'][2] ) . '" class="small-text"></label> ' . esc_html__( 'hours', 'optima-social' ) . '<p class="description">' . esc_html__( 'Sets the look-by date and the reminder. A post never approves itself when the time runs out.', 'optima-social' ) . '</p></td></tr>';
			echo '<tr><th scope="row"><label for="os-second">' . esc_html__( 'Step 2 looks at', 'optima-social' ) . '</label></th><td><select id="os-second" name="second"><option value="all" ' . selected( $firm['second'], 'all', false ) . '>' . esc_html__( 'Every post', 'optima-social' ) . '</option><option value="some" ' . selected( $firm['second'], 'some', false ) . '>' . esc_html__( 'Only posts marked for a second look', 'optima-social' ) . '</option></select><p class="description">' . esc_html__( 'Only matters when someone is on step 2. With the second choice, a post is done after step 1 unless it is marked, here under Posts or by the routine.', 'optima-social' ) . '</p></td></tr>';
			echo '<tr><th scope="row"><label for="os-floor">' . esc_html__( 'Results line', 'optima-social' ) . '</label></th><td>$ <input type="text" id="os-floor" name="floor" value="' . esc_attr( $firm['floor'] ? number_format( $firm['floor'] ) : '' ) . '" class="regular-text" style="max-width:10em" inputmode="numeric"><p class="description">' . esc_html__( 'A request that names a result under this amount is flagged and never drafted. Leave empty for no line.', 'optima-social' ) . '</p></td></tr>';
			echo '<tr><th scope="row"><label for="os-recon">' . esc_html__( 'Recon address', 'optima-social' ) . '</label></th><td><input type="url" id="os-recon" name="recon" value="' . esc_attr( $firm['recon'] ) . '" class="regular-text" placeholder="https://"><p class="description">' . esc_html__( 'Shown on the results page as a link to the full numbers. Leave empty where Recon is not on.', 'optima-social' ) . '</p></td></tr>';
			echo '</tbody></table><p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'optima-social' ) . '</button></p></form>';

			echo '<h3>' . esc_html__( 'On switch', 'optima-social' ) . '</h3>';
			if ( $firm['on'] ) {
				echo '<p class="sh-note">' . esc_html__( 'On: this firm’s people can open their links and get the daily email.', 'optima-social' ) . '</p><p>';
				echo self::button( 'firm_off', $mine, __( 'Turn this firm off', 'optima-social' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '</p>';
			} else {
				self::form_open( 'firm_on', $mine );
				echo '<p class="sh-note">' . esc_html__( 'Off: nobody at the firm can open a link, and every email comes to us.', 'optima-social' ) . '</p>';
				echo '<p><label><input type="checkbox" name="ready" value="1"> ' . esc_html__( 'This work is ready to show. Let this firm’s people open their links and get email.', 'optima-social' ) . '</label></p>';
				echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Turn this firm on', 'optima-social' ) . '</button></p></form>';
			}
		}
		echo '<h3>' . esc_html__( 'Remove', 'optima-social' ) . '</h3><p class="sh-note">' . esc_html__( 'Removes the firm with its people, posts, requests, files and approval record. Download the record first.', 'optima-social' ) . '</p>';
		self::form_open( 'firm_delete', $mine );
		echo '<p><label><input type="checkbox" name="sure" value="1" required> ' . esc_html__( 'Yes, remove everything for this firm.', 'optima-social' ) . '</label> <button type="submit" class="button">' . esc_html__( 'Remove this firm', 'optima-social' ) . '</button></p></form>';
		echo '</details>';
	}

	/* ---- Doing things ------------------------------------------------- */

	public static function act(): void {
		if ( ! Optima_Social::operator() ) {
			wp_die( esc_html__( 'You do not have permission to change the Social Center.', 'optima-social' ), 403 );
		}
		check_admin_referer( self::ACTION );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is cleaned where it is used.
		$do   = sanitize_key( (string) ( $in['do'] ?? '' ) );
		$firm = absint( $in['firm'] ?? 0 );
		$id   = absint( $in['id'] ?? 0 );
		// phpcs:enable
		$done = 'saved';
		$back = $firm ? array( 'firm' => $firm ) : array();

		switch ( $do ) {
			case 'firm_add':
				$new = Optima_Social_Store::firm_save( 0, array( 'name' => (string) ( $in['name'] ?? '' ), 'on' => 0 ) );
				if ( $new ) {
					$back = array( 'firm' => $new );
				} else {
					$done = 'bad';
				}
				break;
			case 'firm_save':
				Optima_Social_Store::firm_save(
					$firm,
					array(
						'name'  => (string) ( $in['name'] ?? '' ),
						'ref'   => (string) ( $in['ref'] ?? '' ),
						'floor' => (string) ( $in['floor'] ?? '' ),
						'second' => sanitize_key( (string) ( $in['second'] ?? 'all' ) ),
						'recon' => (string) ( $in['recon'] ?? '' ),
						'hours' => array( 1 => (int) ( $in['hours1'] ?? 48 ), 2 => (int) ( $in['hours2'] ?? 48 ) ),
					)
				);
				Optima_Social_Store::rebalance( $firm );
				break;
			case 'firm_on':
				$f = Optima_Social_Store::firm( $firm );
				if ( empty( $in['ready'] ) || ! $f || $f['sample'] ) {
					$done = 'ready';
					break;
				}
				Optima_Social_Store::firm_save( $firm, array( 'on' => 1 ) );
				foreach ( Optima_Social_Store::people( $firm ) as $person ) {
					Optima_Social_Store::person_set( $person['id'], array( 'mailed' => '', 'told' => '' ) );
				}
				Optima_Social::log( 'updated', $firm, $f['name'], sprintf( 'Social Center: %s was turned on. Its people can open their links and get email.', $f['name'] ) );
				break;
			case 'firm_off':
				Optima_Social_Store::firm_save( $firm, array( 'on' => 0 ) );
				break;
			case 'firm_delete':
				if ( ! empty( $in['sure'] ) ) {
					Optima_Social_Store::firm_delete( $firm );
					$back = array();
				}
				break;
			case 'sample_make':
				$new  = Optima_Social_Sample::make();
				$back = $new ? array( 'firm' => $new ) : array();
				break;
			case 'sample_remove':
				Optima_Social_Sample::remove();
				$back = array();
				break;
			case 'person_add':
				if ( ! Optima_Social_Store::person_add( $firm, (string) ( $in['name'] ?? '' ), (string) ( $in['email'] ?? '' ), (int) ( $in['step'] ?? 1 ) ) ) {
					$done = 'bad';
				}
				break;
			case 'person_step':
			case 'person_off':
			case 'person_on':
			case 'person_relink':
			case 'person_delete':
			case 'mail_now':
				$person = Optima_Social_Store::person( $id );
				if ( ! $person || $person['firm'] !== $firm ) {
					$done = 'bad';
					break;
				}
				if ( 'person_step' === $do ) {
					Optima_Social_Store::person_set( $id, array( 'step' => 2 === (int) ( $in['step'] ?? 1 ) ? 2 : 1 ) );
				} elseif ( 'person_off' === $do || 'person_on' === $do ) {
					Optima_Social_Store::person_set( $id, array( 'off' => 'person_off' === $do ? 1 : 0 ) );
				} elseif ( 'person_relink' === $do ) {
					Optima_Social_Store::person_relink( $id );
				} elseif ( 'person_delete' === $do ) {
					Optima_Social_Store::person_delete( $id );
				} else {
					$f    = Optima_Social_Store::firm( $firm );
					$wait = $f ? Optima_Social_Mail::waiting( $f, $person ) : array();
					$done = 'nomail';
					if ( $f && $wait ) {
						list( $subject, $html ) = Optima_Social_Mail::daily( $f, $person, $wait );
						$done                   = Optima_Social_Mail::deliver( $f, $person, $subject, $html ) ? 'mailed' : 'nomail';
					}
				}
				break;
			case 'post_second':
				$post = Optima_Social_Store::post( $id );
				if ( ! $post || $post['firm'] !== $firm || ! Optima_Social_Store::post_second( $id, ! empty( $in['on'] ) ) ) {
					$done = 'bad';
				}
				break;
			case 'handled':
				$post = Optima_Social_Store::post( $id );
				if ( $post ) {
					Optima_Social_Store::post_set( $id, array( 'handled' => 1 ) );
				}
				break;
			case 'request_state':
				$state = sanitize_key( (string) ( $in['state'] ?? '' ) );
				if ( in_array( $state, array( 'new', 'working', 'closed' ), true ) ) {
					$set = array( 'state' => $state );
					if ( isset( $in['say'] ) ) {
						$set['say'] = sanitize_text_field( (string) $in['say'] );
					}
					Optima_Social_Store::request_set( $id, $set );
				}
				break;
			case 'request_answered':
				Optima_Social_Store::request_answered( $id );
				break;
			case 'settings':
				Optima_Social::save(
					array(
						'base'      => (string) ( $in['base'] ?? '' ),
						'notice'    => (string) ( $in['notice'] ?? '' ),
						'code'      => empty( $in['code'] ) ? 0 : 1,
						'mail_hour' => (int) ( $in['mail_hour'] ?? 8 ),
						'file_days' => (int) ( $in['file_days'] ?? 30 ),
						'max_mb'    => (int) ( $in['max_mb'] ?? 15 ),
					)
				);
				break;
			case 'key_new':
				set_transient( 'optima_social_key_' . get_current_user_id(), Optima_Social_Sync::new_key(), 300 );
				break;
			case 'key_revoke':
				Optima_Social_Sync::revoke();
				break;
			case 'export':
				self::export( $firm );
				break;
		}
		wp_safe_redirect( self::url( array_merge( $back, array( 'done' => $done ) ) ) );
		exit;
	}

	/** The whole approval record for a firm, as a file to keep. */
	private static function export( int $firm_id ): void {
		$firm = Optima_Social_Store::firm( $firm_id );
		if ( ! $firm ) {
			return;
		}
		$kinds = self::kinds();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="approval-record-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out  = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streams a download.
		$safe = static function ( $cell ): string {
			$cell = (string) $cell;
			return '' !== $cell && false !== strpos( "=+-@\t\r", $cell[0] ) ? "'" . $cell : $cell;
		};
		fputcsv( $out, array( 'When (site time)', 'What', 'Who', 'Email', 'Step', 'Post', 'Id in the scheduling tool', 'Version', 'Words and art checksum', 'Note' ) );
		foreach ( Optima_Social_Store::record( $firm_id ) as $line ) {
			fputcsv(
				$out,
				array_map(
					$safe,
					array(
						wp_date( 'Y-m-d H:i:s', (int) $line['at'] ),
						$kinds[ $line['kind'] ] ?? $line['kind'],
						$line['name'],
						$line['email'],
						$line['step'] ? $line['step'] : '',
						$line['title'],
						$line['ext'],
						$line['version'],
						$line['hash'],
						$line['note'],
					)
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
