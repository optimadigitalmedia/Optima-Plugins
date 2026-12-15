<?php
/**
 * Turning features on and off, and rolling one back.
 *
 * - Turn on: install the latest release from GitHub if the plugin is missing,
 *   then activate it (and any feature it requires).
 * - Turn off: deactivate. Nothing is deleted, so settings and content stay.
 * - Go back: reinstall the release before the one installed, and hold
 *   auto-updates for that plugin until a release newer than the one we left.
 *
 * Every action needs an operator (see Optima_Hub_Access) and is written to a
 * short log shown on the Features screen.
 *
 * @package Optima_Build
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Hub_Features {

	const ACTION   = 'optima_hub_feature';
	const HOLD_KEY = 'optima_hub_update_holds';
	const LOG_KEY  = 'optima_hub_log';

	public static function boot(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'optima_hub_refresh_versions', array( __CLASS__, 'refresh' ) );
		add_action( 'admin_init', array( __CLASS__, 'auto_update_sweep' ) );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'hold_updates' ), 20, 2 );
		// Every Optima plugin update lands in Recent changes, however it ran (Update now, WordPress's
		// own screen, or the background auto-update), so Last update is never out of date.
		add_action( 'upgrader_process_complete', array( __CLASS__, 'log_upgrade' ), 20, 2 );
		// The small mono line in every Optima screen's header strip (kit 1.11.0.0, the Recon
		// look): when the versions were last checked. One stored time, nothing fetched.
		add_filter( 'optima_admin_head_meta', array( __CLASS__, 'head_meta' ) );
	}

	/** The header strip's small line: "Last checked 5 minutes ago", or what another plugin set. */
	public static function head_meta( $meta ): string {
		return '' !== (string) $meta ? (string) $meta : self::checked_words();
	}

	/**
	 * @param mixed $upgrader
	 * @param array $extra
	 */
	public static function log_upgrade( $upgrader, $extra ): void {
		if ( ! is_array( $extra ) || 'plugin' !== ( $extra['type'] ?? '' ) || 'update' !== ( $extra['action'] ?? '' ) ) {
			return;
		}
		if ( doing_action( 'admin_post_' . self::ACTION ) ) {
			return; // handle() logs its own updates.
		}
		$files = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
		foreach ( $files as $file ) {
			$slug = dirname( (string) $file );
			if ( 0 !== strpos( $slug, 'optima-' ) ) {
				continue;
			}
			$data = function_exists( 'get_plugin_data' ) && file_exists( WP_PLUGIN_DIR . '/' . $file ) ? get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false ) : array();
			self::log( $slug, 'update', true, '> ' . (string) ( $data['Version'] ?? '' ) );
		}
	}

	public static function file( string $slug ): string {
		return $slug . '/' . $slug . '.php';
	}

	/**
	 * Status for one feature.
	 *
	 * 'test' is true when the update offered is a test release (a GitHub
	 * pre-release), which only a site on the test channel is offered.
	 *
	 * @return array{state:string, version:string, update:string, test:bool, previous:string, checked:int}
	 */
	public static function status( string $slug ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$file    = self::file( $slug );
		$plugins = get_plugins();
		if ( ! isset( $plugins[ $file ] ) ) {
			return array( 'state' => 'missing', 'version' => '', 'update' => '', 'test' => false, 'previous' => '', 'checked' => 0 );
		}
		$version  = (string) $plugins[ $file ]['Version'];
		$updates  = get_site_transient( 'update_plugins' );
		$update   = ( is_object( $updates ) && isset( $updates->response[ $file ]->new_version ) ) ? (string) $updates->response[ $file ]->new_version : '';
		$test     = '' !== $update && ! empty( $updates->response[ $file ]->prerelease );
		$previous = '';
		foreach ( Optima_Hub_Catalog::releases( $slug ) as $release ) {
			if ( version_compare( $release['version'], $version, '<' ) ) {
				$previous = $release['version'];
				break;
			}
		}
		return array(
			'state'    => is_plugin_active( $file ) ? 'on' : 'off',
			'version'  => $version,
			'update'   => $update,
			'test'     => $test,
			'previous' => $previous,
			// When WordPress last asked for new versions: "Up to date" only shows once it has.
			'checked'  => is_object( $updates ) ? (int) ( $updates->last_checked ?? 0 ) : 0,
		);
	}

	/** WordPress's own one-click update for this feature, or '' when it cannot run here. */
	public static function update_url( string $slug ): string {
		$file = self::file( $slug );
		if ( '' === $file || ! current_user_can( 'update_plugins' ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			return '';
		}
		return wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $file ) ), 'upgrade-plugin_' . $file );
	}

	/** The form button for one action, posted to admin-post.php. */
	public static function button( string $slug, string $do, string $label, string $class = 'button' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sh-inline">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">'
			. '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">'
			. wp_nonce_field( self::ACTION . $slug . $do, '_wpnonce', true, false )
			. '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Ask again for new features and versions. Each Optima plugin keeps its own
	 * release lookup for six hours, and WordPress keeps its update list for
	 * twelve: drop both, so a release published minutes ago shows as
	 * "Update ready" now.
	 */
	public static function refresh(): void {
		Optima_Hub_Catalog::flush();
		Optima_Hub_Health::forget_scan();
		delete_transient( 'optima_updater_feed' ); // The release list every Optima plugin shares.
		foreach ( array_merge( array( 'optima-build' ), array_keys( Optima_Hub_Catalog::features() ) ) as $feature_slug ) {
			delete_transient( Optima_Hub_Access::updater_key( $feature_slug, 'stable' ) );
			delete_transient( Optima_Hub_Access::updater_key( $feature_slug, 'test' ) );
		}
		if ( ! function_exists( 'wp_clean_plugins_cache' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php'; // Not loaded when this runs from cron.
		}
		wp_clean_plugins_cache( true );
		delete_site_transient( 'update_plugins' );
		if ( ! function_exists( 'wp_update_plugins' ) ) {
			require_once ABSPATH . WPINC . '/update.php';
		}
		wp_update_plugins();
		// The theme too, when it updates itself from its own repo (Optima_Hub_Themes).
		Optima_Hub_Themes::forget();
		delete_site_transient( 'update_themes' );
		wp_update_themes();
		update_option( self::CHECKED, time(), false );
	}

	/** When Build last asked GitHub for new versions (the Check for new versions button, or by itself). */
	const CHECKED = 'optima_hub_checked';

	/** When the release list was last asked for, as a Unix time; 0 when never. */
	public static function last_checked(): int {
		return (int) get_option( self::CHECKED, 0 );
	}

	/**
	 * Overview and Updates call this as they open: a release list older than an
	 * hour is asked for again right then, so neither screen ever says "no
	 * updates" while one is waiting (dashboard audit, Overview). One check at a
	 * time; a check that fails leaves the old list and the old time.
	 *
	 * @return int When the list was last checked.
	 */
	public static function ensure_fresh(): int {
		$at = self::last_checked();
		// WordPress drops its update list whenever a plugin is turned on or off; with
		// no list, every feature would read "up to date". That counts as stale too.
		$list  = get_site_transient( 'update_plugins' );
		$fresh = $at && time() - $at < self::STALE_AFTER && is_object( $list ) && ! empty( $list->last_checked );
		if ( $fresh || get_transient( 'optima_hub_refreshing' ) || ! current_user_can( Optima_Hub_Lock::VIEW ) ) {
			return $at;
		}
		set_transient( 'optima_hub_refreshing', 1, 2 * MINUTE_IN_SECONDS );
		self::refresh();
		delete_transient( 'optima_hub_refreshing' );
		return self::last_checked();
	}

	/** "Checked 5 minutes ago", or "Not checked yet". */
	public static function checked_words(): string {
		$at = self::last_checked();
		return $at
			/* translators: %s: time since, e.g. "5 minutes" */
			? sprintf( __( 'Last checked %s ago', 'optima-build' ), human_time_diff( $at ) )
			: __( 'Not checked yet', 'optima-build' );
	}

	/** How old the last version check may get before the Features screen asks again by itself. */
	const STALE_AFTER = HOUR_IN_SECONDS;

	/**
	 * When the Features screen opens on a version check older than an hour,
	 * queue a fresh one in the background (WordPress cron), so the page never
	 * waits on it and the "Up to date" marks are current on the next look.
	 */
	public static function refresh_if_stale( int $checked ): void {
		unset( $checked ); // Kept for older callers; ensure_fresh() reads its own time.
		self::ensure_fresh();
	}

	public static function handle(): void {
		$slug = sanitize_key( wp_unslash( (string) ( $_POST['slug'] ?? '' ) ) );
		$do   = sanitize_key( wp_unslash( (string) ( $_POST['do'] ?? '' ) ) );
		check_admin_referer( self::ACTION . $slug . $do );
		if ( ! Optima_Hub_Access::is_operator() ) {
			wp_die( esc_html__( 'Only the people who look after this site can change its features.', 'optima-build' ), 403 );
		}
		$features = Optima_Hub_Catalog::features();
		if ( 'refresh' === $do ) {
			self::refresh();
			self::back( __( 'Checked for new features and versions.', 'optima-build' ), 'success', 'updates' );
		}
		if ( 'channel' === $do ) {
			if ( Optima_Hub_Access::channel_fixed() ) {
				self::back( __( 'The release channel is set in wp-config.php (OPTIMA_HUB_CHANNEL), so it cannot be changed here.', 'optima-build' ), 'error', 'updates' );
			}
			$to = 'test' === Optima_Hub_Access::channel() ? 'stable' : 'test';
			Optima_Hub_Access::set_channel( $to );
			self::log( 'optima-build', 'channel', true, $to );
			// Every cached answer was picked for the old channel: ask again now.
			self::refresh();
			self::back(
				'test' === $to
					? __( 'Get test versions: on. This site now gets each release first, before the client sites.', 'optima-build' )
					: __( 'Get test versions: off. This site now gets releases after they are checked on the test site.', 'optima-build' ),
				'success',
				'updates'
			);
		}
		if ( 'recheck' === $do ) {
			Optima_Hub_Health::forget_scan();
			delete_transient( 'health-check-site-status-result' );
			self::back( __( 'Site health checked again.', 'optima-build' ), 'success', 'updates' );
		}
		if ( 'update' === $do ) {
			// Optima Build itself, or any installed feature: updated here, back to Updates.
			if ( 'optima-build' !== $slug && ! isset( $features[ $slug ] ) ) {
				self::back( __( 'That feature is not in the list.', 'optima-build' ), 'error', 'updates' );
			}
			$name   = 'optima-build' === $slug ? __( 'Optima Build', 'optima-build' ) : (string) $features[ $slug ]['name'];
			$from   = self::status( $slug )['version'];
			$result = self::update_plugin( $slug );
			if ( is_wp_error( $result ) ) {
				self::log( $slug, 'update', false, $result->get_error_message() );
				/* translators: 1: feature name, 2: error */
				self::back( sprintf( __( '%1$s did not update: %2$s', 'optima-build' ), $name, $result->get_error_message() ), 'error', 'updates' );
			}
			self::log( $slug, 'update', true, $from . ' > ' . $result );
			/* translators: 1: feature name, 2: version */
			self::back( sprintf( __( '%1$s is on v%2$s.', 'optima-build' ), $name, $result ), 'success', 'updates' );
		}
		if ( 'update_all' === $do ) {
			// Every waiting Optima update in one pass: Optima Core first (every other
			// plugin calls it), the other features next, Optima Build itself last.
			$updates = get_site_transient( 'update_plugins' );
			$waiting = array();
			foreach ( array_merge( array( 'optima-core' ), array_keys( $features ), array( 'optima-build' ) ) as $s ) {
				if ( isset( $waiting[ $s ] ) || ( 'optima-build' !== $s && ! isset( $features[ $s ] ) ) ) {
					continue;
				}
				if ( is_object( $updates ) && ! empty( $updates->response[ self::file( $s ) ] ) ) {
					$waiting[ $s ] = self::status( $s )['version'];
				}
			}
			if ( ! $waiting ) {
				self::back( __( 'Nothing is waiting. Check for new versions first.', 'optima-build' ), 'error', 'updates' );
			}
			$done   = array();
			$failed = array();
			foreach ( self::update_plugins( array_keys( $waiting ) ) as $s => $result ) {
				$name = 'optima-build' === $s ? __( 'Optima Build', 'optima-build' ) : (string) $features[ $s ]['name'];
				if ( is_wp_error( $result ) ) {
					self::log( $s, 'update', false, $result->get_error_message() );
					$failed[] = $name . ' (' . $result->get_error_message() . ')';
					continue;
				}
				self::log( $s, 'update', true, $waiting[ $s ] . ' > ' . $result );
				$done[] = $name . ' v' . $result;
			}
			$msg = $done
				/* translators: %s: list of plugins and versions */
				? sprintf( __( 'Updated: %s.', 'optima-build' ), implode( ', ', $done ) )
				: '';
			if ( $failed ) {
				/* translators: %s: list of plugins and errors */
				$msg .= ( '' !== $msg ? ' ' : '' ) . sprintf( __( 'Did not update: %s.', 'optima-build' ), implode( ', ', $failed ) );
			}
			self::back( $msg, $failed ? 'error' : 'success', 'updates' );
		}
		if ( 'theme' === $do ) {
			$result = self::update_theme();
			if ( is_wp_error( $result ) ) {
				self::log( 'theme', 'update', false, $result->get_error_message() );
				/* translators: %s: error */
				self::back( sprintf( __( 'The theme did not update: %s', 'optima-build' ), $result->get_error_message() ), 'error', 'updates' );
			}
			self::log( 'theme', 'update', true, $result );
			/* translators: %s: version */
			self::back( sprintf( __( 'The theme is on %s.', 'optima-build' ), $result ), 'success', 'updates' );
		}
		if ( 'refill' === $do ) {
			// The setup file runs once per theme version. A save from a page that was
			// open before the theme update can blank what it filled (a client site,
			// Oct 15), so this lets it run again. It still fills blanks only.
			delete_option( Optima_Hub_Setup::DONE );
			Optima_Hub_Setup::run();
			self::back( __( 'Filled in from the theme\'s setup file. Anything already set stayed as it was.', 'optima-build' ), 'success', 'updates' );
		}
		if ( ! isset( $features[ $slug ] ) ) {
			self::back( __( 'That feature is not in the list.', 'optima-build' ), 'error' );
		}
		$name = $features[ $slug ]['name'];

		switch ( $do ) {
			case 'on':
				$result = self::turn_on( $slug, $features );
				break;
			case 'off':
				deactivate_plugins( self::file( $slug ) );
				$result = true;
				break;
			case 'back':
				$result = self::go_back( $slug );
				break;
			default:
				$result = new WP_Error( 'optima_hub', __( 'Unknown action.', 'optima-build' ) );
		}

		if ( is_wp_error( $result ) ) {
			self::log( $slug, $do, false, $result->get_error_message() );
			/* translators: 1: feature name, 2: error */
			self::back( sprintf( __( '%1$s: %2$s', 'optima-build' ), $name, $result->get_error_message() ), 'error' );
		}
		self::log( $slug, $do, true, '' );
		$done = array(
			/* translators: %s: feature name */
			'on'   => __( '%s is on.', 'optima-build' ),
			/* translators: %s: feature name */
			'off'  => __( '%s is off. Its settings and content are kept.', 'optima-build' ),
			/* translators: %s: feature name */
			'back' => __( '%s is back on the previous version. Automatic updates for it are paused until a newer release comes out.', 'optima-build' ),
		);
		self::back( sprintf( $done[ $do ], $name ) );
	}

	/** @return true|WP_Error */
	private static function turn_on( string $slug, array $features, int $depth = 0 ) {
		if ( ! empty( $features[ $slug ]['blocked'] ) ) {
			return new WP_Error( 'optima_hub', $features[ $slug ]['block_note'] ? $features[ $slug ]['block_note'] : __( 'This feature is not used with this site\'s theme.', 'optima-build' ) );
		}
		if ( $depth > 3 ) {
			return new WP_Error( 'optima_hub', __( 'Too many required features in a row.', 'optima-build' ) );
		}
		foreach ( $features[ $slug ]['requires'] as $need ) {
			if ( isset( $features[ $need ] ) && ! is_plugin_active( self::file( $need ) ) ) {
				$r = self::turn_on( $need, $features, $depth + 1 );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
			}
		}
		if ( 'missing' === self::status( $slug )['state'] ) {
			$releases = Optima_Hub_Catalog::releases( $slug );
			if ( ! $releases ) {
				// The release list is remembered for hours; a feature released since
				// then is missing from it. Ask GitHub again once before giving up.
				Optima_Hub_Catalog::flush();
				$releases = Optima_Hub_Catalog::releases( $slug );
			}
			if ( ! $releases ) {
				return Optima_Hub_Catalog::unreachable()
					? new WP_Error( 'optima_hub', __( 'Could not reach GitHub to download it. Try again in a few minutes.', 'optima-build' ) )
					: new WP_Error( 'optima_hub', __( 'No release is published yet, so it cannot be installed from here.', 'optima-build' ) );
			}
			$r = self::install( $releases[0]['package'], false, (string) ( $releases[0]['sha256'] ?? '' ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
		}
		$r = activate_plugin( self::file( $slug ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::auto_update( $slug );
		return true;
	}

	/**
	 * Every Optima feature keeps itself current: turning one on also ticks
	 * WordPress's auto-update box for it, the same as the plugins installed
	 * with the site. A site that blocks auto-updates (or file changes) is left alone.
	 */
	public static function auto_update( string $slug ): void {
		$file = self::file( $slug );
		if ( ! function_exists( 'wp_is_auto_update_enabled_for_type' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		if ( '' === $file || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) || ! wp_is_auto_update_enabled_for_type( 'plugin' ) ) {
			return;
		}
		$on = (array) get_site_option( 'auto_update_plugins', array() );
		if ( ! in_array( $file, $on, true ) ) {
			$on[] = $file;
			update_site_option( 'auto_update_plugins', $on );
		}
	}

	/**
	 * One time per site: features turned on before Build 0.3.4 never had their
	 * auto-update box ticked. Tick it for every active Optima feature once.
	 */
	public static function auto_update_sweep(): void {
		if ( get_option( 'optima_hub_auto_update_sweep' ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$features = Optima_Hub_Catalog::features();
		if ( ! $features ) {
			return; // Catalog not reachable right now: try again on the next screen.
		}
		foreach ( array_keys( $features ) as $slug ) {
			if ( is_plugin_active( self::file( $slug ) ) ) {
				self::auto_update( $slug );
			}
		}
		self::auto_update( 'optima-build' );
		update_option( 'optima_hub_auto_update_sweep', time(), false );
	}

	/**
	 * Update one installed plugin in place, the way WordPress's own Update now
	 * does it on the Plugins screen, without leaving Build. An active plugin
	 * stays active.
	 *
	 * @return string|WP_Error The new version.
	 */
	private static function update_plugin( string $slug ) {
		$results = self::update_plugins( array( $slug ) );
		return $results[ $slug ];
	}

	/**
	 * Update several installed plugins in one pass, in the order given. One pass,
	 * because WordPress clears the list of waiting updates after every upgrade:
	 * a second upgrade started after the first would find nothing waiting.
	 * Active plugins stay active.
	 *
	 * @param string[] $slugs
	 * @return array<string, string|WP_Error> New version or error, per slug.
	 */
	private static function update_plugins( array $slugs ): array {
		$out = array();
		if ( ! current_user_can( 'update_plugins' ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			$err = new WP_Error( 'optima_hub', __( 'This site does not allow updates from the dashboard.', 'optima-build' ) );
			return array_fill_keys( $slugs, $err );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( 'direct' !== get_filesystem_method() ) {
			$err = new WP_Error( 'optima_hub', __( 'The host needs file access set to direct before plugins can be updated from here.', 'optima-build' ) );
			return array_fill_keys( $slugs, $err );
		}
		$updates = get_site_transient( 'update_plugins' );
		$files   = array();
		$was_on  = array();
		foreach ( $slugs as $slug ) {
			$file = self::file( $slug );
			if ( ! is_object( $updates ) || empty( $updates->response[ $file ] ) ) {
				$out[ $slug ] = new WP_Error( 'optima_hub', __( 'No update is waiting for it. Check for new versions first.', 'optima-build' ) );
				continue;
			}
			$files[ $slug ]  = $file;
			$was_on[ $slug ] = is_plugin_active( $file );
		}
		if ( ! $files ) {
			return $out;
		}
		$skin    = new WP_Ajax_Upgrader_Skin();
		$results = ( new Plugin_Upgrader( $skin ) )->bulk_upgrade( array_values( $files ) );
		$errors  = $skin->get_errors();
		wp_clean_plugins_cache( true );
		$plugins = get_plugins();
		foreach ( $files as $slug => $file ) {
			$r = is_array( $results ) ? ( $results[ $file ] ?? null ) : null;
			if ( is_wp_error( $r ) ) {
				$out[ $slug ] = $r;
				continue;
			}
			if ( empty( $r ) ) {
				$out[ $slug ] = ( $errors instanceof WP_Error && $errors->has_errors() ) ? $errors : new WP_Error( 'optima_hub', __( 'The update did not finish.', 'optima-build' ) );
				continue;
			}
			if ( $was_on[ $slug ] && ! is_plugin_active( $file ) ) {
				$on = activate_plugin( $file, '', false, true );
				if ( is_wp_error( $on ) ) {
					$out[ $slug ] = $on;
					continue;
				}
			}
			$out[ $slug ] = (string) ( $plugins[ $file ]['Version'] ?? '' );
		}
		return $out;
	}

	/**
	 * Update the site's theme from its own repo, in place, without leaving Build.
	 *
	 * @return string|WP_Error The new version.
	 */
	private static function update_theme() {
		$src = Optima_Hub_Themes::source();
		if ( ! $src ) {
			return new WP_Error( 'optima_hub', __( 'This theme does not update itself from a repo.', 'optima-build' ) );
		}
		if ( ! current_user_can( 'update_themes' ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			return new WP_Error( 'optima_hub', __( 'This site does not allow updates from the dashboard.', 'optima-build' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( 'direct' !== get_filesystem_method() ) {
			return new WP_Error( 'optima_hub', __( 'The host needs file access set to direct before the theme can be updated from here.', 'optima-build' ) );
		}
		$skin    = new WP_Ajax_Upgrader_Skin();
		$results = ( new Theme_Upgrader( $skin ) )->bulk_upgrade( array( $src['stylesheet'] ) );
		$errors  = $skin->get_errors();
		if ( $errors instanceof WP_Error && $errors->has_errors() ) {
			return $errors;
		}
		$one = is_array( $results ) ? ( $results[ $src['stylesheet'] ] ?? null ) : null;
		if ( ! $one || is_wp_error( $one ) ) {
			return is_wp_error( $one ) ? $one : new WP_Error( 'optima_hub', __( 'The update did not finish.', 'optima-build' ) );
		}
		wp_clean_themes_cache();
		return (string) wp_get_theme( $src['stylesheet'] )->get( 'Version' );
	}

	/** @return true|WP_Error */
	private static function go_back( string $slug ) {
		$status = self::status( $slug );
		if ( 'missing' === $status['state'] || '' === $status['previous'] ) {
			return new WP_Error( 'optima_hub', __( 'There is no earlier release to go back to.', 'optima-build' ) );
		}
		$package = '';
		$sha256  = '';
		foreach ( Optima_Hub_Catalog::releases( $slug ) as $release ) {
			if ( $release['version'] === $status['previous'] ) {
				$package = $release['package'];
				$sha256  = (string) ( $release['sha256'] ?? '' );
			}
		}
		if ( '' === $package ) {
			return new WP_Error( 'optima_hub', __( 'The earlier release is no longer listed, so it cannot be installed from here.', 'optima-build' ) );
		}
		$was_on = 'on' === $status['state'];
		$r      = self::install( $package, true, $sha256 );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$holds          = (array) get_option( self::HOLD_KEY, array() );
		$holds[ $slug ] = $status['version']; // Skip this version and anything older.
		update_option( self::HOLD_KEY, $holds, false );
		if ( $was_on && ! is_plugin_active( self::file( $slug ) ) ) {
			$a = activate_plugin( self::file( $slug ) );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
		}
		return true;
	}

	/**
	 * Install one release zip. Only a package from the Optima Plugins releases
	 * is accepted. With a sha256 from the version list, the zip is downloaded
	 * here and checked first, whichever updater copy loaded; a mismatch stops
	 * the install before anything is unpacked.
	 *
	 * @return true|WP_Error
	 */
	private static function install( string $package, bool $overwrite, string $sha256 = '' ) {
		if ( ! Optima_Hub_Access::can_install() ) {
			return new WP_Error( 'optima_hub', __( 'This site does not allow installing plugins from the dashboard.', 'optima-build' ) );
		}
		if ( ! Optima_Hub_Catalog::is_release_url( $package ) ) {
			return new WP_Error( 'optima_hub', __( 'That download is not an Optima Plugins release, so it was not installed.', 'optima-build' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( 'direct' !== get_filesystem_method() ) {
			return new WP_Error( 'optima_hub', __( 'The host needs file access set to direct before plugins can be installed from here.', 'optima-build' ) );
		}
		$sha256 = Optima_Hub_Catalog::clean_sha256( $sha256 );
		$local  = '';
		if ( '' !== $sha256 ) {
			$local = download_url( $package, 300 );
			if ( is_wp_error( $local ) ) {
				return $local;
			}
			if ( ! hash_equals( $sha256, (string) hash_file( 'sha256', $local ) ) ) {
				wp_delete_file( $local );
				// The caller writes the failure to Recent changes; this keeps the details for the host's log.
				error_log( 'Optima Build: checksum mismatch for ' . $package . ', install stopped.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- an update safety record, kept on purpose.
				return new WP_Error( 'optima_hub', __( 'The download did not match the checksum published with the release, so nothing was installed. Try again later.', 'optima-build' ) );
			}
		}
		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$result   = $upgrader->install( '' !== $local ? $local : $package, array( 'overwrite_package' => $overwrite ) );
		if ( '' !== $local ) {
			wp_delete_file( $local );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result ) {
			$errors = $upgrader->skin->get_errors();
			return ( $errors instanceof WP_Error && $errors->has_errors() ) ? $errors : new WP_Error( 'optima_hub', __( 'The install did not finish.', 'optima-build' ) );
		}
		wp_clean_plugins_cache( true );
		return true;
	}

	/**
	 * Hold automatic updates for a rolled-back plugin until a release newer
	 * than the one we rolled back from is offered.
	 */
	public static function hold_updates( $update, $item ) {
		$slug  = isset( $item->slug ) ? (string) $item->slug : '';
		$holds = (array) get_option( self::HOLD_KEY, array() );
		if ( '' === $slug || ! isset( $holds[ $slug ] ) ) {
			return $update;
		}
		$offered = isset( $item->new_version ) ? (string) $item->new_version : '';
		if ( '' !== $offered && version_compare( $offered, $holds[ $slug ], '>' ) ) {
			unset( $holds[ $slug ] );
			update_option( self::HOLD_KEY, $holds, false );
			return $update;
		}
		return false;
	}

	public static function held( string $slug ): string {
		$holds = (array) get_option( self::HOLD_KEY, array() );
		return (string) ( $holds[ $slug ] ?? '' );
	}

	private static function log( string $slug, string $do, bool $ok, string $note ): void {
		$log   = (array) get_option( self::LOG_KEY, array() );
		$user  = wp_get_current_user();
		array_unshift(
			$log,
			array(
				'time' => time(),
				'who'  => $user->exists() ? $user->display_name : __( 'WordPress (automatic)', 'optima-build' ),
				'slug' => $slug,
				'do'   => $do,
				'ok'   => $ok,
				'note' => $note,
			)
		);
		update_option( self::LOG_KEY, array_slice( $log, 0, 30 ), false );
	}

	public static function recent_log(): array {
		return (array) get_option( self::LOG_KEY, array() );
	}

	/** Back to Build: Updates for the update queue's buttons, Features for a feature's own. */
	private static function back( string $message, string $type = 'success', string $tab = 'features' ): void {
		set_transient( 'optima_hub_notice_' . get_current_user_id(), array( 'message' => $message, 'type' => $type ), MINUTE_IN_SECONDS );
		wp_safe_redirect( Optima_Hub_Admin::url( $tab ) );
		exit;
	}
}
