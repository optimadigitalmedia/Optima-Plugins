<?php
/**
 * Optima -> Overview: the screen the Optima menu opens on (plugin-first rule 46).
 *
 * One screen an operator reads in a glance and leaves from, built for someone
 * who mostly comes in to run updates (Joy, 2026-12-09). Top to bottom: one
 * "Do this next" card (the Updates status line's next step, else the Inbox,
 * else the first open setup item, else "All good, nothing to do."); one small
 * grey status line (Updates linked only when the card is not Updates); a short setup checklist (Details, the
 * dashboards, the theme key, email, the site lock), hidden once it is done;
 * the dashboards that are linked, with one line counting the rest; and Find a
 * setting, every screen by menu item with each item's one-line hint and a
 * search box.
 *
 * Release 4 of the dashboard (2026-12-09) took off this screen: the three queue
 * lists (Updates, Inbox, Requests; each is one click away and counted in the
 * sentence) and the site facts row (theme, Build version, features, last
 * change and site lock all show on Optima tools, Updates).
 *
 * @package Optima_Build
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Hub_Overview {

	const PAGE = 'optima-overview';

	public static function boot(): void {
		// After Optima_Hub_Admin::menu (15): on a site without another Optima menu that is
		// where the Optima section itself is created, and a screen added before its parent
		// exists gets the wrong address (the top-level link then opens a 404).
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 16 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function menu(): void {
		add_submenu_page( Optima_Hub_Admin::parent(), __( 'Overview', 'optima-build' ), __( 'Overview', 'optima-build' ), Optima_Hub_Lock::VIEW, self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function assets( string $hook ): void {
		if ( false !== strpos( $hook, self::PAGE ) ) {
			Optima_Admin_UI::enqueue( OPTIMA_HUB_URL . 'assets/optima-admin.css' );
		}
	}

	/**
	 * An operator who signs in with no particular destination lands on Overview,
	 * not the WordPress Dashboard. A deep link (redirect_to) is left alone.
	 *
	 * @param string           $to        Where WordPress would send them.
	 * @param string           $requested What the login form asked for.
	 * @param WP_User|WP_Error $user      Who signed in.
	 */
	public static function login_redirect( $to, $requested, $user ) {
		// Everyone who can open Overview lands there, not on Profile or the WordPress Dashboard.
		// The site lock holds back edit_posts but keeps the view right, so ask for that.
		if ( ! $user instanceof WP_User || ! user_can( $user, Optima_Hub_Lock::VIEW ) ) {
			return $to;
		}
		$req   = untrailingslashit( (string) $requested );
		$plain = '' === $req || in_array( $req, array( untrailingslashit( admin_url() ), untrailingslashit( admin_url( 'index.php' ) ), untrailingslashit( admin_url( 'profile.php' ) ) ), true ) || untrailingslashit( (string) $to ) === untrailingslashit( admin_url( 'profile.php' ) );
		return $plain ? self::url() : $to;
	}

	/**
	 * The status line, from every check on Site health: good, warn or bad, the
	 * sentence, and the report's address. The WordPress Dashboard box shows it too.
	 *
	 * @return array{state:string, text:string, url:string}
	 */
	public static function status(): array {
		$checks = Optima_Hub_Health::every_check();
		$total  = count( $checks );
		$good   = count( array_filter( $checks, static fn( $c ) => 'good' === $c['state'] ) );
		$bad    = count( array_filter( $checks, static fn( $c ) => 'bad' === $c['state'] ) );
		if ( $good === $total ) {
			/* translators: %d: number of checks */
			$text  = sprintf( __( 'Site health: all %d checks pass.', 'optima-build' ), $total );
			$state = 'good';
		} elseif ( $bad ) {
			/* translators: 1: checks passed, 2: total, 3: checks to fix */
			$text  = sprintf( __( 'Site health: %1$d of %2$d checks pass, %3$d to fix.', 'optima-build' ), $good, $total, $bad );
			$state = 'bad';
		} else {
			/* translators: 1: checks passed, 2: total, 3: checks to look at */
			$text  = sprintf( __( 'Site health: %1$d of %2$d checks pass, %3$d to look at.', 'optima-build' ), $good, $total, $total - $good );
			$state = 'warn';
		}
		return array(
			'state' => $state,
			'text'  => $text,
			'url'   => Optima_Hub_Admin::url( 'health' ),
		);
	}

	/** The status line as markup: dot, sentence, link to the report. */
	public static function status_line(): void {
		$s = self::status();
		?>
		<div class="sh-status is-<?php echo esc_attr( $s['state'] ); ?>">
			<span class="sh-dot" aria-hidden="true"></span>
			<p class="sh-value"><?php echo esc_html( $s['text'] ); ?></p>
			<p class="sh-note"><a href="<?php echo esc_url( $s['url'] ); ?>"><?php esc_html_e( 'See the report', 'optima-build' ); ?> &rsaquo;</a></p>
		</div>
		<?php
	}

	/**
	 * Installed features with an update waiting, and the last version check.
	 *
	 * @return array{waiting:int, checked:int, rows:array<int, array{slug:string, name:string, from:string, to:string, test:bool}>}
	 */
	private static function versions(): array {
		$rows    = array();
		$checked = 0;
		foreach ( Optima_Hub_Catalog::features() as $slug => $f ) {
			$st = Optima_Hub_Features::status( $slug );
			if ( '' === $st['version'] ) {
				continue;
			}
			$checked = max( $checked, (int) $st['checked'] );
			if ( '' !== $st['update'] ) {
				$rows[] = array(
					'slug' => $slug,
					'name' => (string) ( $f['name'] ?? $slug ),
					'from' => $st['version'],
					'to'   => $st['update'],
					'test' => (bool) $st['test'],
				);
			}
		}
		return array(
			'waiting' => count( $rows ),
			'checked' => $checked,
			'rows'    => $rows,
		);
	}

	/**
	 * The doors out of this site. From the theme's setup file ("dashboards":
	 * { "recon", "analytics", "search_console", "business_profile", "host" },
	 * each an https address), plus the site's repo (the theme's Update URI) and
	 * the site itself. A dashboard the file does not name is not shown; a site
	 * does not get an empty tile for a tool it does not use.
	 *
	 * @return array<int, array{label:string, url:string, note:string}>
	 */
	public static function dashboards(): array {
		$file  = class_exists( 'Optima_Hub_Setup' ) ? (array) ( Optima_Hub_Setup::data()['dashboards'] ?? array() ) : array();
		$known = array(
			'recon'            => array( __( 'Recon', 'optima-build' ), __( 'Attribution and signed cases', 'optima-build' ) ),
			'analytics'        => array( __( 'Analytics', 'optima-build' ), __( 'GA4 property', 'optima-build' ) ),
			'search_console'   => array( __( 'Search Console', 'optima-build' ), __( 'Clicks, coverage, sitemaps', 'optima-build' ) ),
			'business_profile' => array( __( 'Business Profile', 'optima-build' ), __( 'Reviews, hours, posts on Google', 'optima-build' ) ),
			'host'             => array( __( 'Host', 'optima-build' ), __( 'Staging, cache, backups', 'optima-build' ) ),
		);
		$out = array();
		// Every tile, in the same order on every site; Overview shows only the linked ones and counts the rest.
		foreach ( $known as $key => $words ) {
			$url   = esc_url_raw( (string) ( $file[ $key ] ?? '' ), array( 'https' ) );
			$out[] = array( 'label' => $words[0], 'url' => $url, 'note' => '' !== $url ? $words[1] : __( 'Not linked yet', 'optima-build' ) );
		}
		$src   = class_exists( 'Optima_Hub_Themes' ) ? Optima_Hub_Themes::source() : null;
		$out[] = $src
			? array( 'label' => __( 'Repo', 'optima-build' ), 'url' => 'https://github.com/' . $src['repo'], 'note' => $src['repo'] )
			: array( 'label' => __( 'Repo', 'optima-build' ), 'url' => '', 'note' => __( 'Not linked yet', 'optima-build' ) );
		$out[] = array(
			'label' => __( 'The site', 'optima-build' ),
			'url'   => home_url( '/' ),
			'note'  => wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ?: home_url( '/' ),
		);
		return (array) apply_filters( 'optima_hub_dashboards', $out );
	}

	/**
	 * The setup checklist's facts: each item done or not, or null when it does
	 * not apply on this site (no theme repo, no Email screen).
	 *
	 * @return array{0:array,1:array} Facts, then where each item is done.
	 */
	private static function setup_facts( array $doors ): array {
		$biz     = Optima_Admin_UI::business();
		$src     = class_exists( 'Optima_Hub_Themes' ) ? Optima_Hub_Themes::source() : null;
		$updates = Optima_Hub_Admin::url( 'updates' );
		$mail    = class_exists( 'Optima_Hub_Mail' );
		$facts   = array(
			'details'    => '' !== trim( $biz['name'] ?? '' ) && '' !== trim( $biz['phone'] ?? '' ) && ( '' !== trim( $biz['street'] ?? '' ) || '' !== trim( $biz['city'] ?? '' ) ),
			'dashboards' => 0 === count( array_filter( $doors, static fn( $d ) => '' === $d['url'] ) ),
			'theme_key'  => $src ? '' !== Optima_Hub_Themes::token() : null,
			'email'      => $mail ? ( Optima_Hub_Mail::ready() && 'bad' !== ( Optima_Hub_Mail::check()['state'] ?? '' ) ) : null,
			'lock'       => 'on' === Optima_Hub_Lock::state(),
		);
		$urls    = array(
			'details'    => Optima_Admin_UI::details_url(),
			'dashboards' => $updates . '#sh-up-fill',
			'theme_key'  => $updates . '#sh-theme',
			'email'      => $mail ? Optima_Hub_Mail::url() : $updates,
			'lock'       => $updates . '#sh-lock',
		);
		return array( $facts, $urls );
	}

	public static function render(): void {
		if ( ! current_user_can( Optima_Hub_Lock::VIEW ) ) {
			return;
		}
		Optima_Hub_Features::ensure_fresh();
		$operator = Optima_Hub_Access::is_operator();
		$inbox    = Optima_Hub_Inbox::count();
		$v        = self::versions();
		$s        = self::status();
		$all      = self::dashboards();
		$doors    = array_values( array_filter( $all, static fn( $d ) => '' !== $d['url'] ) );
		list( $facts, $urls ) = self::setup_facts( $all );
		$list     = Optima_Hub_Glance::checklist( $facts, $urls );
		// Updates is for operators (rule 9), so only they get its next step.
		$next     = $operator ? Optima_Hub_Updates::next_step() : array();
		$card     = Optima_Hub_Glance::do_next( $next, $inbox, $list, Optima_Hub_Inbox::url() );
		$line     = Optima_Hub_Glance::sentence( $s['state'], $s['text'], $v['waiting'], $inbox );

		Optima_Admin_UI::open(
			__( 'Overview', 'optima-build' ),
			__( 'What needs doing now comes first. Everything else is one click away.', 'optima-build' )
		);
		self::notice();
		$note = Optima_Hub_Lock::waiting_note();
		if ( '' !== $note ) {
			echo '<p class="sh-note">' . esc_html( $note ) . '</p>';
		}
		?>
		<section class="sh-box sh-next is-<?php echo esc_attr( $card['state'] ); ?>" aria-labelledby="sh-next-head">
			<p class="sh-label"><?php esc_html_e( 'Do this next', 'optima-build' ); ?></p>
			<div class="sh-next-row">
				<?php echo Optima_Admin_UI::pill( 'good' === $card['state'] ? 'good' : ( 'bad' === $card['state'] ? 'bad' : 'warn' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pill(). ?>
				<div class="sh-next-text">
					<h2 id="sh-next-head"><?php echo esc_html( $card['head'] ); ?></h2>
					<?php if ( '' !== $card['detail'] ) : ?>
						<p><?php echo esc_html( $card['detail'] ); ?></p>
					<?php endif; ?>
				</div>
				<?php if ( '' !== $card['button'] && '' !== $card['url'] ) : ?>
					<a class="button button-primary button-hero" href="<?php echo esc_url( $card['url'] ); ?>"><?php echo esc_html( $card['button'] ); ?></a>
				<?php endif; ?>
			</div>
		</section>

		<?php
		// One small grey line under the card (Joy, 2026-12-09): the status and links. When
		// it was checked sits in the header strip (kit 1.11.0.0). Updates is linked here
		// only when the card is not already Updates.
		$updates_url = Optima_Hub_Admin::url( 'updates' );
		$card_is_up  = '' !== $card['url'] && 0 === strpos( $card['url'], strtok( $updates_url, '#' ) );
		?>
		<p class="sh-note sh-glance-small">
			<?php echo esc_html( $line ); ?>
			· <a href="<?php echo esc_url( $s['url'] ); ?>"><?php esc_html_e( 'Site health', 'optima-build' ); ?> &rsaquo;</a>
			· <a href="<?php echo esc_url( Optima_Hub_Inbox::url() ); ?>"><?php esc_html_e( 'Inbox', 'optima-build' ); ?> &rsaquo;</a>
			<?php if ( $operator && ! $card_is_up ) : ?>
				· <a href="<?php echo esc_url( $updates_url ); ?>"><?php esc_html_e( 'Updates', 'optima-build' ); ?><?php echo $v['waiting'] ? ' (' . esc_html( (string) $v['waiting'] ) . ')' : ''; ?> &rsaquo;</a>
			<?php endif; ?>
		</p>

		<?php if ( $list && ! Optima_Hub_Glance::complete( $list ) ) : ?>
			<?php $done = count( array_filter( $list, static fn( $row ) => $row['done'] ) ); ?>
			<section class="sh-box sh-setup">
				<h2><?php esc_html_e( 'Finish setting up', 'optima-build' ); ?></h2>
				<p class="sh-note">
					<?php
					/* translators: 1: items done, 2: items in the list */
					echo esc_html( sprintf( __( '%1$d of %2$d done. This list goes away once every item is done.', 'optima-build' ), $done, count( $list ) ) );
					?>
				</p>
				<ul class="sh-checklist">
					<?php foreach ( $list as $row ) : ?>
						<li class="<?php echo $row['done'] ? 'is-done' : 'is-open'; ?>">
							<span class="sh-check-mark" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php echo esc_html( $row['done'] ? __( 'Done:', 'optima-build' ) : __( 'To do:', 'optima-build' ) ); ?></span>
							<span class="sh-check-text"><?php echo esc_html( $row['label'] ); ?></span>
							<?php if ( ! $row['done'] && '' !== $row['url'] ) : ?>
								<a href="<?php echo esc_url( $row['url'] ); ?>"><?php esc_html_e( 'Do it', 'optima-build' ); ?> &rsaquo;</a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<?php if ( $doors ) : ?>
			<div class="sh-section-head"><p class="sh-label"><?php esc_html_e( 'Dashboards for this site', 'optima-build' ); ?></p></div>
			<div class="sh-grid sh-glance-doors">
				<?php foreach ( $doors as $door ) : ?>
					<a class="sh-box sh-link-card" href="<?php echo esc_url( $door['url'] ); ?>" target="_blank" rel="noopener">
						<h2><?php echo esc_html( $door['label'] ); ?></h2>
						<p><?php echo esc_html( $door['note'] ); ?></p>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php $unlinked = Optima_Hub_Glance::unlinked( count( $all ) - count( $doors ) ); ?>
		<?php if ( '' !== $unlinked ) : ?>
			<p class="sh-note sh-unlinked">
				<?php echo esc_html( $unlinked ); ?>
				<?php if ( $operator ) : ?>
					<a href="<?php echo esc_url( $urls['dashboards'] ); ?>"><?php esc_html_e( 'Link them', 'optima-build' ); ?> &rsaquo;</a>
					<span><?php esc_html_e( '(add their addresses to the theme\'s setup file, under dashboards, then refill blank fields)', 'optima-build' ); ?></span>
				<?php endif; ?>
			</p>
		<?php endif; ?>

		<?php self::finder(); ?>
		<?php
		Optima_Admin_UI::close();
	}

	/**
	 * Find a setting: every screen this person can open, by menu item, with each
	 * item's one-line hint, and a search box that hides what does not match
	 * (plugin-first rule 49, Joy 2026-12-09). Plain script, no library.
	 */
	private static function finder(): void {
		$dir = Optima_Admin_UI::directory();
		if ( ! $dir ) {
			return;
		}
		?>
		<section class="sh-box sh-dir" aria-labelledby="sh-dir-head">
			<h2 id="sh-dir-head"><?php esc_html_e( 'Find a setting', 'optima-build' ); ?></h2>
			<p class="sh-note"><?php esc_html_e( 'Every screen, by where it sits in the menu. Type a word to narrow the list.', 'optima-build' ); ?></p>
			<label class="screen-reader-text" for="sh-dir-q"><?php esc_html_e( 'Find a setting', 'optima-build' ); ?></label>
			<input type="search" id="sh-dir-q" class="sh-dir-q" placeholder="<?php esc_attr_e( 'For example: hours, phone, reviews, redirects', 'optima-build' ); ?>" autocomplete="off">
			<div class="sh-dir-groups">
				<?php foreach ( $dir as $group ) : ?>
					<div class="sh-dir-group" data-words="<?php echo esc_attr( strtolower( $group['label'] . ' ' . $group['hint'] ) ); ?>">
						<h3><?php echo esc_html( $group['label'] ); ?></h3>
						<?php if ( '' !== $group['hint'] ) : ?>
							<p class="sh-note"><?php echo esc_html( $group['hint'] ); ?></p>
						<?php endif; ?>
						<ul>
							<?php foreach ( $group['screens'] as $screen ) : ?>
								<li><a href="<?php echo esc_url( $screen['url'] ); ?>"><?php echo esc_html( $screen['label'] ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
			<p class="sh-note sh-dir-none" hidden><?php esc_html_e( 'Nothing matches. Try another word, or the Find box at the top.', 'optima-build' ); ?></p>
		</section>
		<script>
		( function () {
			var box = document.getElementById( 'sh-dir-q' );
			if ( ! box ) { return; }
			var groups = document.querySelectorAll( '.sh-dir-group' );
			var none = document.querySelector( '.sh-dir-none' );
			box.addEventListener( 'input', function () {
				var q = box.value.trim().toLowerCase();
				var shown = 0;
				groups.forEach( function ( g ) {
					var whole = q && g.getAttribute( 'data-words' ).indexOf( q ) !== -1;
					var any = false;
					g.querySelectorAll( 'li' ).forEach( function ( li ) {
						var hit = ! q || whole || li.textContent.toLowerCase().indexOf( q ) !== -1;
						li.hidden = ! hit;
						any = any || hit;
					} );
					g.hidden = ! any;
					shown += any ? 1 : 0;
				} );
				none.hidden = shown > 0;
			} );
		} )();
		</script>
		<?php
	}

	/** The one-time message after an action that returns here. */
	private static function notice(): void {
		$key    = 'optima_hub_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( is_array( $notice ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ), esc_html( $notice['message'] ) );
		}
	}
}
