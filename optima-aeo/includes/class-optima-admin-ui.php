<?php
/**
 * Optima admin kit: the shared frame for every Optima screen in the dashboard.
 *
 * Every Optima plugin (and the Optima theme) ships an identical copy of this
 * file and of assets/optima-admin.css. The class sits inside a conditional so
 * only the first copy is declared, the same way as the shared updater; CI
 * checks the copies match tools/admin-kit/.
 *
 *   Optima_Admin_UI::enqueue( plugins_url( 'assets/optima-admin.css', __FILE__ ) );
 *   Optima_Admin_UI::open( 'AI search', 'One-line description of the screen.' );
 *   ... screen content in .sh-box sections ...
 *   Optima_Admin_UI::close();
 *
 * open() prints the page header strip (kit 1.11.0.0, the Recon look, Sean via
 * Joy 2026-12-15): on the left the group as a small mono eyebrow, the title and
 * one lede; on the right the client's logo and name, one small mono line (the
 * optima_admin_head_meta filter, e.g. "Last checked 5 minutes ago") and the
 * Find box that opens the WordPress Command Palette; along its foot one row
 * of tabs: the open group's screens, read live from WordPress's own menu.
 * WordPress stays WordPress (plugin-first rule 56): the kit styles only what
 * sits inside .sh or under the optima-screen body class, and never WordPress's
 * own fields, checkboxes, selects or button shapes. The WordPress sidebar is the
 * only group navigation (plugin-first rule 49; release 2); no screen repeats
 * the eight groups (Overview, People, Your business, Content, Search and AI,
 * Site health, Inbox, Optima tools). Optima tools is for operators only: its
 * sidebar link sits under an "Optima team" label, and on its own screens the
 * group's screens are a list on the left instead of a tab row (kit 1.9.0.0,
 * the upstream tools layout). Each screen's group comes from its address in
 * SCREENS, so a label change never moves a screen; a new screen is added to
 * SCREENS (tools/uniform-check.sh fails until it is), and the
 * optima_admin_nav_group filter can still move one.
 *
 * Kit 1.11.0.0 (Joy, 2026-12-09): each group has a one-line hint (HINTS) under
 * the lede of its screens and in Find a setting on Overview (directory()); a
 * feature with several screens (Events, Members, Partners: FAMILY) shows one
 * tab in its group and its own small row; Optima tools' list sits under small
 * headings (BUILD_SECTIONS).
 *
 * The Optima sidebar menu shows one link per group, named after the group, so
 * the sidebar and the screen use the same words. The other screens stay
 * registered and reachable and are hidden from the sidebar only.
 * Plugins add a short live hint to their pill with the optima_admin_nav_hint
 * filter (slug, e.g. "5 on" or "5 of 7"). A screen hidden from the sidebar
 * passes the slug it belongs under as $nav, so its pill still lights up.
 *
 * Branding follows the Site Build hub: the Optima arrow and sign-off show unless
 * a site defines OPTIMA_HUB_BRAND as false in wp-config.php (white-label).
 *
 * @package Optima_Admin_Kit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Optima_Admin_UI', false ) ) :

	final class Optima_Admin_UI {

		const VERSION = '1.11.0.0';

		/** Show the Optima mark and sign-off. */
		public static function branded(): bool {
			return ! defined( 'OPTIMA_HUB_BRAND' ) || OPTIMA_HUB_BRAND;
		}

		/**
		 * Load the kit stylesheet once. When this class came from a plugin, use the
		 * stylesheet beside it, so the CSS always matches the markup even if an
		 * older copy (in a theme, say) is the one asking.
		 */
		public static function enqueue( string $url ): void {
			self::$kit = true;
			if ( wp_style_is( 'optima-admin-kit', 'enqueued' ) ) {
				return;
			}
			$own = dirname( __DIR__ ) . '/assets/optima-admin.css';
			if ( defined( 'WP_PLUGIN_DIR' ) && is_readable( $own ) && 0 === strpos( wp_normalize_path( $own ), wp_normalize_path( WP_PLUGIN_DIR ) ) ) {
				$url = plugins_url( 'assets/optima-admin.css', __DIR__ );
			}
			wp_enqueue_style( 'optima-admin-kit', $url, array(), self::VERSION );
			// The Find box opens WordPress's own Command Palette (6.3+); on an older
			// WordPress the script is not registered and the box hides itself.
			if ( wp_script_is( 'wp-commands', 'registered' ) ) {
				wp_enqueue_script( 'wp-commands' );
				wp_enqueue_style( 'wp-commands' );
			}
			add_action( 'admin_print_footer_scripts', array( __CLASS__, 'find_script' ), 20 );
			add_action( 'admin_print_footer_scripts', array( __CLASS__, 'nav_script' ), 20 );
		}

		/** @var bool The tab-row script already printed. */
		private static $nav_js = false;

		/**
		 * The tab row on a narrow screen scrolls sideways; this marks a row that has
		 * more tabs out of view (the CSS fades that edge) and brings the open tab
		 * into view.
		 */
		public static function nav_script(): void {
			if ( self::$nav_js ) {
				return;
			}
			self::$nav_js = true;
			?>
			<script>
			( function () {
				document.querySelectorAll( '.sh-nav-sub' ).forEach( function ( row ) {
					var mark = function () {
						var more = row.scrollWidth > row.clientWidth + 2;
						row.classList.toggle( 'is-more-right', more && row.scrollLeft + row.clientWidth < row.scrollWidth - 2 );
						row.classList.toggle( 'is-more-left', more && row.scrollLeft > 2 );
					};
					var on = row.querySelector( '.is-active' );
					if ( on && row.scrollWidth > row.clientWidth ) { row.scrollLeft = Math.max( 0, on.offsetLeft - 24 ); }
					row.addEventListener( 'scroll', mark, { passive: true } );
					window.addEventListener( 'resize', mark );
					mark();
				} );
			} )();
			</script>
			<?php
		}

		/** The few lines behind the Find box, printed once. */
		public static function find_script(): void {
			static $done = false;
			if ( $done ) {
				return;
			}
			$done = true;
			?>
			<script>
			( function () {
				var box = document.querySelector( '.sh-find' );
				if ( ! box ) { return; }
				var open = window.wp && wp.data && wp.data.dispatch && wp.data.select && wp.data.select( 'core/commands' ) ? function () { wp.data.dispatch( 'core/commands' ).open(); } : null;
				if ( ! open ) { box.hidden = true; return; }
				var kbd = box.querySelector( 'kbd' );
				if ( kbd && ! /Mac|iPhone|iPad/.test( navigator.platform || navigator.userAgent ) ) { kbd.textContent = 'Ctrl K'; }
				box.addEventListener( 'click', open );
				document.addEventListener( 'keydown', function ( e ) {
					if ( ( e.metaKey || e.ctrlKey ) && 'k' === e.key.toLowerCase() && ! e.defaultPrevented ) { e.preventDefault(); open(); }
				} );
			} )();
			</script>
			<?php
		}

		/**
		 * Open a screen: the header strip (eyebrow, title, lede; whose site, one
		 * small line, Find) with the open group's tabs along its foot.
		 *
		 * @param string $title   Screen name, e.g. "AI search".
		 * @param string $lede    One or two sentences on what the screen is for.
		 * @param string $section Eyebrow, for a screen outside the Optima menu; inside it the group's name.
		 * @param string $nav     Sidebar slug to highlight, for a screen not in the sidebar itself.
		 */
		public static function open( string $title, string $lede = '', string $section = '', string $nav = '' ): void {
			$brand = self::branded() ? 'Optima' : 'Site Build';
			// Inside the Optima menu the eyebrow names the screen's group, the word the sidebar shows.
			$group = self::screen_group( $nav );
			if ( '' !== $group ) {
				$section = self::label( $group );
			}
			// Optima tools lists its screens on the left, as the upstream tools screens do
			// (kit 1.9.0.0). The list is drawn first so it can sit beside the title.
			$side = '';
			if ( 'build' === $group && ! self::$nav_printed ) {
				ob_start();
				self::nav( $nav, true );
				$side = (string) ob_get_clean();
			}
			echo '<div class="wrap sh' . ( '' !== $side ? ' has-side' : '' ) . ( self::branded() ? ' is-optima' : '' ) . '">';
			// The eyebrow names the screen's group, the word the sidebar shows. A group's
			// home screen (Overview, People, Site health, Inbox) is titled with the group's
			// own name, so there the eyebrow names the dashboard instead.
			$eyebrow = '' !== $section ? $section : $title;
			if ( 0 === strcasecmp( $eyebrow, $title ) ) {
				$eyebrow = $brand;
			}
			self::strip( $eyebrow, $title, $lede, $group, '' === $side ? $nav : null );
			echo $side; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed by nav(), escaped there.
			// WordPress moves admin notices right after this line; a success notice lands
			// here, above the Messages fold, so the result of what was just done shows.
			echo '<hr class="wp-header-end" style="display:none">';
			self::messages();
		}

		/**
		 * The page header strip (kit 1.11.0.0, the Recon look; Sean via Joy,
		 * 2026-12-15). One white band with a hairline under it: left, the eyebrow
		 * (with the official Optima logo, small, on a branded site), the title, one
		 * lede and the group's one-line hint; right, whose site this is, one small
		 * mono line and the Find box; along its foot the group's tab row. It
		 * replaces the navy band of kit 1.10.0.0.
		 *
		 * @param string      $eyebrow The group's name (or the dashboard's, on a group's home screen).
		 * @param string      $title   Screen title.
		 * @param string      $lede    One line on what the screen is for.
		 * @param string      $group   Group key, for the hint.
		 * @param string|null $nav     Sidebar slug for the tab row; null prints no tab row.
		 */
		private static function strip( string $eyebrow, string $title, string $lede, string $group, ?string $nav ): void {
			echo '<div class="sh-strip">';
			echo '<header class="sh-head">';
			echo '<div class="sh-head-main">';
			echo '<p class="sh-eyebrow">';
			if ( self::branded() ) {
				echo '<span class="sh-brand" role="img" aria-label="Optima"></span>';
			}
			// Beside the logo, the word "Optima" would only repeat it.
			if ( ! self::branded() || 'Optima' !== $eyebrow ) {
				echo '<span>' . esc_html( $eyebrow ) . '</span>';
			}
			echo '</p>';
			echo '<h1>' . esc_html( $title ) . '</h1>';
			if ( '' !== $lede ) {
				echo '<p class="sh-lede">' . esc_html( $lede ) . '</p>';
			}
			self::group_hint( $group );
			echo '</div>';
			echo '<div class="sh-head-side">';
			self::lockup();
			$meta = trim( (string) apply_filters( 'optima_admin_head_meta', '' ) );
			if ( '' !== $meta ) {
				echo '<p class="sh-head-meta">' . esc_html( $meta ) . '</p>';
			}
			self::finder();
			echo '</div>';
			echo '</header>';
			if ( null !== $nav && ! self::$nav_printed ) {
				self::nav( $nav );
			}
			echo '</div>';
		}

		/**
		 * A status pill: green for good, gold for caution (gold fill, dark text, for
		 * contrast), red for a fix, grey for off. The word defaults to the state's.
		 *
		 * @param string $state good, warn, bad or off.
		 * @param string $word  The pill's word; '' for the state's own.
		 */
		public static function pill( string $state, string $word = '' ): string {
			$words = array(
				'good' => 'All good',
				'warn' => 'Needs you',
				'bad'  => 'Fix',
				'off'  => 'Off',
			);
			$state = isset( $words[ $state ] ) ? $state : 'off';
			return '<span class="sh-pill is-' . esc_attr( $state ) . '">' . esc_html( '' !== $word ? $word : $words[ $state ] ) . '</span>';
		}

		/** @var bool The Messages fold already printed. */
		private static $msgs = false;

		/**
		 * The Messages fold (kit 1.11.0.0, Joy 2026-12-15): every notice printed above
		 * an Optima screen (another plugin's, Optima Core's staging notice, WordPress's
		 * own) goes into one closed "Messages (N)" fold under the title. A success
		 * notice (what the person just did, for example "Updated") stays in view, and
		 * so does anything the screen prints itself. An error puts a red dot and
		 * "1 needs a look" on the fold. The script runs right here, so the notices
		 * (printed before the screen) are already on the page and never flash; it
		 * runs once more after WordPress's own script, for a notice added late.
		 * Without JavaScript the notices stay where WordPress puts them.
		 */
		private static function messages(): void {
			if ( self::$msgs ) {
				return;
			}
			self::$msgs = true;
			echo '<details class="sh-msgs" id="sh-msgs" hidden><summary>'
				. '<span class="sh-msgs-title">Messages (<span class="sh-msgs-n">0</span>)</span>'
				. '<span class="sh-msgs-flag" hidden><span class="sh-msgs-dot" aria-hidden="true"></span><span class="sh-msgs-flag-text"></span></span>'
				. '</summary><div class="sh-msgs-list"></div></details>';
			?>
			<script>
			( function () {
				var fold = document.getElementById( 'sh-msgs' );
				if ( ! fold ) { return; }
				var list = fold.querySelector( '.sh-msgs-list' );
				var has  = function ( n, c ) { return n.classList.contains( c ); };
				var bad  = function ( n ) { return has( n, 'notice-error' ) || has( n, 'error' ); };
				var stay = function ( n ) { return has( n, 'notice-success' ) || ( has( n, 'updated' ) && ! /notice-(warning|error|info)/.test( n.className ) ); };
				var count = function () {
					var all = list.querySelectorAll( ':scope > div' ), errs = 0, i;
					for ( i = 0; i < all.length; i++ ) { errs += bad( all[ i ] ) ? 1 : 0; }
					fold.hidden = ! all.length;
					fold.classList.toggle( 'has-error', errs > 0 );
					fold.querySelector( '.sh-msgs-n' ).textContent = all.length;
					fold.querySelector( '.sh-msgs-flag' ).hidden = ! errs;
					fold.querySelector( '.sh-msgs-flag-text' ).textContent = errs + ( 1 === errs ? ' needs a look' : ' need a look' );
				};
				var gather = function () {
					document.querySelectorAll( '#wpbody-content > div.notice, #wpbody-content > div.updated, #wpbody-content > div.error, #wpbody-content > div.update-nag' ).forEach( function ( n ) {
						if ( has( n, 'hidden' ) || stay( n ) ) { return; }
						n.classList.add( 'inline' ); // WordPress's script leaves an inline notice where it is.
						list.appendChild( n );
					} );
					count();
				};
				gather();
				var later = function () { setTimeout( gather, 0 ); };
				if ( window.jQuery ) { window.jQuery( later ); } else { document.addEventListener( 'DOMContentLoaded', later ); }
				list.addEventListener( 'click', function ( e ) {
					if ( e.target.closest && e.target.closest( '.notice-dismiss' ) ) { setTimeout( count, 400 ); }
				} );
			} )();
			</script>
			<?php
		}

		/** The group's one-line hint under the lede: what is in this menu item. */
		private static function group_hint( string $group ): void {
			if ( '' === $group || '' === self::hint( $group ) ) {
				return;
			}
			echo '<p class="sh-group-hint"><strong>' . esc_html( self::label( $group ) ) . ':</strong> ' . esc_html( self::hint( $group ) ) . '</p>';
		}

		/** The Find box: one place to jump to any screen, through the Command Palette. */
		private static function finder(): void {
			echo '<button type="button" class="sh-find" aria-label="Find a screen or setting">';
			echo '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="20" y1="20" x2="16.5" y2="16.5"></line></svg>';
			echo '<span>Find anything: a screen, a setting, a page</span>';
			echo '<kbd aria-hidden="true">&#8984;K</kbd>';
			echo '</button>';
		}

		/**
		 * The client's logo beside the Optima mark, top right of every screen,
		 * so it is plain whose site this is. Logo order: the optima_admin_client_logo
		 * filter, the theme's custom logo, the Site Icon; with none, the site name.
		 */
		private static function lockup(): void {
			$name = trim( (string) preg_split( '/\s+[|\x{2013}\x{2014}-]\s+/u', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) )[0] );
			$logo = (string) apply_filters( 'optima_admin_client_logo', '' );
			if ( '' === $logo ) {
				$id   = (int) get_theme_mod( 'custom_logo' );
				$logo = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
			}
			if ( '' === $logo && function_exists( 'get_site_icon_url' ) ) {
				$logo = (string) get_site_icon_url( 128 );
			}
			echo '<div class="sh-lockup">';
			echo '<a class="sh-client" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener" title="' . esc_attr( $name ) . '">';
			if ( '' !== $logo ) {
				echo '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '">';
			}
			echo '<span class="sh-client-name">' . esc_html( $name ) . '</span></a>';
			echo '</div>';
		}

		/** The eight groups of the Optima menu, in the order they show (plugin-first rule 9). */
		const GROUPS = array(
			'overview' => 'Overview',
			'people'   => 'People',
			'business' => 'Your business',
			'content'  => 'Content',
			'search'   => 'Search and AI',
			'health'   => 'Site health',
			'inbox'    => 'Inbox',
			'build'    => 'Optima tools',
		);

		/**
		 * A group's name on this site. The key stays "build" so filters and
		 * SCREENS keep working; a white-label site (OPTIMA_HUB_BRAND false)
		 * reads "Build tools", since its dashboard never names Optima.
		 */
		public static function label( string $group ): string {
			if ( 'build' === $group && ! self::branded() ) {
				return 'Build tools';
			}
			return self::GROUPS[ $group ] ?? '';
		}

		/** The operators-only label above Optima tools in the sidebar. */
		public static function team_label(): string {
			return self::branded() ? 'Optima team' : 'Web team';
		}

		/**
		 * Every Optima screen, by address, in the group it belongs to. Inside a
		 * group, the sidebar order decides which screen the group's link opens.
		 * An address ending in * covers every address that starts with the rest.
		 * tools/uniform-check.sh fails when a screen is not listed here.
		 */
		const SCREENS = array(
			'overview' => array( 'optima-overview' ),
			'people'   => array(
				'optima-team',
				'edit.php?post_type=optima_team',
				'optima-cards',
				// Members and Partners fold under People (admin kit 1.11.0.0, Joy 2026-12-09).
				'optima-members',
				'optima-members-members',
				'edit.php?post_type=optima_invitation',
				'optima-members-settings',
				'optima-partners',
				'edit.php?post_type=optima_partner',
				'post-new.php?post_type=optima_partner',
				'optima-partners-settings',
			),
			'business' => array(
				'optima',
				'optima&tab=business',
				'optima-hours',
				'optima-contact',
				'optima-results',
				'edit.php?post_type=optima_result',
				'optima-reviews-settings',
				'edit.php?post_type=optima_review',
				'optima-reviews-ask',
				'optima-chat',
			),
			'content'  => array(
				'optima-pages',
				'edit.php?post_type=testimonial',
				'edit.php?post_type=faq',
				'optima&tab=sync',
				'optima-redirects',
				'optima-optimize',
				'optima-optimize-sweep',
				'optima-law-disclaimers',
				'optima&tab=policies',
				// Events folds under Content (admin kit 1.11.0.0, Joy 2026-12-09).
				'optima-events',
				'edit.php?post_type=optima_event',
				'edit.php?post_type=optima_session',
				'edit.php?post_type=optima_speaker',
				'edit.php?post_type=optima_vendor',
				'optima-events-signups',
				'optima-events-volunteers',
				'edit-tags.php?taxonomy=optima_topic&post_type=optima_speaker',
				'edit-tags.php?taxonomy=optima_region&post_type=optima_event',
				'optima-events-settings',
			),
			'search'   => array( 'optima&tab=seo', 'optima-ai-search', 'optima-analytics' ),
			'health'   => array(
				'site-build-features&tab=health',
				'site-build&tab=health',
				'optima&tab=dashboard',
				'site-build-robots',
				'optima&tab=protect',
				'optima-forms-guard',
				'optima-accessibility',
			),
			'inbox'    => array(
				'optima-inbox',
				'site-build-features&tab=requests',
				'site-build&tab=requests',
				'edit.php?post_type=optima_chat_q',
				'optima-reviews-inbox',
				'optima-law-approvals',
				'optima-law-reviews',
				'optima&tab=changes',
			),
			'build'    => array(
				'site-build-features&tab=updates',
				'site-build&tab=updates',
				'site-build-features',
				'site-build-features&tab=features',
				'site-build',
				'site-build&tab=features',
				'optima-design',
				'optima-mail',
				'optima-build',
				'optima-content-updates',
				'optima-law-entries',
				'optima-events-crm',
				'optima-sitecheck',
				'edit.php?post_type=optima_sitecheck',
				'optima-events-import',
				'optima-members-import',
			),
			// Settings tabs a theme adds to Optima Core (companion settings groups) are the client's facts.
			'_more'    => array( 'business' => 'optima&tab=*' ),
		);

		/**
		 * One line per group: what is in it, in plain words. Shown at the top of
		 * each of the group's screens and in Find a setting on Overview (plugin-first
		 * rule 49, Joy 2026-12-09).
		 */
		const HINTS = array(
			'overview' => 'What needs doing now, and a way to find any setting.',
			'people'   => 'Everyone on the site: team profiles, digital cards, members and partners.',
			'business' => 'The firm\'s facts and how visitors reach it: details, hours, call buttons, results, reviews and chat.',
			'content'  => 'The words and pages on the site: page copy, redirects, images, legal pages and events.',
			'search'   => 'How Google and AI tools find the site and describe it.',
			'health'   => 'Is the site working: the checks, spam protection and accessibility.',
			'inbox'    => 'Everything waiting on a person: requests, questions, new reviews, approvals and site edits.',
			'build'    => 'For the web team: updates, features, setup and data.',
		);

		/** A group's one-line hint, '' for none. */
		public static function hint( string $group ): string {
			return self::HINTS[ $group ] ?? '';
		}

		/**
		 * Optima tools' list, in small headings (Joy, 2026-12-09): screen => heading.
		 * A screen not listed here sits under the last heading.
		 */
		const BUILD_SECTIONS = array(
			'site-build-features&tab=updates'  => 'Keep it updated',
			'site-build&tab=updates'           => 'Keep it updated',
			'site-build-features'              => 'Keep it updated',
			'site-build-features&tab=features' => 'Keep it updated',
			'site-build'                       => 'Keep it updated',
			'site-build&tab=features'          => 'Keep it updated',
			'optima-design'                    => 'Set up',
			'optima-mail'                      => 'Set up',
			'optima-build'                     => 'Set up',
			'optima-content-updates'           => 'Set up',
			'optima-law-entries'               => 'Data',
			'optima-events-crm'                => 'Data',
			'optima-sitecheck'                 => 'Data',
			'optima-events-import'             => 'Data',
			'optima-members-import'            => 'Data',
		);

		/**
		 * A feature with several screens of its own (Events, Members, Partners): the
		 * group's tab row shows only its first screen, and on any of them a second,
		 * smaller row lists the feature's screens. child => the feature's first screen.
		 */
		const FAMILY = array(
			'edit.php?post_type=optima_event'                              => 'optima-events',
			'edit.php?post_type=optima_session'                            => 'optima-events',
			'edit.php?post_type=optima_speaker'                            => 'optima-events',
			'edit.php?post_type=optima_vendor'                             => 'optima-events',
			'optima-events-signups'                                        => 'optima-events',
			'optima-events-volunteers'                                     => 'optima-events',
			'edit-tags.php?taxonomy=optima_topic&post_type=optima_speaker' => 'optima-events',
			'edit-tags.php?taxonomy=optima_region&post_type=optima_event'  => 'optima-events',
			'optima-events-settings'                                       => 'optima-events',
			'optima-members-members'                                       => 'optima-members',
			'edit.php?post_type=optima_invitation'                         => 'optima-members',
			'optima-members-settings'                                      => 'optima-members',
			'edit.php?post_type=optima_partner'                            => 'optima-partners',
			'post-new.php?post_type=optima_partner'                        => 'optima-partners',
			'optima-partners-settings'                                     => 'optima-partners',
		);

		/**
		 * WordPress list screens that get the kit's head (top bar, title, lede, tab
		 * row) instead of WordPress's own title: title => lede. The title is the
		 * screen's tab name (rule 44).
		 */
		const LISTS = array(
			'edit.php?post_type=optima_team'   => array( 'Profiles', 'One profile per person. Each one feeds the team page, the bio page, bylines, case results and the digital card.' ),
			'edit.php?post_type=optima_result' => array( 'Case results', 'Every result, one row each, with its amount and year. The disclaimer and the display settings are on Case results.' ),
			'edit.php?post_type=optima_review' => array( 'Reviews', 'Every review on the site and every one kept back. Platforms, Ask for reviews and the display settings are on Reviews settings.' ),
			'edit.php?post_type=optima_chat_q' => array( 'Unanswered chat questions', 'Questions the chat could not answer, newest first. Answer one and the chat knows it next time.' ),
			'edit.php?post_type=testimonial'   => array( 'Testimonials', 'Quotes from clients, shown where the theme places them.' ),
			'edit.php?post_type=faq'           => array( 'FAQs', 'Questions and answers. They feed the FAQ blocks and the FAQ schema.' ),
		);

		/** Optima sidebar menus the kit tidies. */
		const MENUS = array( 'optima-build', 'recon-build', 'site-build', 'optima' );

		/** An Optima menu with more screens than this shows one sidebar link per group. */
		const COMPACT_AFTER = 1;

		/** @var array<string,string> Original sidebar label per slug, for the section nav. */
		private static $labels = array();

		/** @var array<string,string> Slug => the slug of its group's sidebar link. */
		private static $leaders = array();

		/** @var array<string,string> Group => [menu, slug of its sidebar link], for screens with no menu entry. */
		private static $group_links = array();

		/** @var bool A Optima screen loaded the kit styles (it prints its own nav). */
		private static $kit = false;

		/** @var bool The section nav already printed on this screen. */
		private static $nav_printed = false;

		/** @var string Sidebar slug of a plain WordPress screen that gets the nav on top. */
		private static $screen_slug = '';

		/**
		 * Shorten the Optima sidebar menu to one link per group (Overview, People, Your
		 * business, Content, Search and AI, Site health, Inbox, Optima tools). Every screen stays registered and
		 * reachable; the others are hidden from the sidebar only, and the
		 * section nav on each screen leads to them. The Optima tools link carries the
		 * "Optima team" label above it; only operators see the group at all.
		 */
		public static function compact_menu(): void {
			global $submenu;
			foreach ( self::MENUS as $parent ) {
				if ( empty( $submenu[ $parent ] ) || count( $submenu[ $parent ] ) <= self::COMPACT_AFTER ) {
					continue;
				}
				// Same order as the section nav: group by group, sidebar order inside each.
				$order = array_flip( array_keys( self::GROUPS ) );
				$keyed = array();
				foreach ( array_values( $submenu[ $parent ] ) as $i => $item ) {
					$keyed[] = array( $order[ self::group( (string) ( $item[2] ?? '' ), self::clean( (string) ( $item[0] ?? '' ) ) ) ], $i, $item );
				}
				usort( $keyed, static fn( $x, $y ) => $x[0] <=> $y[0] ?: $x[1] <=> $y[1] );
				$submenu[ $parent ] = array_column( $keyed, 2 ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering only.
				$lead   = array(); // group => index of its sidebar link.
				$bubble = array(); // group => count bubble: the group link's own, else the first in the group.
				foreach ( $submenu[ $parent ] as $i => $item ) {
					$slug  = (string) ( $item[2] ?? '' );
					$raw   = (string) ( $item[0] ?? '' );
					$label = self::clean( $raw );
					$group = self::group( $slug, $label );
					self::$labels[ $slug ] = $label;
					$leads = ! isset( $lead[ $group ] ) && ! isset( self::ALIASES[ $slug ] ) && current_user_can( (string) ( $item[1] ?? 'manage_options' ) );
					if ( ( $leads || ! isset( $bubble[ $group ] ) ) && preg_match( '#<span[^>]*class="[^"]*(update-plugins|awaiting-mod|count)[^"]*"[^>]*>.*?</span>(\s*</span>)?#s', $raw, $m ) ) {
						$bubble[ $group ] = ' ' . $m[0];
					}
					if ( $leads ) {
						$lead[ $group ] = $i;
					}
				}
				foreach ( $submenu[ $parent ] as $i => $item ) {
					$slug  = (string) ( $item[2] ?? '' );
					$group = self::group( $slug, self::$labels[ $slug ] );
					if ( ! isset( $lead[ $group ] ) ) {
						continue;
					}
					$item[3] = $item[3] ?? self::$labels[ $slug ];
					if ( $lead[ $group ] === $i ) {
						$item[0] = esc_html( self::label( $group ) ) . ( $bubble[ $group ] ?? '' );
						if ( 'build' === $group ) {
							$item[4] = trim( ( $item[4] ?? '' ) . ' sh-menu-team' ); // The "Optima team" label above it.
						}
					} else {
						$item[4] = trim( ( $item[4] ?? '' ) . ' sh-menu-hidden' );
					}
					self::$leaders[ $slug ] = (string) $submenu[ $parent ][ $lead[ $group ] ][2];
					self::$group_links[ $group ] = array( $parent, self::$leaders[ $slug ] );
					$submenu[ $parent ][ $i ] = $item; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- relabel and hide only.
				}
			}
		}

		/** On a hidden screen, light up its group's sidebar link. */
		public static function current_link( $file ) {
			if ( ! self::$leaders ) {
				return $file;
			}
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading the screen address only.
			$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			// phpcs:enable
			foreach ( array( (string) $file, $page . '&tab=' . $tab, $page ) as $slug ) {
				if ( '' !== $slug && isset( self::$leaders[ $slug ] ) ) {
					return self::$leaders[ $slug ];
				}
			}
			$type = self::type_screen();
			if ( '' !== $type && isset( self::$leaders[ $type ] ) ) {
				return self::$leaders[ $type ];
			}
			$link = self::loose_link( $page );
			return $link ? $link[1] : $file;
		}

		/**
		 * A screen opened from a button (no menu entry of its own, such as the
		 * robots.txt file) still belongs to a group: its group's menu and link.
		 *
		 * @return array{0:string,1:string}|null
		 */
		private static function loose_link( string $page ): ?array {
			global $submenu;
			if ( '' === $page ) {
				return null;
			}
			foreach ( (array) ( $submenu[''] ?? array() ) as $item ) {
				if ( ( $item[2] ?? '' ) === $page ) {
					$group = self::listed( $page );
					return ( '' !== $group && isset( self::$group_links[ $group ] ) ) ? self::$group_links[ $group ] : null;
				}
			}
			return null;
		}

		/** Keep the Optima menu open on a screen opened from a button, or on an Optima list or edit screen. */
		public static function current_menu( $file ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the screen address only.
			$link = self::loose_link( isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '' );
			if ( $link ) {
				return $link[0];
			}
			$type = self::type_screen();
			if ( '' !== $type ) {
				global $submenu;
				foreach ( self::MENUS as $parent ) {
					foreach ( (array) ( $submenu[ $parent ] ?? array() ) as $item ) {
						if ( ( $item[2] ?? '' ) === $type ) {
							return $parent;
						}
					}
				}
			}
			return $file;
		}

		/**
		 * The list address of the post type being listed or edited, when it is an
		 * Optima screen (edit.php?post_type=faq for a FAQ being edited), else ''.
		 */
		private static function type_screen(): string {
			global $typenow, $pagenow;
			if ( ! $typenow || ! in_array( $pagenow, array( 'edit.php', 'post.php', 'post-new.php' ), true ) ) {
				return '';
			}
			$list = 'edit.php?post_type=' . $typenow;
			return '' !== self::listed( $list ) ? $list : '';
		}

		/** Hide the grouped screens' sidebar links. */
		public static function menu_css(): void {
			if ( self::$leaders ) {
				// The team label sits inside the Optima tools link, so it takes the sidebar's
				// own link color in every admin color scheme; no color is set here.
				echo '<style>#adminmenu .sh-menu-hidden{display:none}'
					. '#adminmenu a.sh-menu-team::before{content:"' . esc_attr( self::team_label() ) . '";display:block;margin:6px 0 6px;padding-top:10px;border-top:1px solid currentColor;opacity:.6;font:500 11px/1.4 ui-monospace,"SF Mono",Menlo,Consolas,monospace;letter-spacing:1.2px;text-transform:uppercase}'
					. '</style>';
			}
		}

		/** A sidebar label without its count bubble. */
		private static function clean( string $raw ): string {
			return trim( wp_strip_all_tags( preg_replace( '#<span[^>]*class="[^"]*(update-plugins|awaiting-mod|count)[^"]*"[^>]*>.*?</span>#s', '', $raw ) ) );
		}

		/**
		 * WordPress's own screens inside a shortened Optima menu (a review list,
		 * Chat questions, team members) do not print the section nav, and their
		 * sibling screens are hidden from the sidebar. Give those screens the
		 * same nav on top, so no screen is a dead end.
		 */
		public static function screen_nav_prepare(): void {
			// WordPress's own screens (a post list, an edit screen) load the kit styles
			// but never print the kit nav; only admin.php?page= screens do.
			if ( ! self::$leaders || ( self::$kit && ! empty( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the screen address only.
				return;
			}
			global $typenow, $pagenow;
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading the screen address only.
			$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			// phpcs:enable
			$slug = '';
			foreach ( array( '' !== $tab ? $page . '&tab=' . $tab : '', $page ) as $try ) {
				if ( '' !== $try && isset( self::$leaders[ $try ] ) ) {
					$slug = $try;
					break;
				}
			}
			if ( '' === $slug && '' === $page && $typenow && in_array( $pagenow, array( 'edit.php', 'post.php', 'post-new.php', 'edit-tags.php', 'term.php' ), true ) ) {
				$list = 'edit.php?post_type=' . $typenow;
				$slug = isset( self::$leaders[ $list ] ) ? $list : '';
			}
			if ( '' === $slug ) {
				return;
			}
			self::$screen_slug = $slug;
			add_action( 'admin_print_footer_scripts', array( __CLASS__, 'nav_script' ), 20 );
			if ( self::is_list() ) {
				add_action( 'admin_print_footer_scripts', array( __CLASS__, 'find_script' ), 20 );
				if ( wp_script_is( 'wp-commands', 'registered' ) ) {
					wp_enqueue_script( 'wp-commands' );
					wp_enqueue_style( 'wp-commands' );
				}
			}
			$own = dirname( __DIR__ ) . '/assets/optima-admin.css';
			if ( is_readable( $own ) && defined( 'WP_PLUGIN_DIR' ) && 0 === strpos( wp_normalize_path( $own ), wp_normalize_path( WP_PLUGIN_DIR ) ) ) {
				wp_enqueue_style( 'optima-admin-kit', plugins_url( 'assets/optima-admin.css', __DIR__ ), array(), self::VERSION );
			}
		}

		/** Print the nav at the top of a plain WordPress screen picked above. */
		public static function screen_nav(): void {
			if ( '' === self::$screen_slug || self::$nav_printed ) {
				return;
			}
			if ( self::is_list() ) {
				// An Optima list screen wears the kit: top bar, title, lede, tab row.
				// WordPress's own title is hidden by the kit CSS; its Add button stays.
				$head  = self::LISTS[ self::$screen_slug ];
				$group = self::group( self::$screen_slug, '' );
				echo '<div class="wrap sh sh-listhead' . ( self::branded() ? ' is-optima' : '' ) . '">';
				$eyebrow = self::label( $group );
				if ( '' === $eyebrow || 0 === strcasecmp( $eyebrow, $head[0] ) ) {
					$eyebrow = self::branded() ? 'Optima' : 'Site Build';
				}
				self::strip( $eyebrow, $head[0], $head[1], $group, self::$screen_slug );
				self::messages();
				echo '</div>';
				return;
			}
			echo '<div class="sh sh-screen-nav">';
			self::nav( self::$screen_slug );
			echo '</div>';
		}

		/** Is the screen being viewed an Optima list screen that wears the kit head? */
		private static function is_list(): bool {
			global $pagenow;
			return 'edit.php' === $pagenow && isset( self::LISTS[ self::$screen_slug ] );
		}

		/**
		 * Body classes. optima-screen marks every screen inside the Optima menu (a kit
		 * screen, or a WordPress screen the kit adds its tab row to), so the canvas
		 * colour reaches only those (plugin-first rule 56); optima-brand marks a
		 * branded site; sh-list an Optima list screen, so the kit CSS hides
		 * WordPress's own title.
		 */
		public static function body_class( $classes ) {
			if ( self::$kit || '' !== self::$screen_slug ) {
				$classes .= ' optima-screen' . ( self::branded() ? ' optima-brand' : '' );
			}
			return ( '' !== self::$screen_slug && self::is_list() ) ? $classes . ' sh-list' : $classes;
		}

		/**
		 * Which of the eight groups a screen belongs to, read from its address in
		 * SCREENS. Plugins can move a screen with the optima_admin_nav_group
		 * filter (group key, slug, label). A screen not listed sits in Content, and
		 * tools/uniform-check.sh fails until it is listed.
		 */
		public static function group( string $slug, string $label ): string {
			$group = self::listed( $slug );
			$group = (string) apply_filters( 'optima_admin_nav_group', '' !== $group ? $group : 'content', $slug, $label );
			return isset( self::GROUPS[ $group ] ) ? $group : 'content';
		}

		/** The group SCREENS lists an address in, or '' when it is not listed. */
		public static function listed( string $slug ): string {
			foreach ( self::GROUPS as $key => $name ) {
				if ( in_array( $slug, self::SCREENS[ $key ], true ) ) {
					return $key;
				}
			}
			foreach ( self::SCREENS['_more'] as $key => $pattern ) {
				if ( '*' === substr( $pattern, -1 ) && 0 === strpos( $slug, substr( $pattern, 0, -1 ) ) ) {
					return $key;
				}
			}
			return '';
		}

		/**
		 * The group of the screen being viewed, when it sits in an Optima menu;
		 * '' on any other screen (a plugin's own top-level menu keeps its words).
		 */
		private static function screen_group( string $nav = '' ): string {
			global $submenu;
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading the screen address only.
			$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			// phpcs:enable
			$want = '' !== $nav ? $nav : $page . ( '' !== $tab ? '&tab=' . $tab : '' );
			if ( '' === $want ) {
				return '';
			}
			foreach ( self::MENUS as $parent ) {
				foreach ( (array) ( $submenu[ $parent ] ?? array() ) as $item ) {
					if ( strtok( (string) ( $item[2] ?? '' ), '&' ) === strtok( $want, '&' ) ) {
						$listed = self::listed( $want );
						return self::group( '' !== $listed ? $want : strtok( $want, '&' ), '' );
					}
				}
			}
			return '';
		}

		/**
		 * A screen opened from a button rather than the sidebar has no menu entry,
		 * so WordPress has no title for it and passes null to strip_tags() (a PHP 8.1
		 * deprecation notice). Give it the title it was registered with.
		 */
		public static function hidden_title(): void {
			global $title, $submenu, $plugin_page;
			if ( ! empty( $title ) || empty( $plugin_page ) ) {
				return;
			}
			foreach ( (array) ( $submenu[''] ?? array() ) as $item ) {
				if ( ( $item[2] ?? '' ) === $plugin_page && '' !== (string) ( $item[3] ?? '' ) ) {
					$title = (string) $item[3]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- filling a missing title only.
					return;
				}
			}
		}

		/**
		 * The tab row: the screens of this screen's group, read from its sidebar
		 * menu. The groups themselves are the sidebar's job (rule 49), so nothing
		 * here repeats them. A group with one screen shows no tabs.
		 *
		 * @param string $current Sidebar slug to highlight; defaults to the screen being viewed.
		 * @param bool   $side    Draw Optima tools' screens as a list for the left of the screen (open() asks for it).
		 */
		public static function nav( string $current = '', bool $side = false ): void {
			global $submenu;
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading the screen address only.
			$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			// phpcs:enable
			$want   = '' !== $current ? $current : $page;
			$parent = '';
			foreach ( (array) $submenu as $slug => $items ) {
				foreach ( (array) $items as $item ) {
					if ( strtok( (string) ( $item[2] ?? '' ), '&' ) === strtok( $want, '&' ) ) {
						$parent = (string) $slug;
						break 2;
					}
				}
			}
			$loose = '';
			if ( '' === $parent ) {
				$link = self::loose_link( $want );
				if ( $link ) {
					$parent = $link[0];
					$loose  = (string) self::listed( $want );
				}
			}
			$items = array_values(
				array_filter(
					(array) ( $submenu[ $parent ] ?? array() ),
					static fn( $item ) => current_user_can( (string) ( $item[1] ?? 'manage_options' ) )
				)
			);
			if ( count( $items ) < 2 ) {
				return;
			}
			// A screen that is part of another tab lights that tab, and has none of its own.
			$items = array_values( array_filter( $items, static fn( $item ) => ! isset( self::ALIASES[ (string) $item[2] ] ) ) );
			$every = $items; // Family screens too, for the feature's own row.
			// A feature's other screens (Events, Members, Partners) sit in its own row, not the group's.
			$items = array_values( array_filter( $items, static fn( $item ) => ! isset( self::FAMILY[ (string) $item[2] ] ) ) );
			// The entry that matches the address best: same page and tab, else the page's plain entry.
			$active = '';
			$target = '' !== $current ? $current : $page . ( '' !== $tab ? '&tab=' . $tab : '' );
			$target = self::ALIASES[ $target ] ?? $target;
			$exact  = $target;
			$leader = self::FAMILY[ $target ] ?? ( in_array( $target, self::FAMILY, true ) ? $target : '' );
			if ( '' !== $leader ) {
				$target = $leader;
			}
			foreach ( $items as $item ) {
				if ( $item[2] === $target ) {
					$active = $item[2];
				}
			}
			if ( '' === $active ) {
				foreach ( $items as $item ) {
					if ( $item[2] === strtok( $target, '&' ) ) {
						$active = $item[2];
					}
				}
			}
			// Sort into groups, keeping sidebar order inside each.
			$groups = array_fill_keys( array_keys( self::GROUPS ), array() );
			$open   = '';
			$entry  = static function ( array $item, string $on ): array {
				$slug = (string) $item[2];
				return array(
					'slug'  => $slug,
					'url'   => false !== strpos( $slug, '.php' ) ? admin_url( $slug ) : admin_url( 'admin.php?page=' . $slug ),
					'label' => self::$labels[ $slug ] ?? self::clean( (string) $item[0] ),
					'hint'  => (string) apply_filters( 'optima_admin_nav_hint', '', $slug ),
					'on'    => $slug === $on,
				);
			};
			foreach ( $items as $item ) {
				$e = $entry( $item, $active );
				// A plugin's own top-level menu (a site without Optima Build) keeps one plain row of tabs.
				$key = in_array( $parent, self::MENUS, true ) ? self::group( $e['slug'], $e['label'] ) : 'content';
				$groups[ $key ][] = $e;
				if ( $e['on'] ) {
					$open = $key;
				}
			}
			$groups = array_filter( $groups );
			if ( '' === $open && '' !== $loose && isset( $groups[ $loose ] ) ) {
				$open = $loose;
			}
			if ( '' === $open ) {
				$open = (string) array_key_first( $groups );
			}
			$link = static function ( array $entry, string $text, bool $on, string $hint ): void {
				printf(
					'<a href="%1$s"%2$s>%3$s%4$s</a>',
					esc_url( $entry['url'] ),
					$on ? ' class="is-active" aria-current="page"' : '',
					esc_html( $text ),
					'' !== $hint ? '<span class="sh-nav-hint">' . esc_html( $hint ) . '</span>' : ''
				);
			};
			// The feature's own row: its first screen (as Overview), then the rest.
			$family = array();
			if ( '' !== $leader ) {
				foreach ( $every as $item ) {
					$slug = (string) $item[2];
					if ( $slug === $leader || ( self::FAMILY[ $slug ] ?? '' ) === $leader ) {
						$e = $entry( $item, $exact );
						if ( $slug === $leader ) {
							$e['label'] = 'Overview';
							array_unshift( $family, $e );
						} else {
							$family[] = $e;
						}
					}
				}
			}
			self::$nav_printed = true;
			$name = '' !== self::label( $open ) ? self::label( $open ) : ( self::branded() ? 'Optima' : 'Site Build' );
			if ( count( $groups[ $open ] ?? array() ) >= 2 ) {
				if ( $side && 'build' === $open && in_array( $parent, self::MENUS, true ) ) {
					// Optima tools: its screens down the left under small headings, like Recon's
					// menu; the header strip's eyebrow already names the group.
					echo '<nav class="sh-nav sh-side" aria-label="' . esc_attr( $name ) . '">';
					$heading = '';
					foreach ( $groups[ $open ] as $e ) {
						$part = self::BUILD_SECTIONS[ $e['slug'] ] ?? ( '' !== $heading ? $heading : 'More' );
						if ( $part !== $heading ) {
							$heading = $part;
							echo '<p class="sh-side-head">' . esc_html( $heading ) . '</p>';
						}
						$link( $e, $e['label'], $e['on'], $e['hint'] );
					}
					echo '</nav>';
					return;
				}
				echo '<nav class="sh-nav" aria-label="' . esc_attr( $name ) . '">';
				echo '<div class="sh-nav-sub">';
				foreach ( $groups[ $open ] as $e ) {
					$link( $e, $e['label'], $e['on'], $e['hint'] );
				}
				echo '</div>';
				echo '</nav>';
			}
			if ( count( $family ) >= 2 ) {
				echo '<nav class="sh-nav sh-nav-family" aria-label="' . esc_attr( $family[0]['label'] . ': ' . ( self::$labels[ $leader ] ?? $leader ) ) . '">';
				echo '<div class="sh-nav-sub">';
				foreach ( $family as $e ) {
					$link( $e, $e['label'], $e['on'], $e['hint'] );
				}
				echo '</div>';
				echo '</nav>';
			}
		}

		/**
		 * Every Optima screen this person can open, by group, in sidebar order, with
		 * its name and address: the Find a setting list on Overview. Hidden screens
		 * (a feature's own screens, the parts of one tab) are listed too, since this
		 * is where someone looks for them.
		 *
		 * @return array<string, array{label:string, hint:string, screens:array<int,array{label:string,url:string}>}>
		 */
		public static function directory(): array {
			global $submenu;
			$items = array();
			foreach ( self::MENUS as $parent ) {
				foreach ( (array) ( $submenu[ $parent ] ?? array() ) as $item ) {
					if ( ! current_user_can( (string) ( $item[1] ?? 'manage_options' ) ) ) {
						continue;
					}
					$slug    = (string) ( $item[2] ?? '' );
					$items[] = array(
						'slug'  => $slug,
						'label' => self::$labels[ $slug ] ?? self::clean( (string) ( $item[0] ?? '' ) ),
						'url'   => false !== strpos( $slug, '.php' ) ? admin_url( $slug ) : admin_url( 'admin.php?page=' . $slug ),
					);
				}
			}
			return self::sort_screens( $items );
		}

		/**
		 * Screens sorted into the eight groups, each group with its name and hint,
		 * in menu order; a screen listed twice (the same address) shows once, and
		 * Overview itself is left out. Runs without WordPress
		 * (tools/tests/build-overview-glance.php).
		 *
		 * @param array<int,array{slug:string,label:string,url:string}> $items
		 * @return array<string, array{label:string, hint:string, screens:array<int,array{label:string,url:string}>}>
		 */
		public static function sort_screens( array $items ): array {
			$out  = array();
			$seen = array();
			foreach ( array_keys( self::GROUPS ) as $key ) {
				$out[ $key ] = array( 'label' => self::label( $key ), 'hint' => self::hint( $key ), 'screens' => array() );
			}
			foreach ( $items as $item ) {
				$slug  = (string) ( $item['slug'] ?? '' );
				$label = trim( (string) ( $item['label'] ?? '' ) );
				if ( '' === $slug || '' === $label || isset( $seen[ $slug ] ) || 'optima-overview' === $slug ) {
					continue;
				}
				$seen[ $slug ] = true;
				$group         = self::group( $slug, $label );
				$out[ $group ]['screens'][] = array( 'label' => $label, 'url' => (string) ( $item['url'] ?? '' ) );
			}
			return array_filter( $out, static fn( $g ) => (bool) $g['screens'] );
		}

		/**
		 * The business facts (rule 45): name, phone, email, address, typed once on
		 * Your business, Details, and stored in one option. Every other screen reads
		 * them from here and shows them read-only with a link to Details.
		 *
		 * @return array<string,string>
		 */
		public static function business(): array {
			$b = get_option( 'optima_business', array() );
			return is_array( $b ) ? array_map( 'strval', array_filter( $b, 'is_scalar' ) ) : array();
		}

		/** Where the business facts are typed: Your business, Details. */
		public static function details_url(): string {
			return admin_url( 'admin.php?page=optima' );
		}

		/**
		 * One fact shown read-only, with a link to the one tab where it is typed.
		 *
		 * @param string $label Fact name, e.g. "Phone".
		 * @param string $value The fact; '' shows "Not set yet".
		 * @param string $url   The tab that owns it (defaults to Details).
		 * @param string $tab   That tab's name, for the link.
		 */
		public static function fact( string $label, string $value, string $url = '', string $tab = 'Details' ): void {
			$url = '' !== $url ? $url : self::details_url();
			echo '<div class="sh-fact"><span class="sh-label">' . esc_html( $label ) . '</span>';
			echo '' !== trim( $value ) ? '<strong>' . esc_html( $value ) . '</strong>' : '<strong class="sh-fact-empty">Not set yet</strong>';
			/* translators: %s: the tab that owns the fact */
			echo '<a href="' . esc_url( $url ) . '">' . esc_html( sprintf( 'Change in %s', $tab ) ) . ' &rsaquo;</a></div>';
		}

		/**
		 * Facts typed on other screens before release 3 that differ from Details.
		 * The release 3 migrations moved the first one found into Details (Call
		 * buttons, then Cards, then Accessibility) and kept every old value where it
		 * was; this lists the rest so an operator can check them. Nothing changes here.
		 *
		 * @return array<int, array{fact:string, value:string, where:string}>
		 */
		public static function old_facts(): array {
			$biz  = self::business();
			$out  = array();
			$opt  = static function ( string $name ): array {
				$v = get_option( $name, array() );
				return is_array( $v ) ? $v : array();
			};
			$seen = array(
				array( 'phone', 'Phone', (string) ( $opt( 'optima_contact' )['phone'] ?? '' ), 'Call buttons' ),
				array( 'phone', 'Phone', (string) ( $opt( 'optima_accessibility' )['phone'] ?? '' ), 'Accessibility' ),
				array( 'name', 'Business name', (string) ( $opt( 'optima_reviews_requests' )['business'] ?? '' ), 'Ask for reviews' ),
			);
			$cards = $opt( 'optima_cards_settings' );
			foreach ( array( 'name' => 'Business name', 'phone' => 'Phone', 'email' => 'Email', 'city' => 'City', 'region' => 'State', 'postal' => 'ZIP code' ) as $key => $label ) {
				$seen[] = array( $key, $label, (string) ( $cards[ $key ] ?? '' ), 'Cards' );
			}
			foreach ( $seen as $row ) {
				$old = trim( $row[2] );
				$now = trim( (string) ( $biz[ $row[0] ] ?? '' ) );
				if ( '' !== $old && 0 !== strcasecmp( $old, $now ) ) {
					$out[] = array( 'fact' => $row[1], 'value' => $old, 'where' => $row[3] );
				}
			}
			return $out;
		}

		/** The old_facts() list as a box on Details, or nothing when every old value matches. */
		public static function old_facts_box(): void {
			$rows = self::old_facts();
			if ( ! $rows ) {
				return;
			}
			echo '<section class="sh-box"><h2>Typed on other screens before</h2>';
			echo '<p class="sh-note">These were typed on other screens before every fact moved to Details, and they differ from what Details holds. Details is what the site shows. Check each one; copy the right value into Details if it is not there already. The old values are kept, never deleted.</p>';
			foreach ( $rows as $r ) {
				echo '<div class="sh-fact"><span class="sh-label">' . esc_html( $r['fact'] ) . '</span><strong>' . esc_html( $r['value'] ) . '</strong><span class="sh-note">' . esc_html( 'On ' . $r['where'] ) . '</span></div>';
			}
			echo '</section>';
		}

		/** Open the collapsed "For developers" box (shortcodes, constants, event names). */
		public static function dev_open( string $summary = 'For developers' ): void {
			echo '<details class="sh-dev"><summary>' . esc_html( $summary ) . '</summary><div class="sh-dev-body">';
		}

		/** Close the "For developers" box. */
		public static function dev_close(): void {
			echo '</div></details>';
		}

		/** Close a screen with the Optima sign-off. */
		public static function close(): void {
			// Optima Build hides the sign-off from operators (it is the agency's own work).
			if ( self::branded() && apply_filters( 'optima_admin_show_foot', true ) ) {
				// No personal address on client screens: questions go through Request a change.
				$help = (string) apply_filters( 'optima_admin_help_url', '' );
				echo '<footer class="sh-foot"><span class="sh-mark" aria-hidden="true"></span><p>Built and looked after by Optima Digital.'
					. ( '' !== $help ? ' <a href="' . esc_url( $help ) . '">Request a change</a>' : '' ) . '</p></footer>';
			}
			echo '</div>';
		}
	}

	// After every plugin and the hub's own ordering (999) have built the menu.
	add_action( 'admin_menu', array( 'Optima_Admin_UI', 'compact_menu' ), 1000 );
	add_filter( 'submenu_file', array( 'Optima_Admin_UI', 'current_link' ), 20 );
	add_filter( 'parent_file', array( 'Optima_Admin_UI', 'current_menu' ), 20 );
	add_action( 'admin_head', array( 'Optima_Admin_UI', 'menu_css' ) );
	add_action( 'admin_enqueue_scripts', array( 'Optima_Admin_UI', 'screen_nav_prepare' ), 99 );
	add_action( 'all_admin_notices', array( 'Optima_Admin_UI', 'screen_nav' ), 1 );
	add_action( 'current_screen', array( 'Optima_Admin_UI', 'hidden_title' ) );
	add_filter( 'admin_body_class', array( 'Optima_Admin_UI', 'body_class' ) );

endif;
