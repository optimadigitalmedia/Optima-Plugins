<?php
/**
 * Settings, the hourly job and the small pieces every part shares.
 *
 * Settings live in one option (optima_social):
 *   base       the first part of the page address (/social/<private link>)
 *   notice     where Optima's copies and not-yet-on emails go
 *   code       1 to email a code the first time a link opens on a new device
 *   mail_hour  the hour of the day (site time) the daily email may go from
 *   file_days  days a firm's files are kept after the post goes out
 *   max_mb     the largest file a firm can add
 *   sync       the routine's key, kept only as a keyed hash
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social {

	const OPTION = 'optima_social';
	const CRON   = 'optima_social_hourly';
	const FLUSH  = 'optima_social_flush';

	const DEFAULTS = array(
		'base'      => 'social',
		'notice'    => '',
		'code'      => 1,
		'mail_hour' => 8,
		'file_days' => 30,
		'max_mb'    => 15,
		'sync'      => '',
	);

	public static function boot(): void {
		add_action( self::CRON, array( __CLASS__, 'hourly' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	public static function activate(): void {
		update_option( self::FLUSH, 1, false );
		self::schedule();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
		flush_rewrite_rules( false );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/** Once an hour: the daily email for anyone it is due to, then old files go. */
	public static function hourly(): void {
		Optima_Social_Mail::run();
		Optima_Social_Files::sweep();
	}

	/* ---- Settings ----------------------------------------------------- */

	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::DEFAULTS, is_array( $saved ) ? array_intersect_key( $saved, self::DEFAULTS ) : array() );
	}

	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	public static function save( array $in ): void {
		$now  = self::all();
		$base = sanitize_title( (string) ( $in['base'] ?? $now['base'] ) );
		$next = array(
			'base'      => '' === $base ? self::DEFAULTS['base'] : $base,
			'notice'    => sanitize_email( (string) ( $in['notice'] ?? $now['notice'] ) ),
			'code'      => empty( $in['code'] ?? $now['code'] ) ? 0 : 1,
			'mail_hour' => min( 23, max( 0, (int) ( $in['mail_hour'] ?? $now['mail_hour'] ) ) ),
			'file_days' => min( 365, max( 1, (int) ( $in['file_days'] ?? $now['file_days'] ) ) ),
			'max_mb'    => min( 50, max( 1, (int) ( $in['max_mb'] ?? $now['max_mb'] ) ) ),
			'sync'      => (string) ( $in['sync'] ?? $now['sync'] ),
		);
		update_option( self::OPTION, $next, false );
		if ( $next['base'] !== $now['base'] ) {
			update_option( self::FLUSH, 1, false );
		}
	}

	/** Where Optima's copies go: the address set here, or the site's own. */
	public static function notice(): string {
		$to = (string) self::get( 'notice' );
		return is_email( $to ) ? $to : (string) get_option( 'admin_email' );
	}

	/** The key that signs links, codes and file addresses on this site. */
	public static function salt(): string {
		return wp_salt( 'auth' );
	}

	/* ---- People ------------------------------------------------------- */

	/** An operator: someone who can manage the site and is on Optima Build's operator list. */
	public static function operator(): bool {
		return current_user_can( 'manage_options' ) && ( ! class_exists( 'Optima_Hub_Access' ) || Optima_Hub_Access::is_operator() );
	}

	/** One line on the site log, when Optima Core is there to keep it. */
	public static function log( string $action, int $id, string $title, string $summary ): void {
		if ( class_exists( 'Optima_Changelog' ) && is_callable( array( 'Optima_Changelog', 'log' ) ) ) {
			Optima_Changelog::log(
				array(
					'action'   => $action,
					'type'     => 'social',
					'id'       => $id,
					'title'    => $title,
					'summary'  => $summary,
					'no_merge' => true,
				)
			);
		}
	}

	/* ---- Dates -------------------------------------------------------- */

	/** A Y-m-d day as "Tuesday, December 8". */
	public static function day( string $ymd ): string {
		$t = strtotime( $ymd . ' 12:00:00' );
		return $t ? gmdate( 'l, F j', $t ) : '';
	}

	/** Today in the site's time, as Y-m-d. */
	public static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	/** A time as a Y-m-d day in the site's time. */
	public static function ymd( int $time ): string {
		return $time ? wp_date( 'Y-m-d', $time ) : '';
	}
}
