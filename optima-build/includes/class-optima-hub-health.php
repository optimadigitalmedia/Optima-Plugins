<?php
/**
 * The site health strip: a few facts read from WordPress itself, each with a
 * plain verdict. Nothing is sent anywhere.
 *
 * @package Optima_Build
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Hub_Health {

	const SCAN_KEY  = 'optima_hub_answer_scan_v3'; // The last background run: when, and how many pages it tried and loaded. v3: counts come from the page rows now.
	const NAV_KEY   = 'optima_hub_nav_pages'; // Page IDs linked from the home page's menus, in order. // v2 (0.4.9): new page choice, so old counts are dropped.
	const SCAN_HOOK = 'optima_hub_answer_scan';
	const SEEN_KEY  = 'optima_hub_answer_seen'; // Page ID => array( f: has FAQPage, d: day checked, t: time checked, v: theme_stamp(), stale: set when the page's FAQs change ).
	const FAQ_META  = '_optima_aeo_faqs'; // Optima AEO's answers (Optima_AEO_FAQ::META). Saving them doesn't touch post_modified.

	/** Host suffixes that only ever serve a host's staging or temporary copy of a site. */
	const STAGING_HOSTS = array( '.wpenginepowered.com', '.wpengine.com', '.kinsta.cloud', '.flywheelsites.com', '.pantheonsite.io', '.cloudwaysapps.com' );

	/** @var string|null */
	private static $stamp = null;

	public static function boot(): void {
		add_action( self::SCAN_HOOK, array( __CLASS__, 'run_scan' ) );
		add_action( 'template_redirect', array( __CLASS__, 'watch_page' ), 99 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
	}

	/**
	 * What every page check is tied to: the active theme (and its parent) and
	 * Optima AEO, each with its version. A theme update changes what pages print,
	 * so a check made before it no longer counts (a client staging site: a theme
	 * update added FAQs and the morning checks kept saying 0 of 11).
	 */
	public static function theme_stamp(): string {
		if ( null === self::$stamp ) {
			$theme  = wp_get_theme();
			$parent = $theme->parent();
			$raw    = $theme->get_stylesheet() . '@' . $theme->get( 'Version' );
			$raw   .= $parent ? '/' . $parent->get_stylesheet() . '@' . $parent->get( 'Version' ) : '';
			$raw   .= defined( 'OPTIMA_AEO_VERSION' ) ? '+aeo@' . OPTIMA_AEO_VERSION : '';
			self::$stamp = substr( md5( $raw ), 0, 10 );
		}
		return self::$stamp;
	}

	/**
	 * Whether a page's saved check still describes the page: made with the
	 * current theme, after the page was last saved, and before its FAQs changed.
	 */
	private static function row_fresh( $row, WP_Post $page ): bool {
		return is_array( $row ) && ! empty( $row['t'] ) && empty( $row['stale'] )
			&& self::theme_stamp() === ( $row['v'] ?? '' )
			&& (int) get_post_modified_time( 'U', true, $page ) <= (int) $row['t'];
	}

	/** Optima AEO's answers on a page changed: its saved check no longer counts. */
	public static function meta_changed( $meta_id, $object_id, $meta_key ): void {
		if ( self::FAQ_META !== $meta_key ) {
			return;
		}
		$seen = (array) get_option( self::SEEN_KEY, array() );
		$id   = (int) $object_id;
		if ( isset( $seen[ $id ] ) && is_array( $seen[ $id ] ) && empty( $seen[ $id ]['stale'] ) ) {
			$seen[ $id ]['stale'] = true;
			update_option( self::SEEN_KEY, $seen, false );
		}
	}

	/** Save one page's check, reading the list fresh so a check running alongside isn't lost. */
	private static function note_page( int $id, bool $faq ): void {
		$seen        = (array) get_option( self::SEEN_KEY, array() );
		$seen[ $id ] = array( 'f' => $faq, 'd' => gmdate( 'Y-m-d' ), 't' => time(), 'v' => self::theme_stamp() );
		update_option( self::SEEN_KEY, $seen, false );
	}

	/** Whether a page's HTML carries FAQPage schema. */
	private static function has_faq( string $html ): bool {
		return (bool) preg_match( '/"@type"\s*:\s*(\[[^\]]*)?"FAQPage"/', $html );
	}

	/**
	 * Many hosts and firewalls stop a site from loading its own pages, which
	 * leaves the background scan stuck. So when a visitor opens a page, note
	 * whether it carries FAQPage: at most once a day per page, and again as
	 * soon as the page, its FAQs or the theme change.
	 */
	public static function watch_page(): void {
		if ( is_admin() || ! is_page() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || is_preview() ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
			return;
		}
		$id   = (int) get_queried_object_id();
		$page = $id ? get_post( $id ) : null;
		$seen = (array) get_option( self::SEEN_KEY, array() );
		$row  = $seen[ $id ] ?? null;
		if ( ! $page instanceof WP_Post || ( gmdate( 'Y-m-d' ) === ( $row['d'] ?? '' ) && self::row_fresh( $row, $page ) ) ) {
			return;
		}
		ob_start(
			static function ( $html ) use ( $id ) {
				if ( is_string( $html ) && false !== stripos( $html, '</html>' ) ) {
					self::note_page( $id, self::has_faq( $html ) );
					if ( (int) get_option( 'page_on_front' ) === $id ) {
						self::note_nav( $html );
					}
				}
				return $html;
			}
		);
	}

	/**
	 * Which key pages print FAQ schema. Themes and plugins all do FAQs their
	 * own way, so this looks at what the pages actually send: each of up to 15
	 * main pages is loaded by a visitor or by the site itself (in the background,
	 * through WP-Cron), and the count is made fresh from those checks each time.
	 * A page is checked at most once a day while it stays the same; a page that
	 * changed (saved, FAQs edited, theme updated) is left out of the count and
	 * checked again within a few minutes.
	 *
	 * @return array{found:int, checked:int, time:int, oldest:int, changed:int, blocked:bool}|null Null while the first checks run.
	 */
	public static function answer_scan(): ?array {
		$seen  = (array) get_option( self::SEEN_KEY, array() );
		$today = gmdate( 'Y-m-d' );
		$cut   = time() - 30 * DAY_IN_SECONDS;
		$out   = array( 'found' => 0, 'checked' => 0, 'time' => 0, 'oldest' => 0, 'changed' => 0 );
		$due   = false; // A page changed or has no recent check.
		$old   = false; // A page was last checked before today.
		foreach ( self::main_pages() as $p ) {
			$row = $seen[ (int) $p->ID ] ?? null;
			if ( ! self::row_fresh( $row, $p ) ) {
				$due             = true;
				$out['changed'] += is_array( $row ) ? 1 : 0;
				continue;
			}
			$t = (int) $row['t'];
			if ( $t < $cut ) {
				$due = true;
				continue;
			}
			$old            = $old || $today !== ( $row['d'] ?? '' );
			++$out['checked'];
			$out['found']  += empty( $row['f'] ) ? 0 : 1;
			$out['time']    = max( $out['time'], $t );
			$out['oldest']  = $out['oldest'] ? min( $out['oldest'], $t ) : $t;
		}

		// The last background run. Kept 12 hours when it could load pages, 30
		// minutes when it couldn't (often a staging password).
		$run    = get_transient( self::SCAN_KEY );
		$failed = is_array( $run ) && ! empty( $run['tried'] ) && empty( $run['loaded'] );
		$again  = is_array( $run ) && ! $failed && time() - (int) ( $run['time'] ?? 0 ) >= 2 * MINUTE_IN_SECONDS;
		if ( ( ( $due || $old ) && ! is_array( $run ) ) || ( $due && $again ) ) {
			if ( ! wp_next_scheduled( self::SCAN_HOOK ) ) {
				wp_schedule_single_event( time(), self::SCAN_HOOK );
				spawn_cron();
			}
		}
		$out['blocked'] = $failed; // The site couldn't load its own pages: only visitors' views check them now.
		if ( ! $out['checked'] ) {
			return $failed ? $out : null;
		}
		return $out;
	}

	/** Check again: the next look at Site health starts a background run for every page that is due. */
	public static function forget_scan(): void {
		delete_transient( self::SCAN_KEY );
	}

	/**
	 * The pages that bring in business: the home page, then the pages in the
	 * site's menus (what visitors are steered to), then top-level pages and
	 * their children. Utility pages (legal, site map, search, the blog index)
	 * are left out. a client site, Oct 15: picking top-level pages alphabetically
	 * checked the site map, gallery and booking forms and missed every service page.
	 *
	 * @return WP_Post[]
	 */
	public static function main_pages(): array {
		$all   = get_pages( array( 'sort_column' => 'menu_order,post_title' ) );
		$byid  = array();
		foreach ( $all as $p ) {
			$byid[ (int) $p->ID ] = $p;
		}
		$order = array();
		$front = (int) get_option( 'page_on_front' );
		if ( $front ) {
			$order[] = $front;
		}
		foreach ( (array) get_nav_menu_locations() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
				if ( 'post_type' === ( $item->type ?? '' ) && 'page' === ( $item->object ?? '' ) ) {
					$order[] = (int) $item->object_id;
				}
			}
		}
		// Whatever the theme does (classic menus, Navigation blocks, a hand-written
		// header), the home page's own menu links are noted when it is loaded.
		foreach ( (array) get_option( self::NAV_KEY, array() ) as $id ) {
			$order[] = (int) $id;
		}
		// Block themes keep their menus as Navigation posts instead.
		$walk = static function ( array $blocks ) use ( &$walk, &$order ): void {
			foreach ( $blocks as $b ) {
				$a = $b['attrs'] ?? array();
				if ( in_array( $b['blockName'] ?? '', array( 'core/navigation-link', 'core/navigation-submenu' ), true ) && 'page' === ( $a['type'] ?? '' ) && ! empty( $a['id'] ) ) {
					$order[] = (int) $a['id'];
				}
				if ( ! empty( $b['innerBlocks'] ) ) {
					$walk( $b['innerBlocks'] );
				}
			}
		};
		foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 5 ) ) as $nav ) {
			$walk( parse_blocks( (string) $nav->post_content ) );
		}
		$top = array_filter( $all, static fn( $p ) => ! $p->post_parent );
		$ids = array_map( 'intval', wp_list_pluck( $top, 'ID' ) );
		foreach ( $top as $p ) {
			$order[] = (int) $p->ID;
		}
		foreach ( $all as $p ) {
			if ( in_array( (int) $p->post_parent, $ids, true ) ) {
				$order[] = (int) $p->ID;
			}
		}
		$skip  = '/^(privacy|terms|cookie|thank|sample-page|card|links|site-?map|search|accessibility)/';
		$posts = (int) get_option( 'page_for_posts' );
		$out   = array();
		foreach ( array_unique( $order ) as $id ) {
			// A password-protected page (a private partner page) is read by no
			// visitor and no AI tool, so it never counts against the site.
			if ( isset( $byid[ $id ] ) && $id !== $posts && ! preg_match( $skip, $byid[ $id ]->post_name ) && '' === (string) $byid[ $id ]->post_password ) {
				$out[] = $byid[ $id ];
			}
		}
		return array_slice( $out, 0, 15 );
	}

	/** Note the pages the home page's menus link to. */
	public static function note_nav( string $html ): void {
		if ( ! preg_match_all( '#<nav\b[^>]*>(.*?)</nav>#is', $html, $navs ) ) {
			return;
		}
		$ids = array();
		foreach ( $navs[1] as $nav ) {
			if ( ! preg_match_all( '#href=["\']([^"\'\#?]+)#i', $nav, $links ) ) {
				continue;
			}
			foreach ( $links[1] as $href ) {
				$id = url_to_postid( 0 === strpos( $href, '/' ) ? home_url( $href ) : $href );
				if ( $id && 'page' === get_post_type( $id ) ) {
					$ids[] = (int) $id;
				}
			}
		}
		$ids = array_values( array_unique( $ids ) );
		if ( $ids && get_option( self::NAV_KEY ) !== $ids ) {
			update_option( self::NAV_KEY, $ids, false );
		}
	}

	public static function run_scan(): void {
		$args = array( 'timeout' => 8, 'redirection' => 2, 'sslverify' => self::self_sslverify(), 'headers' => array( 'Cache-Control' => 'no-cache' ) );
		$home = wp_remote_get( home_url( '/' ), $args );
		if ( ! is_wp_error( $home ) && 200 === (int) wp_remote_retrieve_response_code( $home ) ) {
			self::note_nav( (string) wp_remote_retrieve_body( $home ) );
		}
		$seen   = (array) get_option( self::SEEN_KEY, array() );
		$today  = gmdate( 'Y-m-d' );
		$tried  = 0;
		$loaded = 0;
		foreach ( self::main_pages() as $p ) {
			$row = $seen[ (int) $p->ID ] ?? null;
			if ( $today === ( $row['d'] ?? '' ) && self::row_fresh( $row, $p ) ) {
				continue; // Unchanged and already checked today.
			}
			++$tried;
			// A throwaway query string gets past page caches that would hand back the page as it was before the change.
			$r = wp_remote_get( add_query_arg( 'optima_check', time(), get_permalink( $p ) ), $args );
			if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
				continue;
			}
			++$loaded;
			self::note_page( (int) $p->ID, self::has_faq( (string) wp_remote_retrieve_body( $r ) ) );
		}
		set_transient( self::SCAN_KEY, array( 'time' => time(), 'tried' => $tried, 'loaded' => $loaded ), $tried && ! $loaded ? 30 * MINUTE_IN_SECONDS : 12 * HOUR_IN_SECONDS );
	}

	/**
	 * A staging copy: the site's own address (home_url, never the request's host,
	 * so a live site reached through its host's alias still reads as live) is a
	 * host staging address, or WordPress says the environment is not production.
	 */
	public static function is_staging(): bool {
		if ( in_array( wp_get_environment_type(), array( 'staging', 'development', 'local' ), true ) ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( self::STAGING_HOSTS as $suffix ) {
			if ( '' !== $host && str_ends_with( $host, $suffix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a staging copy is already kept out of search without touching
	 * WordPress's own setting: the host's password protection (the site's own
	 * front page answers 401 to a visitor with no login), or a noindex robots
	 * directive from the theme or a plugin. The password probe is cached for
	 * an hour so the health screen never waits on it twice.
	 */
	public static function staging_shielded(): bool {
		$robots = (array) apply_filters( 'wp_robots', array() );
		if ( ! empty( $robots['noindex'] ) ) {
			return true;
		}
		$cached = get_transient( 'optima_hub_staging_auth' );
		if ( false !== $cached ) {
			return 'yes' === $cached;
		}
		$r      = wp_remote_head( home_url( '/' ), array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => self::self_sslverify() ) );
		$locked = ! is_wp_error( $r ) && 401 === (int) wp_remote_retrieve_response_code( $r );
		set_transient( 'optima_hub_staging_auth', $locked ? 'yes' : 'no', HOUR_IN_SECONDS );
		return $locked;
	}

	/**
	 * Search engines allowed is right for a live site and wrong for a staging copy,
	 * which can end up in Google beside the real site. A staging site that already
	 * asks search engines to stay away reads as it always has.
	 */
	public static function search_engines(): array {
		$public  = '1' === (string) get_option( 'blog_public' );
		$staging = $public && self::is_staging();
		if ( $staging && self::staging_shielded() ) {
			return array(
				'label' => __( 'Search engines', 'optima-build' ),
				'value' => __( 'Kept out on staging', 'optima-build' ),
				'state' => 'good',
				'note'  => __( 'This staging copy is behind the host\'s password or tells search engines not to index it, so it stays out of Google. Search engine visibility in WordPress stays on, ready for the live site.', 'optima-build' ),
			);
		}
		if ( $staging ) {
			return array(
				'label' => __( 'Search engines', 'optima-build' ),
				'value' => __( 'Allowed on staging', 'optima-build' ),
				'state' => 'warn',
				'note'  => __( 'This is a staging copy, and search engines are allowed to index it. Turn on your host\'s password protection for staging. Leave Search engine visibility alone in WordPress: that setting can travel to the live site with the next copy.', 'optima-build' ),
			);
		}
		return array(
			// The id marks the row a staging copy expects (Optima_Hub_Update_Report::STAGING_OK).
			'id'    => $public ? 'search' : 'search-hidden',
			'label' => __( 'Search engines', 'optima-build' ),
			'value' => $public ? __( 'Allowed', 'optima-build' ) : __( 'Hidden', 'optima-build' ),
			'state' => $public ? 'good' : 'warn',
			'note'  => $public ? __( 'Google can find the site.', 'optima-build' ) : __( 'Settings, Reading asks search engines to stay away. Right for staging, wrong for a live site.', 'optima-build' ),
			'staging_note' => __( 'Hidden from search engines, which is right for a staging copy. The live site lets them in.', 'optima-build' ),
		);
	}

	/**
	 * A WP Engine install: its must-use plugin is loaded (is_wpe(), the WPE
	 * constants), or the site's address is a WP Engine one.
	 */
	public static function on_wp_engine(): bool {
		if ( ( function_exists( 'is_wpe' ) && is_wpe() ) || defined( 'WPE_APIKEY' ) || defined( 'PWP_NAME' ) || class_exists( 'WpeCommon' ) ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return '' !== $host && ( str_ends_with( $host, '.wpengine.com' ) || str_ends_with( $host, '.wpenginepowered.com' ) );
	}

	/**
	 * On WP Engine, the environment type should be set on every install, so a
	 * staging copy copied from live (or live copied from staging) is always
	 * read right by Optima Core's staging guard and by this screen, whatever
	 * its address. Null when it is set, or off WP Engine. A look, never red.
	 */
	public static function environment_type_row( bool $wp_engine, bool $defined ): ?array {
		if ( ! $wp_engine || $defined ) {
			return null;
		}
		return array(
			'label' => __( 'Environment type', 'optima-build' ),
			'value' => __( 'Not set', 'optima-build' ),
			'state' => 'warn',
			'note'  => __( 'Set the environment type on this install (production or staging) in WP Engine, so staging copies are always treated as staging.', 'optima-build' ),
		);
	}

	/** The repo every Optima plugin updates from (its Update URI). */
	const REPO = 'optimadigitalmedia/Optima-Plugins';

	/** Host names that only ever serve a copy on someone's own computer. */
	const LOCAL_HOSTS = array( '.local', '.test', '.localhost', '.invalid', '.example', '.lndo.site', '.ddev.site' );

	/**
	 * The live site: not a staging copy (see is_staging()) and not a copy on
	 * someone's own computer (localhost, *.local, *.test, a private IP).
	 */
	public static function is_live(): bool {
		return ! self::is_staging() && ! self::is_local_host();
	}

	/**
	 * A copy on someone's own computer: no host, localhost, a LOCAL_HOSTS
	 * name, or a private or reserved IP address.
	 */
	public static function is_local_host(): bool {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $host || 'localhost' === $host ) {
			return true;
		}
		foreach ( self::LOCAL_HOSTS as $suffix ) {
			if ( str_ends_with( $host, $suffix ) ) {
				return true;
			}
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return false;
	}

	/**
	 * Whether the site's checks of its own pages verify its HTTPS certificate.
	 * Yes on live and on host staging addresses (STAGING_HOSTS serve real
	 * certificates). No only on a copy on someone's own computer (a local
	 * host name, a private IP, or WordPress's environment set to local or
	 * development), where the certificate is usually self-signed and the check
	 * would read every page as unreachable. Core's https_local_ssl_verify
	 * filter can still change the answer for one site.
	 */
	public static function self_sslverify(): bool {
		$local = self::is_local_host() || in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
		return (bool) apply_filters( 'https_local_ssl_verify', ! $local ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
	}

	/**
	 * The newest release the updater already knows about for one Optima plugin,
	 * read only from what it has cached (never a new call to GitHub). On the
	 * test channel test releases (GitHub pre-releases) count, because the site
	 * is meant to run them; on stable they never do.
	 *
	 * @return string|false|null The version; false when the release list was
	 *                           read and has no release for this plugin; null
	 *                           when nothing is cached yet.
	 */
	public static function known_release( string $slug, string $file ) {
		$with_test = 'test' === Optima_Hub_Access::channel();
		// 1. The updater's own answer for this plugin on this channel (6 hours).
		$cached = get_transient( Optima_Hub_Access::updater_key( $slug ) );
		if ( is_array( $cached ) ) {
			return array() === $cached ? false : (string) ( $cached['version'] ?? '' );
		}
		// 2. The shared release list every Optima plugin reads (6 hours).
		$feed = get_transient( 'optima_updater_feed' );
		if ( is_array( $feed ) && ! empty( $feed['ok'] ) && isset( $feed['releases'] ) ) {
			$best   = false;
			$prefix = $slug . '-v';
			foreach ( (array) $feed['releases'] as $r ) {
				if ( ! is_array( $r ) || ! empty( $r['draft'] ) || ( ! empty( $r['prerelease'] ) && ! $with_test ) || 0 !== strpos( (string) ( $r['tag_name'] ?? '' ), $prefix ) ) {
					continue;
				}
				$zip = false;
				foreach ( (array) ( $r['assets'] ?? array() ) as $a ) {
					$zip = $zip || ( $slug . '.zip' === ( $a['name'] ?? '' ) );
				}
				$v = substr( (string) $r['tag_name'], strlen( $prefix ) );
				if ( $zip && ( false === $best || version_compare( $v, $best, '>' ) ) ) {
					$best = $v;
				}
			}
			return $best;
		}
		// 3. WordPress's own update check, which the updater answers for every Optima plugin.
		$plugins = get_site_transient( 'update_plugins' );
		foreach ( array( 'response', 'no_update' ) as $list ) {
			$item = is_object( $plugins ) && isset( $plugins->{$list}[ $file ] ) ? (object) $plugins->{$list}[ $file ] : null;
			if ( $item && ! empty( $item->new_version ) && false !== strpos( (string) ( $item->id ?? '' ), 'github.com/' . self::REPO . '/' ) ) {
				return (string) $item->new_version;
			}
		}
		return null;
	}

	/**
	 * The release channel row, shown only on a site on the test channel. It
	 * warns when the updater copy that loaded first is older than release
	 * channels, because that copy ignores test releases for every plugin
	 * until the plugin it ships in is updated.
	 */
	public static function release_channel(): ?array {
		if ( 'test' !== Optima_Hub_Access::channel() ) {
			return null;
		}
		$aware = class_exists( 'Optima_Plugin_Updater', false ) && defined( 'Optima_Plugin_Updater::CHANNELS' );
		return array(
			'label' => __( 'Get test versions', 'optima-build' ),
			'value' => __( 'Test', 'optima-build' ),
			'state' => $aware ? 'good' : 'warn',
			'note'  => $aware
				? __( 'This site gets each release first, before the client sites.', 'optima-build' )
				: __( 'This site is on the test channel, but an Optima plugin with an older updater loaded first, so test releases are not offered yet. Update every Optima plugin to its newest normal release.', 'optima-build' ),
			'link'      => class_exists( 'Optima_Hub_Admin', false ) ? Optima_Hub_Admin::url( 'updates' ) : admin_url( 'plugins.php' ),
			'link_text' => __( 'Updates', 'optima-build' ),
		);
	}

	/**
	 * Optima plugins running a test build: a version with a pre-release label
	 * (0.6.7-test.1), or one newer than any published release. Neither updates
	 * the normal way. A test release (a GitHub pre-release) on a site on the
	 * test channel is expected there and is not listed; on a stable site it is
	 * newer than any normal release, so it is listed as before. a client site site, Oct 2026: a test zip of Optima Build was
	 * replaced by the next release and its unmerged features vanished, and a
	 * Forms Guard test build had no release to update to.
	 */
	public static function test_builds(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$notes = array();
		foreach ( get_plugins() as $file => $data ) {
			$uri    = (string) ( $data['UpdateURI'] ?? '' );
			// Only plugins that update from this repo. Client companion plugins (Optima Digital
			// author, no Update URI here) live in the client's own repo and never get a release.
			$ours   = 0 === strpos( $uri, 'https://github.com/' . self::REPO . '/' );
			$active = is_plugin_active( $file );
			$v      = (string) ( $data['Version'] ?? '' );
			if ( ! $ours || ! $active || '' === $v ) {
				continue;
			}
			$slug = '' !== $uri ? basename( untrailingslashit( $uri ) ) : dirname( $file );
			$name = (string) $data['Name'];
			if ( preg_match( '/^([0-9.]+)[-+]/', $v, $m ) ) {
				/* translators: 1: plugin name, 2: installed version, 3: release version */
				$notes[] = sprintf( __( '%1$s %2$s is a test build. It updates the normal way once %3$s is released.', 'optima-build' ), $name, $v, $m[1] );
				continue;
			}
			$known = self::known_release( $slug, $file );
			if ( false === $known ) {
				/* translators: 1: plugin name, 2: installed version */
				$notes[] = sprintf( __( '%1$s %2$s has no release yet, so it is a test build. It will not update until a release comes out.', 'optima-build' ), $name, $v );
			} elseif ( is_string( $known ) && '' !== $known && version_compare( $v, $known, '>' ) ) {
				/* translators: 1: plugin name, 2: installed version, 3: newest release */
				$notes[] = sprintf( __( '%1$s %2$s is newer than the newest release (%3$s), so it is a test build. It will not update the normal way until %2$s or newer is released.', 'optima-build' ), $name, $v, $known );
			}
		}
		if ( ! $notes ) {
			return array(
				'label' => __( 'Test builds', 'optima-build' ),
				'value' => __( 'None', 'optima-build' ),
				'state' => 'good',
				'note'  => __( 'Every Optima plugin is a released version, so each one updates itself.', 'optima-build' ),
			);
		}
		return array(
			'label'     => __( 'Test builds', 'optima-build' ),
			/* translators: %d: number of plugins */
			'value'     => sprintf( _n( '%d plugin', '%d plugins', count( $notes ), 'optima-build' ), count( $notes ) ),
			'state'     => 'warn',
			/* translators: %d: number of plugins */
			'note'      => sprintf( _n( '%d plugin is a test build, so it waits for a release before it updates.', '%d plugins are test builds, so they wait for a release before they update.', count( $notes ), 'optima-build' ), count( $notes ) ),
			'list'      => $notes,
			'link'      => admin_url( 'plugins.php' ),
			'link_text' => __( 'Plugins', 'optima-build' ),
		);
	}

	/**
	 * Where each active Gravity Forms form sends its emails. Null when Gravity
	 * Forms is not running.
	 *
	 * Assumes GFAPI::get_forms() returns the active forms, each with a
	 * 'notifications' array whose items carry isActive, toType (email, field
	 * or routing) and to (addresses, merge tags, or a field id).
	 */
	public static function form_emails(): ?array {
		if ( ! class_exists( 'GFAPI' ) || ! method_exists( 'GFAPI', 'get_forms' ) ) {
			return null;
		}
		$forms   = (array) GFAPI::get_forms();
		$agency  = array_map( 'strtolower', (array) apply_filters( 'optima_build_agency_domains', array( 'optimadigitalmedia.com' ) ) );
		$live    = self::is_live();
		$admin   = (string) get_option( 'admin_email' );
		$lines   = array();
		$silent  = array();
		$ours    = array();
		foreach ( $forms as $form ) {
			if ( ! is_array( $form ) ) {
				continue;
			}
			$title = (string) ( $form['title'] ?? '' );
			/* translators: 1: form title, 2: form id */
			$label = sprintf( __( '%1$s (form %2$d)', 'optima-build' ), $title, (int) ( $form['id'] ?? 0 ) );
			$to    = array();
			foreach ( (array) ( $form['notifications'] ?? array() ) as $n ) {
				if ( ! is_array( $n ) || ( isset( $n['isActive'] ) && ! $n['isActive'] ) ) {
					continue;
				}
				$type = (string) ( $n['toType'] ?? 'email' );
				$raw  = trim( (string) ( $n['to'] ?? '' ) );
				$who  = array();
				if ( 'routing' === $type ) {
					$who[] = __( 'routing rules', 'optima-build' );
				} elseif ( 'field' === $type ) {
					/* translators: %s: field id */
					$who[] = sprintf( __( 'the address in field %s', 'optima-build' ), $raw );
				} else {
					foreach ( array_filter( array_map( 'trim', explode( ',', str_replace( '{admin_email}', $admin, $raw ) ) ) ) as $addr ) {
						// A merge tag such as {Email:3} sends to what the visitor typed in field 3.
						/* translators: %s: field id */
						$who[] = preg_match( '/^\{[^:}]*:(\d+)[^}]*\}$/', $addr, $m ) ? sprintf( __( 'the address in field %s', 'optima-build' ), $m[1] ) : $addr;
					}
				}
				if ( ! $who ) {
					continue;
				}
				$agency_only = true;
				foreach ( $who as $addr ) {
					$domain      = strtolower( (string) substr( (string) strrchr( $addr, '@' ), 1 ) );
					$agency_only = $agency_only && '' !== $domain && in_array( $domain, $agency, true );
				}
				if ( $agency_only ) {
					$ours[ $label ] = true;
				}
				$to = array_merge( $to, $who );
			}
			if ( $to ) {
				$lines[] = $label . ': ' . implode( ', ', array_unique( $to ) ) . '.';
			} else {
				$silent[] = $label;
				/* translators: %s: form title and id */
				$lines[] = sprintf( __( '%s: no email is sent.', 'optima-build' ), $label );
			}
		}
		if ( ! $lines ) {
			return array(
				'label' => __( 'Form emails go to', 'optima-build' ),
				'value' => __( 'No forms', 'optima-build' ),
				'state' => 'good',
				'note'  => __( 'Gravity Forms has no active forms.', 'optima-build' ),
			);
		}
		$problem = $live && ( $silent || $ours );
		$intro   = '';
		if ( $live && $silent ) {
			$intro .= __( 'A form on this live site sends no email, so new requests can sit unseen.', 'optima-build' ) . ' ';
		}
		if ( $live && $ours ) {
			$intro .= __( 'A form on this live site emails only Optima, not the business.', 'optima-build' ) . ' ';
		}
		return array(
			'label'     => __( 'Form emails go to', 'optima-build' ),
			'value'     => $problem ? __( 'Check the forms', 'optima-build' ) : sprintf( _n( '%d form', '%d forms', count( $lines ), 'optima-build' ), count( $lines ) ),
			'state'     => $problem ? 'warn' : 'good',
			'note'      => $intro . implode( ' ', $lines ),
			'link'      => admin_url( 'admin.php?page=gf_edit_forms' ),
			'link_text' => __( 'Forms', 'optima-build' ),
		);
	}

	/**
	 * How long ago the review totals (each platform's rating and count, typed
	 * in on Review settings) were last saved. Optima Reviews 0.5.5 stamps each
	 * save. a client site site showed 17 Google reviews while Google showed 20. Null
	 * when Optima Reviews is not running or no totals are entered.
	 *
	 * With Optima Reviews' daily Google check on (an API key and a place ID,
	 * Optima_Reviews_Places::status()): when it works the note says so, and when
	 * it has failed for three days it is a look with the reason and a link to
	 * Review settings. While the check is off, nothing changes.
	 */
	public static function review_totals(): ?array {
		if ( ! class_exists( 'Optima_Reviews_Settings' ) ) {
			return null;
		}
		$link = array(
			'link'      => admin_url( 'admin.php?page=optima-reviews-settings' ),
			'link_text' => __( 'Review settings', 'optima-build' ),
		);
		$auto = class_exists( 'Optima_Reviews_Places' ) && method_exists( 'Optima_Reviews_Places', 'status' ) ? (array) Optima_Reviews_Places::status() : array( 'on' => false );
		if ( ! empty( $auto['on'] ) && (int) ( $auto['failing_days'] ?? 0 ) >= 3 ) {
			return array(
				'label' => __( 'Review totals', 'optima-build' ),
				'value' => __( 'Google check failing', 'optima-build' ),
				'state' => 'warn',
				/* translators: 1: number of days, 2: what went wrong, in plain words. */
				'note'  => trim( sprintf( __( 'The daily Google check has not worked for %1$d days. %2$s', 'optima-build' ), (int) $auto['failing_days'], (string) ( $auto['error'] ?? '' ) ) ),
			) + $link;
		}
		$profiles = (array) ( Optima_Reviews_Settings::get()['profiles'] ?? array() );
		$counted  = array_filter( $profiles, static fn( $p ) => is_array( $p ) && (int) ( $p['count'] ?? 0 ) > 0 );
		if ( ! $counted ) {
			return null;
		}
		$stamp = (int) get_option( 'optima_reviews_totals_updated', 0 );
		if ( ! $stamp ) {
			return array(
				'label' => __( 'Review totals', 'optima-build' ),
				'value' => __( 'Not known', 'optima-build' ),
				'state' => 'warn',
				'note'  => __( 'The site does not know when the review counts were last checked. Update the totals once to start tracking.', 'optima-build' ),
			) + $link;
		}
		$days = (int) floor( ( time() - $stamp ) / DAY_IN_SECONDS );
		$old  = $days > 30;
		return array(
			'label' => __( 'Review totals', 'optima-build' ),
			/* translators: %d: days */
			'value' => 0 === $days ? __( 'Today', 'optima-build' ) : sprintf( _n( '%d day ago', '%d days ago', $days, 'optima-build' ), $days ),
			'state' => $old ? 'warn' : 'good',
			'note'  => $old ? __( 'The review counts on the site have not been updated in over a month. Check each platform and type in its current rating and count.', 'optima-build' ) : ( ! empty( $auto['working'] ) ? __( 'Google is checked every day.', 'optima-build' ) : __( 'The review counts on the site were updated in the last month.', 'optima-build' ) ),
		) + ( $old ? $link : array() );
	}

	/**
	 * Leftovers in the page tree that put stray or broken addresses on the
	 * site (law-site blueprint, release 2): a page whose parent is in the
	 * trash (its address hangs off a page visitors cannot open), a second
	 * page titled Home that is not the front page, and published content
	 * whose address ends in -copy or -2 (a duplicate made by copying a page
	 * or reusing a slug). Reads the database only.
	 */
	public static function page_tree(): array {
		global $wpdb;
		$lines = array();
		$link  = '';

		// 1. Pages under a trashed parent.
		$orphans = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT c.ID, c.post_title, p.post_title AS parent_title FROM {$wpdb->posts} c INNER JOIN {$wpdb->posts} p ON c.post_parent = p.ID
			WHERE c.post_type = 'page' AND c.post_status IN ( 'publish', 'private', 'future', 'pending', 'draft' ) AND p.post_status = 'trash' LIMIT 20"
		);
		foreach ( (array) $orphans as $row ) {
			/* translators: 1: page title, 2: parent page title */
			$lines[] = sprintf( __( '"%1$s" sits under "%2$s", which is in the trash. Restore the parent or move the page.', 'optima-build' ), (string) $row->post_title, (string) $row->parent_title );
			$link    = $link ? $link : admin_url( 'edit.php?post_type=page' );
		}

		// 2. A second page titled Home.
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$homes = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND LOWER( TRIM( post_title ) ) = 'home' ORDER BY ID LIMIT 20"
		);
		$homes = array_map( 'intval', (array) $homes );
		$extra = $front ? array_values( array_diff( $homes, array( $front ) ) ) : ( count( $homes ) > 1 ? $homes : array() );
		foreach ( $extra as $id ) {
			/* translators: %s: page address */
			$lines[] = sprintf( __( 'A page titled Home at %s is not the front page. Visitors and search engines can reach a second home page.', 'optima-build' ), wp_make_link_relative( (string) get_permalink( $id ) ) );
			$link    = $link ? $link : admin_url( 'edit.php?post_type=page' );
		}

		// 3. Published copies: an address ending in -copy or -2.
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		if ( $types ) {
			$in     = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
			$copies = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ( {$in} ) AND ( post_name LIKE %s OR post_name LIKE %s ) ORDER BY ID LIMIT 20", array_merge( $types, array( '%-copy', '%-2' ) ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
			);
			foreach ( (array) $copies as $row ) {
				/* translators: %s: page address */
				$lines[] = sprintf( __( '%s is published and its address ends like a copy. Check it is not a duplicate of another page; if it is, unpublish it and redirect its address.', 'optima-build' ), wp_make_link_relative( (string) get_permalink( (int) $row->ID ) ) );
				$link    = $link ? $link : admin_url( 'edit.php?post_type=' . get_post_type( (int) $row->ID ) );
			}
		}

		if ( ! $lines ) {
			return array(
				'label' => __( 'Page tree', 'optima-build' ),
				'value' => __( 'Clean', 'optima-build' ),
				'state' => 'good',
				'note'  => __( 'No pages under a trashed parent, one Home page, and no published copies.', 'optima-build' ),
			);
		}
		return array(
			'label'     => __( 'Page tree', 'optima-build' ),
			/* translators: %d: number of problems */
			'value'     => sprintf( _n( '%d to check', '%d to check', count( $lines ), 'optima-build' ), count( $lines ) ),
			'state'     => 'warn',
			/* translators: %d: number of problems */
			'note'      => sprintf( _n( '%d page needs a look: it can show visitors a stray or broken address.', '%d pages need a look: they can show visitors stray or broken addresses.', count( $lines ), 'optima-build' ), count( $lines ) ),
			'list'      => $lines,
			'link'      => $link,
			'link_text' => __( 'Pages', 'optima-build' ),
		);
	}

	/**
	 * @return array<int, array{label:string, value:string, state:string, note:string}>
	 *         state is good | warn | bad.
	 */
	/**
	 * The failed-login limit (rule 19: login attempts limited), set by Optima
	 * Core's protection switch `login_limit`.
	 *
	 * @return array{label:string, value:string, state:string, note:string, link?:string, link_text?:string}
	 */
	public static function login_limit(): array {
		$label = __( 'Failed-login limit', 'optima-build' );
		$link  = array(
			'link'      => admin_url( 'admin.php?page=optima&tab=protect' ),
			'link_text' => __( 'Spam protection', 'optima-build' ),
		);
		if ( ! class_exists( 'Optima_Core_Protection' ) || ! class_exists( 'Optima_Core_Login_Limit' ) ) {
			return array(
				'label' => $label,
				'value' => __( 'Off', 'optima-build' ),
				'state' => 'warn',
				'note'  => __( 'Optima Core limits failed logins, and this site does not run a version that does. Update Optima Core.', 'optima-build' ),
			);
		}
		if ( Optima_Core_Protection::on( 'login_limit' ) ) {
			return array(
				'label' => $label,
				'value' => __( 'On', 'optima-build' ),
				'state' => 'good',
				'note'  => __( 'After 5 failed logins in 15 minutes, that address or username waits 15 minutes.', 'optima-build' ),
			);
		}
		return array(
			'label' => $label,
			'value' => __( 'Off', 'optima-build' ),
			'state' => 'warn',
			'note'  => __( 'Password guessing is not slowed down. Turn it back on unless the site\'s decisions log says why it is off.', 'optima-build' ),
		) + $link;
	}

	public static function checks(): array {
		global $wp_version;
		$out = array();

		$updates = 0;
		$plugins = get_site_transient( 'update_plugins' );
		if ( is_object( $plugins ) && ! empty( $plugins->response ) ) {
			$updates += count( (array) $plugins->response );
		}
		$core = get_site_transient( 'update_core' );
		$core_update = false;
		if ( is_object( $core ) && ! empty( $core->updates ) ) {
			foreach ( $core->updates as $u ) {
				if ( isset( $u->response ) && 'upgrade' === $u->response ) {
					$core_update = true;
				}
			}
		}

		$out[] = array(
			'label' => __( 'WordPress', 'optima-build' ),
			'value' => (string) $wp_version,
			'state' => $core_update ? 'warn' : 'good',
			'note'  => $core_update ? __( 'A newer version is available.', 'optima-build' ) : __( 'Up to date.', 'optima-build' ),
		);
		$php_ok = version_compare( PHP_VERSION, '8.1', '>=' );
		$out[]  = array(
			'label' => __( 'PHP', 'optima-build' ),
			'value' => PHP_VERSION,
			'state' => $php_ok ? 'good' : 'warn',
			'note'  => $php_ok ? __( 'Supported.', 'optima-build' ) : __( 'Ask the host to move to PHP 8.1 or newer.', 'optima-build' ),
		);
		$out[] = array(
			'label' => __( 'Updates waiting', 'optima-build' ),
			'value' => (string) $updates,
			'state' => $updates ? 'warn' : 'good',
			'note'  => $updates ? __( 'Plugins with an update ready.', 'optima-build' ) : __( 'Nothing waiting.', 'optima-build' ),
		);
		$https = 0 === strpos( home_url(), 'https://' );
		$out[] = array(
			'label' => __( 'HTTPS', 'optima-build' ),
			'value' => $https ? __( 'Yes', 'optima-build' ) : __( 'No', 'optima-build' ),
			'state' => $https ? 'good' : 'bad',
			'note'  => $https ? __( 'The site loads over HTTPS.', 'optima-build' ) : __( 'The site address is not HTTPS.', 'optima-build' ),
		);
		$out[] = self::search_engines();
		$env   = self::environment_type_row( self::on_wp_engine(), defined( 'WP_ENVIRONMENT_TYPE' ) );
		if ( $env ) {
			$out[] = $env;
		}
		// The failed-login limit moved to the Security group (Optima_Hub_Security::rows()).

		if ( class_exists( 'Optima_Hub_Mail' ) ) {
			// A saved token or password the site's security keys can no longer read is a fix, not "Host mail".
			$out[] = class_exists( 'Optima_Hub_Secret' ) && Optima_Hub_Secret::UNREADABLE === Optima_Hub_Secret::mail_state()
				? Optima_Hub_Secret::mail_row( Optima_Hub_Mail::url() )
				: Optima_Hub_Mail::check();
		}
		if ( class_exists( 'Optima_Hub_Themes' ) && method_exists( 'Optima_Hub_Themes', 'health_row' ) ) {
			$theme = Optima_Hub_Themes::health_row();
			if ( $theme ) {
				$out[] = $theme;
			}
		}

		// Hidden upload fields, from Optima Forms Guard 0.3.0+.
		if ( class_exists( 'Optima_Forms_Guard' ) && method_exists( 'Optima_Forms_Guard', 'upload_check' ) ) {
			$out[] = Optima_Forms_Guard::upload_check();
		}

		$forms = self::form_emails();
		if ( $forms ) {
			$out[] = $forms;
		}
		// Whether the form emails actually went out, and the nightly form test.
		if ( class_exists( 'Optima_Hub_Form_Mail' ) ) {
			$sent = Optima_Hub_Form_Mail::row();
			if ( $sent ) {
				$out[] = $sent;
			}
		}
		if ( class_exists( 'Optima_Hub_Form_Test' ) ) {
			$test = Optima_Hub_Form_Test::row();
			if ( $test ) {
				$out[] = $test;
			}
		}
		$out[]   = self::test_builds();
		if ( class_exists( 'Optima_Hub_Plugins' ) ) {
			$out[] = Optima_Hub_Plugins::check();
		}
		$channel = self::release_channel();
		if ( $channel ) {
			$out[] = $channel;
		}
		$reviews = self::review_totals();
		if ( $reviews ) {
			$out[] = $reviews;
		}
		$out[] = self::page_tree();

		// WordPress's own Site Health, run daily by Optima Build and listed by name (Optima_Hub_WP_Health).
		$out[] = class_exists( 'Optima_Hub_WP_Health' ) ? Optima_Hub_WP_Health::row() : array(
			'label' => __( 'WordPress checks', 'optima-build' ),
			'value' => __( 'Not checked yet', 'optima-build' ),
			'state' => 'warn',
			'note'  => __( 'Open Tools, Site Health once to run WordPress\'s own check.', 'optima-build' ),
		);
		return self::settle( $out );
	}

	/**
	 * The Security group (rule 19): Optima Core's switches and the rest of the
	 * baseline, for people who can manage the site. Empty for anyone else.
	 *
	 * @return array<int, array{label:string, value:string, state:string, note:string, link?:string, link_text?:string}>
	 */
	public static function security_checks(): array {
		return class_exists( 'Optima_Hub_Security' ) ? Optima_Hub_Security::visible_rows() : array( self::login_limit() );
	}

	/** Every check on Site health, all groups (Basics, Security, AI search), for the status line and Updates. */
	public static function every_check(): array {
		return array_merge( self::checks(), self::security_checks(), self::ai_checks() );
	}

	/**
	 * A staging copy, the way Optima Core's staging guard reads it (it also honors
	 * OPTIMA_STAGING in wp-config.php); this class's own reading without Core.
	 */
	public static function staging_copy(): bool {
		return class_exists( 'Optima_Core_Staging' ) ? Optima_Core_Staging::is_staging() : self::is_staging();
	}

	/**
	 * Rows that need nobody count as fine (Joy, 2026-12-15): on a staging copy,
	 * search engines and AI tools hidden is what staging should be, and a row
	 * whose only words are "for the host, nothing to do here" has nothing to do.
	 * The rule is Optima_Hub_Update_Report::grade(), so Site health, Overview and
	 * Updates count the same way.
	 *
	 * @param array<int,array> $rows
	 * @return array<int,array>
	 */
	public static function settle( array $rows ): array {
		$staging = self::staging_copy();
		foreach ( $rows as $i => $row ) {
			if ( 'good' !== ( $row['state'] ?? '' ) && 'ok' === Optima_Hub_Update_Report::grade( $row, $staging ) ) {
				$rows[ $i ]['state'] = 'good';
				if ( $staging && ! empty( $row['staging_note'] ) ) {
					$rows[ $i ]['note'] = (string) $row['staging_note'];
				}
			}
		}
		return $rows;
	}

	/**
	 * How ready the site is for AI search (ChatGPT, Google AI answers,
	 * Perplexity, Claude). Each check reads WordPress itself; nothing is sent.
	 * Works with or without the AI search feature (optima-aeo) turned on, and
	 * counts what the theme or Optima Core already does.
	 *
	 * @return array<int, array{label:string, value:string, state:string, note:string, link?:string, link_text?:string}>
	 */
	public static function ai_checks(): array {
		$out    = array();
		$aeo    = class_exists( 'Optima_AEO' );
		$set    = $aeo ? admin_url( 'admin.php?page=optima-ai-search' ) : Optima_Hub_Admin::url( 'features' );
		$set_tx = $aeo ? __( 'AI search settings', 'optima-build' ) : __( 'Turn on AI search', 'optima-build' );

		// 1. Crawlers allowed.
		$file    = file_exists( ABSPATH . 'robots.txt' );
		$blocked = self::blocked_ai_bots();
		$public  = '1' === (string) get_option( 'blog_public' );
		if ( ! $public ) {
			$out[] = array(
				'id'           => 'ai-hidden',
				'label'        => __( 'AI crawlers', 'optima-build' ),
				'value'        => __( 'Hidden', 'optima-build' ),
				'state'        => 'warn',
				'note'         => __( 'Search engines are switched off in Settings, Reading, so AI tools are kept out too. Right for staging only.', 'optima-build' ),
				'staging_note' => __( 'Hidden from AI tools, which is right for a staging copy. The live site lets them in.', 'optima-build' ),
			);
		} elseif ( $file ) {
			$safe  = '' === Optima_Hub_Robots::blocker();
			$out[] = array(
				'label'     => __( 'AI crawlers', 'optima-build' ),
				'value'     => $safe ? __( 'File in the way', 'optima-build' ) : __( 'Check by hand', 'optima-build' ),
				'state'     => 'warn',
				'note'      => $safe ? __( 'A robots.txt file on the server hides WordPress\'s version and everything Optima adds to it. Switching is safe: no rule would be lost.', 'optima-build' ) : __( 'A robots.txt file on the server overrides WordPress, and it has rules of its own. Review it before switching.', 'optima-build' ),
				'link'      => Optima_Hub_Robots::url(),
				'link_text' => $safe ? __( 'Switch to WordPress\'s robots.txt', 'optima-build' ) : __( 'Review the file', 'optima-build' ),
			);
		} elseif ( $blocked ) {
			/* translators: %s: crawler names */
			$out[] = array( 'label' => __( 'AI crawlers', 'optima-build' ), 'value' => __( 'Blocked', 'optima-build' ), 'state' => 'bad', 'note' => sprintf( __( 'robots.txt blocks %s.', 'optima-build' ), implode( ', ', $blocked ) ), 'link' => $set, 'link_text' => $set_tx );
		} else {
			$named = $aeo || function_exists( 'optima_llms_txt' );
			$out[] = array( 'label' => __( 'AI crawlers', 'optima-build' ), 'value' => __( 'Welcome', 'optima-build' ), 'state' => 'good', 'note' => $named ? __( 'robots.txt names the AI search tools and lets them in.', 'optima-build' ) : __( 'Nothing blocks them. Turning on AI search names them outright.', 'optima-build' ) );
		}

		// 2. The plain-text guide.
		$llms  = ( $aeo && Optima_AEO::settings()['llms'] ) || function_exists( 'optima_llms_txt' ) || file_exists( ABSPATH . 'llms.txt' );
		$out[] = array(
			'label' => __( 'AI reading guide (llms.txt)', 'optima-build' ),
			'value' => $llms ? __( 'Published', 'optima-build' ) : __( 'Missing', 'optima-build' ),
			'state' => $llms ? 'good' : 'warn',
			'note'  => $llms ? __( 'A plain-text summary of the site is at /llms.txt.', 'optima-build' ) : __( 'There is no /llms.txt for AI tools to read.', 'optima-build' ),
		) + ( $llms ? array() : array( 'link' => $set, 'link_text' => $set_tx ) );

		// 3. Structured data.
		// Optima themes that print their own JSON-LD (Optima Digital's optima_head(), Recon's recon_head()) count too.
		$schema = class_exists( 'Optima_Schema' ) || function_exists( 'optima_head' ) || function_exists( 'recon_head' ) || current_theme_supports( 'optima-seo-head' ) || defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' );
		$out[]  = array(
			'label' => __( 'Structured data', 'optima-build' ),
			'value' => $schema ? __( 'On', 'optima-build' ) : __( 'Missing', 'optima-build' ),
			'state' => $schema ? 'good' : 'bad',
			'note'  => $schema ? __( 'Pages tell search and AI tools who the business is, in their own format.', 'optima-build' ) : __( 'No schema found. Turn on Business info and SEO.', 'optima-build' ),
		) + ( $schema ? array() : array( 'link' => Optima_Hub_Admin::url( 'features' ), 'link_text' => __( 'Features', 'optima-build' ) ) );

		// 4. Business details complete (Optima Core sites).
		if ( class_exists( 'Optima_Core_Business' ) ) {
			$b       = (array) Optima_Core_Business::get();
			$missing = array_keys( array_filter( array( 'name' => $b['name'] ?? '', 'phone' => $b['phone'] ?? '', 'city' => $b['city'] ?? '' ), static fn( $v ) => '' === trim( (string) $v ) ) );
			$out[]   = array(
				'label' => __( 'Business details', 'optima-build' ),
				'value' => $missing ? __( 'Incomplete', 'optima-build' ) : __( 'Complete', 'optima-build' ),
				'state' => $missing ? 'warn' : 'good',
				/* translators: %s: missing fields */
				'note'  => $missing ? sprintf( __( 'Missing: %s. AI tools match these against Google and directories.', 'optima-build' ), implode( ', ', $missing ) ) : __( 'Name, phone and city are filled in.', 'optima-build' ),
			) + ( $missing ? array( 'link' => admin_url( 'admin.php?page=optima&tab=business' ), 'link_text' => __( 'Business details', 'optima-build' ) ) : array() );
		}

		// 5. Direct answers on pages: what the key pages actually print.
		$scan = self::answer_scan();
		$hub  = post_type_exists( 'faq' ) ? (int) ( wp_count_posts( 'faq' )->publish ?? 0 ) : 0;
		if ( null === $scan ) {
			$out[] = array( 'label' => __( 'Pages that answer questions', 'optima-build' ), 'value' => __( 'Checking', 'optima-build' ), 'state' => 'warn', 'note' => __( 'Looking through the main pages for questions and answers. Refresh in a minute.', 'optima-build' ) );
		} elseif ( ! $scan['checked'] ) {
			$out[] = array( 'label' => __( 'Pages that answer questions', 'optima-build' ), 'value' => __( 'Could not check', 'optima-build' ), 'state' => 'warn', 'note' => __( 'The site could not load its own pages (a password or firewall on staging does this). It tries again in 30 minutes.', 'optima-build' ) );
		} else {
			$good  = $scan['found'] >= min( 3, $scan['checked'] ) || $hub >= 5;
			$bits  = array(
				/* translators: 1: pages with answers, 2: pages checked */
				sprintf( __( '%1$d of %2$d main pages answer questions', 'optima-build' ), $scan['found'], $scan['checked'] ),
			);
			if ( $hub ) {
				/* translators: %d: FAQ count */
				$bits[] = sprintf( _n( '%d FAQ', '%d FAQs', $hub, 'optima-build' ), $hub );
			}
			// When each page was checked, not when the count was made: the count is
			// made fresh every time, so "5 minutes ago" alone hid checks from the morning.
			$newest = human_time_diff( (int) $scan['time'] );
			$oldest = human_time_diff( (int) ( $scan['oldest'] ?? $scan['time'] ) );
			/* translators: 1: time since the newest page check, 2: time since the oldest */
			$bits[] = $newest === $oldest ? sprintf( __( 'pages checked %s ago', 'optima-build' ), $newest ) : sprintf( __( 'pages checked %1$s to %2$s ago', 'optima-build' ), $newest, $oldest );
			$redo   = (int) ( $scan['changed'] ?? 0 );
			if ( ! $redo ) {
				$again = '';
			} elseif ( empty( $scan['blocked'] ) ) {
				/* translators: %d: pages being checked again */
				$again = ' ' . sprintf( _n( '%d page changed and is being checked again.', '%d pages changed and are being checked again.', $redo, 'optima-build' ), $redo );
			} else {
				/* translators: %d: pages waiting for a visit */
				$again = ' ' . sprintf( _n( '%d page changed. The site can\'t load its own pages, so it is checked again the next time someone opens it.', '%d pages changed. The site can\'t load its own pages, so each is checked again the next time someone opens it.', $redo, 'optima-build' ), $redo );
			}
			$out[]  = array(
				'label' => __( 'Pages that answer questions', 'optima-build' ),
				/* translators: 1: pages with answers, 2: pages checked */
				'value' => sprintf( __( '%1$d of %2$d pages', 'optima-build' ), $scan['found'], $scan['checked'] ),
				'state' => $good ? 'good' : 'warn',
				'note'  => ucfirst( implode( ', ', $bits ) ) . '.' . $again . ( $good ? '' : ' ' . __( 'AI tools quote short, direct answers. Add questions to the pages that bring in business.', 'optima-build' ) ),
			) + ( $good ? array() : array( 'link' => $set, 'link_text' => $set_tx ) );
		}

		// 6. Fresh content.
		$last = get_posts( array( 'numberposts' => 1, 'post_status' => 'publish', 'orderby' => 'modified', 'order' => 'DESC' ) );
		if ( $last ) {
			$days  = (int) floor( ( time() - (int) get_post_modified_time( 'U', true, $last[0] ) ) / DAY_IN_SECONDS );
			$state = $days <= 60 ? 'good' : ( $days <= 180 ? 'warn' : 'bad' );
			/* translators: %d: days */
			$out[] = array( 'label' => __( 'Fresh content', 'optima-build' ), 'value' => 0 === $days ? __( 'Today', 'optima-build' ) : sprintf( _n( '%d day ago', '%d days ago', $days, 'optima-build' ), $days ), 'state' => $state, 'note' => 'good' === $state ? __( 'A post was published or updated recently.', 'optima-build' ) : __( 'AI tools favor current pages. Publish or refresh a post.', 'optima-build' ) );
		} else {
			$out[] = array( 'label' => __( 'Fresh content', 'optima-build' ), 'value' => __( 'No posts', 'optima-build' ), 'state' => 'warn', 'note' => __( 'Posts that answer customers\' questions are what AI tools cite most.', 'optima-build' ) );
		}

		// 7. Named authors with a bio.
		$recent = get_posts( array( 'numberposts' => 10, 'post_status' => 'publish' ) );
		if ( $recent ) {
			$with  = count( array_filter( $recent, static fn( $p ) => '' !== trim( (string) get_the_author_meta( 'description', (int) $p->post_author ) ) ) );
			$share = $with / count( $recent );
			$out[] = array(
				'label' => __( 'Real authors', 'optima-build' ),
				/* translators: 1: posts with a bio, 2: posts checked */
				'value' => sprintf( __( '%1$d of %2$d', 'optima-build' ), $with, count( $recent ) ),
				'state' => $share >= 0.8 ? 'good' : 'warn',
				'note'  => $share >= 0.8 ? __( 'Recent posts are signed by a person with a bio.', 'optima-build' ) : ( class_exists( 'Optima_Team' ) ? __( 'Give each post a byline from People, with a short bio on the profile.', 'optima-build' ) : __( 'Add a short bio to each author\'s profile (Users, Profile, Biographical Info).', 'optima-build' ) ),
			) + ( $share >= 0.8 ? array() : ( class_exists( 'Optima_Team' ) ? array( 'link' => admin_url( 'admin.php?page=optima-team' ), 'link_text' => __( 'People', 'optima-build' ) ) : array( 'link' => admin_url( 'users.php' ), 'link_text' => __( 'Users', 'optima-build' ) ) ) );
		}
		return self::settle( $out );
	}

	/** @return string[] Key AI crawlers that robots.txt sends away from the whole site. */
	private static function blocked_ai_bots(): array {
		$public = '1' === (string) get_option( 'blog_public' );
		$text   = "User-agent: *\n" . ( $public ? "Disallow: /wp-admin/\n" : "Disallow: /\n" );
		$text   = (string) apply_filters( 'robots_txt', $text, $public );
		$groups = array();
		$agents = array();
		$rules  = false;
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line = trim( preg_replace( '/#.*/', '', $line ) );
			if ( preg_match( '/^user-agent:\s*(.+)$/i', $line, $m ) ) {
				if ( $rules ) {
					$agents = array();
					$rules  = false;
				}
				$agents[] = strtolower( trim( $m[1] ) );
			} elseif ( preg_match( '/^(dis)?allow:\s*(.*)$/i', $line, $m ) ) {
				$rules = true;
				foreach ( $agents as $a ) {
					$groups[ $a ][] = array( '' !== $m[1], trim( $m[2] ) );
				}
			}
		}
		$blocked = array();
		foreach ( array( 'OAI-SearchBot', 'PerplexityBot', 'Claude-SearchBot', 'GPTBot' ) as $bot ) {
			$g = $groups[ strtolower( $bot ) ] ?? ( $groups['*'] ?? array() );
			$all_out = false;
			$root_in = false;
			foreach ( $g as list( $dis, $path ) ) {
				if ( $dis && '/' === $path ) {
					$all_out = true;
				}
				if ( ! $dis && '/' === $path ) {
					$root_in = true;
				}
			}
			if ( $all_out && ! $root_in ) {
				$blocked[] = $bot;
			}
		}
		return $blocked;
	}
}
